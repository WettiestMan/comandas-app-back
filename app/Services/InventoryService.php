<?php

namespace App\Services;

use App\Enums\InventoryMovementReason;
use App\Enums\InventoryMovementType;
use App\Enums\InventoryReceiptOrigin;
use App\Exceptions\BusinessConflictException;
use App\Http\Requests\Inventory\InventoryMovementDateRules;
use App\Models\AdjustmentReason;
use App\Models\Ingredient;
use App\Models\InventoryMovement;
use App\Models\KitchenOperation;
use App\Models\OrderItem;
use App\Models\Recipe;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarehouseStock;
use App\Models\Waste;
use App\Models\WasteReasonModel;
use App\Support\CorrelativeCode;
use App\Support\UnitConverter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function stock(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $pageSize = max(1, min(50, (int) ($filters['page_size'] ?? 20)));

        $query = Ingredient::query()
            ->with(['category', 'unit'])
            ->where('is_active', true)
            ->when(filled($filters['search'] ?? null), function (Builder $builder) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $builder->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'like', $search)->orWhere('code', 'like', $search);
                });
            })
            ->when(filled($filters['category'] ?? null), function (Builder $builder) use ($filters): void {
                $builder->whereHas('category', fn (Builder $category) => $category->where('name', $filters['category']));
            })
            ->orderBy('name')
            ->orderBy('id');

        $rows = $query->get()->map(fn (Ingredient $ingredient) => $this->stockRow($ingredient));
        if (filled($filters['level'] ?? null)) {
            $rows = $rows->filter(fn (array $row) => $row['level'] === $filters['level'])->values();
        }

        $total = $rows->count();
        $items = $rows->forPage($page, $pageSize)->values()->all();

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'total_pages' => max(1, (int) ceil($total / $pageSize)),
            'as_of' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function kardex(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $pageSize = max(1, min(50, (int) ($filters['page_size'] ?? 20)));
        $from = $this->parseDate($filters['from'] ?? null)?->startOfDay();
        $to = $this->parseDate($filters['to'] ?? null)?->endOfDay();

        $base = InventoryMovement::query()
            ->with(['ingredient.unit', 'user', 'reference', 'supplier', 'adjustmentReason'])
            ->withExists('reversal')
            ->when(filled($filters['ingredient_id'] ?? null), fn (Builder $query) => $query->where('ingredient_id', $filters['ingredient_id']))
            ->when(filled($filters['reason'] ?? null), fn (Builder $query) => $query->where('reason', $filters['reason']))
            ->when(filled($filters['type'] ?? null), fn (Builder $query) => $query->where('type', $filters['type']))
            ->when(filled($filters['search'] ?? null), function (Builder $query) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('notes', 'like', $search)
                        ->orWhereHas('ingredient', function (Builder $ingredient) use ($search): void {
                            $ingredient->where('name', 'like', $search)->orWhere('code', 'like', $search);
                        });
                });
            });

        $opening = filled($filters['ingredient_id'] ?? null)
            ? $this->openingBalance(clone $base, $from, $filters['ingredient_id'])
            : null;

        $filtered = (clone $base)
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->where('created_at', '<=', $to))
            ->orderBy('created_at')
            ->orderBy('id');

        /** @var LengthAwarePaginator<int, InventoryMovement> $paginator */
        $paginator = $filtered->paginate($pageSize, ['*'], 'page', $page);

        return [
            'items' => collect($paginator->items())->map(fn (InventoryMovement $movement) => $this->movementPayload($movement))->values()->all(),
            'opening_balance' => $opening,
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'page_size' => $paginator->perPage(),
            'total_pages' => $paginator->lastPage(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function wastes(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $pageSize = max(1, min(50, (int) ($filters['page_size'] ?? 20)));

        $query = Waste::query()
            ->with(['ingredient.unit', 'user', 'unit', 'wasteReason', 'sourceMovement', 'orderItem.order'])
            ->when(filled($filters['search'] ?? null), function (Builder $builder) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $builder->where(function (Builder $inner) use ($search): void {
                    $inner->where('code', 'like', $search)
                        ->orWhereHas('ingredient', fn (Builder $ingredient) => $ingredient->where('name', 'like', $search)->orWhere('code', 'like', $search));
                });
            })
            ->when(filled($filters['origin'] ?? null), fn (Builder $builder) => $builder->where('origin', strtoupper((string) $filters['origin'])))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        /** @var LengthAwarePaginator<int, Waste> $paginator */
        $paginator = $query->paginate($pageSize, ['*'], 'page', $page);

        return [
            'items' => collect($paginator->items())->map(fn (Waste $waste) => $this->wastePayload($waste))->values()->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'page_size' => $paginator->perPage(),
            'total_pages' => $paginator->lastPage(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return [
            'categories' => Ingredient::query()
                ->where('is_active', true)
                ->with('category')
                ->get()
                ->pluck('category.name')
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'reasons' => collect(InventoryMovementReason::cases())->map(fn (InventoryMovementReason $reason) => [
                'value' => $reason->value,
                'label' => $reason->label(),
            ])->values()->all(),
            'waste_reasons' => WasteReasonModel::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (WasteReasonModel $reason) => [
                    'id' => (string) $reason->id,
                    'code' => $reason->code,
                    'name' => $reason->name,
                    'requires_note' => (bool) $reason->requires_note,
                ])
                ->values()
                ->all(),
            'adjustment_reasons' => AdjustmentReason::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (AdjustmentReason $reason) => [
                    'id' => (string) $reason->id,
                    'code' => $reason->code,
                    'name' => $reason->name,
                ])
                ->values()
                ->all(),
            'suppliers' => Supplier::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (Supplier $supplier) => [
                    'id' => (string) $supplier->id,
                    'name' => $supplier->name,
                ])
                ->values()
                ->all(),
            'receipt_origins' => collect(InventoryReceiptOrigin::cases())->map(fn (InventoryReceiptOrigin $origin) => [
                'value' => $origin->value,
                'label' => $origin->label(),
            ])->values()->all(),
            'tracks_lots' => false,
            'supports_attachments' => false,
            'business_date' => InventoryMovementDateRules::businessToday(),
            'ingredients' => Ingredient::query()
                ->where('is_active', true)
                ->with('unit')
                ->orderBy('name')
                ->get()
                ->map(fn (Ingredient $ingredient) => [
                    'id' => (string) $ingredient->id,
                    'code' => $ingredient->code,
                    'name' => $ingredient->name,
                    'unit' => $ingredient->unit?->abbreviation ?? 'und',
                    'stock_current' => (float) $ingredient->stock_current,
                    'average_cost' => (float) $ingredient->average_cost,
                ])
                ->values()
                ->all(),
            'consumption_sources' => $this->consumptionSources(),
            'allow_negative_stock' => (bool) Setting::get('general', 'allow_negative_stock', false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function registerWaste(array $payload, User $actor): array
    {
        return DB::transaction(function () use ($payload, $actor) {
            $existingWaste = $this->replayWaste($payload['idempotency_key'] ?? null);
            if ($existingWaste) {
                return $this->wastePayload($existingWaste);
            }

            $origin = strtoupper((string) ($payload['origin'] ?? 'STOCK'));
            $quantity = UnitConverter::qty((float) $payload['quantity']);
            if ($quantity <= 0) {
                throw new BusinessConflictException('La cantidad de merma debe ser mayor a 0.');
            }

            $reason = WasteReasonModel::query()->find($payload['waste_reason_id'] ?? null);
            if (! $reason instanceof WasteReasonModel || ! $reason->is_active) {
                throw new BusinessConflictException('El motivo de merma no es válido.');
            }
            $notes = trim((string) ($payload['notes'] ?? ''));
            if ($reason->requires_note && $notes === '') {
                throw new BusinessConflictException('Este motivo requiere una observación.');
            }
            if (strtoupper($reason->code) === 'OTRO' && $notes === '') {
                throw new BusinessConflictException('La observación es obligatoria cuando el motivo es Otro.');
            }

            if ($origin === 'PREPARATION') {
                return $this->registerPreparationWaste($payload, $actor, $quantity, $reason, $notes);
            }

            return $this->registerStockWaste($payload, $actor, $quantity, $reason, $notes);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function registerReceipt(array $payload, User $actor): array
    {
        return DB::transaction(function () use ($payload, $actor) {
            if ($existing = $this->replayMovement($payload['idempotency_key'] ?? null)) {
                return $this->movementPayload($existing->load(['ingredient.unit', 'user', 'supplier', 'adjustmentReason']));
            }

            $quantity = UnitConverter::qty((float) $payload['quantity']);
            if ($quantity <= 0) {
                throw new BusinessConflictException('La cantidad recibida debe ser mayor que cero.');
            }

            $unitCost = UnitConverter::qty((float) $payload['unit_cost']);
            if ($unitCost < 0) {
                throw new BusinessConflictException('El costo unitario no puede ser negativo.');
            }

            $supplier = Supplier::query()->where('is_active', true)->find($payload['supplier_id'] ?? null);
            if (! $supplier instanceof Supplier) {
                throw new BusinessConflictException('El proveedor no es válido.');
            }

            $ingredient = Ingredient::query()->lockForUpdate()->find($payload['ingredient_id'] ?? null);
            if (! $ingredient instanceof Ingredient || ! $ingredient->is_active) {
                throw new BusinessConflictException('El insumo no es válido.');
            }
            $ingredient->load('unit');

            $origin = InventoryReceiptOrigin::tryFrom((string) ($payload['origin'] ?? '')) ?? InventoryReceiptOrigin::Purchase;
            $document = trim((string) ($payload['document_reference'] ?? ''));
            $notes = trim((string) ($payload['notes'] ?? ''));
            $note = $origin->label().($notes !== '' ? ' · '.$notes : '');

            $created = $this->applyDelta(
                $ingredient,
                $quantity,
                InventoryMovementType::In,
                InventoryMovementReason::Receipt,
                $actor,
                null,
                $note !== '' ? $note : $origin->label(),
                $payload['idempotency_key'] ?? null,
                null,
                [
                    'unit_cost' => $unitCost,
                    'document_reference' => $document,
                    'supplier_id' => $supplier->id,
                    'update_average_cost' => true,
                    'allow_negative' => false,
                ],
            );

            return $this->movementPayload($created->load(['ingredient.unit', 'user', 'supplier', 'adjustmentReason']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function registerAdjustment(array $payload, User $actor): array
    {
        return DB::transaction(function () use ($payload, $actor) {
            if ($existing = $this->replayMovement($payload['idempotency_key'] ?? null)) {
                return $this->movementPayload($existing->load(['ingredient.unit', 'user', 'supplier', 'adjustmentReason']));
            }

            $reason = AdjustmentReason::query()->where('is_active', true)->find($payload['adjustment_reason_id'] ?? null);
            if (! $reason instanceof AdjustmentReason) {
                throw new BusinessConflictException('El motivo de ajuste no es válido.');
            }

            $ingredient = Ingredient::query()->lockForUpdate()->find($payload['ingredient_id'] ?? null);
            if (! $ingredient instanceof Ingredient || ! $ingredient->is_active) {
                throw new BusinessConflictException('El insumo no es válido.');
            }
            $ingredient->load('unit');

            $current = UnitConverter::qty((float) $ingredient->stock_current);
            $expected = UnitConverter::qty((float) ($payload['expected_stock'] ?? 0));
            if (abs($current - $expected) > 0.00005) {
                $unit = $ingredient->unit?->abbreviation ?? 'und';
                throw new BusinessConflictException(
                    "El stock cambió desde que se abrió el formulario. Stock actual: {$current} {$unit}. Revisa el conteo con el saldo actualizado.",
                );
            }

            $counted = UnitConverter::qty((float) ($payload['counted_quantity'] ?? 0));
            if ($counted < -0.00005) {
                throw new BusinessConflictException('La cantidad contada no puede ser negativa.');
            }

            $delta = UnitConverter::qty($counted - $current);
            if (abs($delta) <= 0.00005) {
                throw new BusinessConflictException('No se requiere ajuste: la cantidad contada coincide con el stock del sistema.');
            }

            $justification = trim((string) ($payload['justification'] ?? ''));
            if ($justification === '') {
                throw new BusinessConflictException('La justificación es obligatoria.');
            }

            $created = $this->applyDelta(
                $ingredient,
                $delta,
                InventoryMovementType::Adjustment,
                InventoryMovementReason::Adjustment,
                $actor,
                null,
                $reason->name.' · '.$justification,
                $payload['idempotency_key'] ?? null,
                null,
                [
                    'document_reference' => trim((string) ($payload['document_reference'] ?? '')),
                    'adjustment_reason_id' => $reason->id,
                    'allow_negative' => false,
                ],
            );

            return $this->movementPayload($created->load(['ingredient.unit', 'user', 'supplier', 'adjustmentReason']));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function reverse(InventoryMovement $movement, array $payload, User $actor): array
    {
        return DB::transaction(function () use ($movement, $payload, $actor) {
            $movement = InventoryMovement::query()->lockForUpdate()->findOrFail($movement->id);
            if (InventoryMovement::query()->where('reversed_movement_id', $movement->id)->exists()) {
                throw new BusinessConflictException('Este movimiento ya tiene un reverso registrado.');
            }
            $currentReason = $movement->reason instanceof InventoryMovementReason
                ? $movement->reason
                : InventoryMovementReason::tryFrom((string) $movement->reason);
            if ($currentReason === InventoryMovementReason::Reversal) {
                throw new BusinessConflictException('No se puede revertir un reverso.');
            }
            $notes = trim((string) ($payload['notes'] ?? ''));
            if ($notes === '') {
                throw new BusinessConflictException('El reverso requiere un motivo.');
            }

            $delta = -1 * (float) $movement->quantity;
            $created = $this->applyDelta(
                Ingredient::query()->lockForUpdate()->findOrFail($movement->ingredient_id),
                $delta,
                InventoryMovementType::Adjustment,
                InventoryMovementReason::Reversal,
                $actor,
                $movement,
                $notes,
                $payload['idempotency_key'] ?? ('reverse:'.$movement->id),
                $movement->id,
            );

            return $this->movementPayload($created->load(['ingredient.unit', 'user']));
        });
    }

    public function consumeForStartedUnits(OrderItem $item, KitchenOperation $operation, ?User $actor): void
    {
        $item->loadMissing(['product']);
        $recipe = Recipe::query()
            ->where('product_id', $item->product_id)
            ->where('is_active', true)
            ->with(['items.ingredient.unit', 'items.unit'])
            ->first();

        if (! $recipe instanceof Recipe) {
            throw new BusinessConflictException('Este producto no tiene receta configurada. No se puede iniciar la preparación.');
        }

        $delta = max(0, $this->startedUnits($item) - (int) $item->inventory_consumed_qty);
        if ($delta < 1) {
            return;
        }

        $excluded = $this->excludedIngredientIds($item);
        $lines = $recipe->items
            ->filter(fn ($line) => ! in_array((int) $line->ingredient_id, $excluded, true))
            ->values();

        $ingredients = Ingredient::query()
            ->whereIn('id', $lines->pluck('ingredient_id')->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($lines as $index => $line) {
            $ingredient = $ingredients->get($line->ingredient_id);
            if (! $ingredient instanceof Ingredient) {
                throw new BusinessConflictException('Un insumo de la receta ya no está disponible.');
            }
            $from = $line->unit ?? $ingredient->unit;
            $to = $ingredient->unit;
            if (! $from || ! $to) {
                throw new BusinessConflictException("Falta la unidad de medida de {$ingredient->name}.");
            }
            $perUnit = UnitConverter::convert((float) $line->quantity, $from, $to);
            $qty = UnitConverter::qty($perUnit * $delta);
            if ($qty <= 0) {
                continue;
            }

            $this->applyDelta(
                $ingredient,
                -1 * $qty,
                InventoryMovementType::Out,
                InventoryMovementReason::Consumption,
                $actor,
                $operation,
                'Comanda #'.$this->orderNumber($item).' · '.$item->product_name.' · '.$delta.' unidad(es)',
                'consumption:op:'.$operation->id.':ing:'.$ingredient->id.':'.$index,
            );
        }

        $item->inventory_consumed_qty = (int) $item->inventory_consumed_qty + $delta;
        $item->inventory_deducted = (int) $item->inventory_consumed_qty >= (int) $item->quantity;
        $item->save();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function consumptionSources(): array
    {
        return InventoryMovement::query()
            ->where('reason', InventoryMovementReason::Consumption->value)
            ->with(['ingredient.unit', 'reference'])
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (InventoryMovement $movement) {
                $attributed = (float) Waste::query()->where('source_movement_id', $movement->id)->sum('quantity');
                $remaining = UnitConverter::qty(abs((float) $movement->quantity) - $attributed);
                if ($remaining <= 0) {
                    return null;
                }
                $operation = $movement->reference;
                $item = $operation instanceof KitchenOperation ? $operation->item()->with('order')->first() : null;

                return [
                    'id' => (string) $movement->id,
                    'ingredient_id' => (string) $movement->ingredient_id,
                    'ingredient_name' => $movement->ingredient?->name,
                    'unit' => $movement->ingredient?->unit?->abbreviation ?? 'und',
                    'quantity' => (float) $movement->quantity,
                    'remaining_qty' => $remaining,
                    'unit_cost' => (float) $movement->unit_cost,
                    'order_item_id' => $item?->id ? (string) $item->id : null,
                    'order_number' => $item ? $this->orderNumber($item) : null,
                    'product_name' => $item?->product_name,
                    'occurred_at' => $movement->created_at?->toIso8601String(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function registerStockWaste(array $payload, User $actor, float $quantity, WasteReasonModel $reason, string $notes): array
    {
        $ingredient = Ingredient::query()->lockForUpdate()->find($payload['ingredient_id'] ?? null);
        if (! $ingredient instanceof Ingredient) {
            throw new BusinessConflictException('El insumo no es válido.');
        }

        $movement = $this->applyDelta(
            $ingredient,
            -1 * $quantity,
            InventoryMovementType::Waste,
            InventoryMovementReason::Waste,
            $actor,
            null,
            $notes !== '' ? $notes : $reason->name,
            $payload['idempotency_key'] ?? null,
        );

        $waste = Waste::query()->create([
            'code' => CorrelativeCode::next('MER', 'wastes', 'code', 4),
            'origin' => 'STOCK',
            'affects_stock' => true,
            'ingredient_id' => $ingredient->id,
            'user_id' => $actor->id,
            'quantity' => $quantity,
            'unit_id' => $ingredient->unit_id,
            'reason' => $this->wasteEnumFromReason($reason),
            'waste_reason_id' => $reason->id,
            'source_movement_id' => $movement->id,
            'notes' => $notes !== '' ? $notes : null,
            'unit_cost' => (float) $movement->unit_cost,
            'total_cost' => (float) $movement->total_cost,
            'stock_before' => (float) $movement->stock_before,
            'stock_after' => (float) $movement->stock_after,
            'idempotency_key' => $payload['idempotency_key'] ?? null,
        ]);

        return $this->wastePayload($waste->load(['ingredient.unit', 'user', 'unit', 'wasteReason', 'sourceMovement']));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function registerPreparationWaste(array $payload, User $actor, float $quantity, WasteReasonModel $reason, string $notes): array
    {
        $source = InventoryMovement::query()->lockForUpdate()->find($payload['source_movement_id'] ?? null);
        $sourceReason = $source instanceof InventoryMovement
            ? ($source->reason instanceof InventoryMovementReason ? $source->reason : InventoryMovementReason::tryFrom((string) $source->reason))
            : null;
        if (! $source instanceof InventoryMovement || $sourceReason !== InventoryMovementReason::Consumption) {
            throw new BusinessConflictException('Debes vincular un consumo de preparación válido.');
        }

        $attributed = (float) Waste::query()->where('source_movement_id', $source->id)->sum('quantity');
        $remaining = UnitConverter::qty(abs((float) $source->quantity) - $attributed);
        if ($quantity > $remaining + 0.00005) {
            throw new BusinessConflictException(
                'La cantidad supera el consumo original todavía no atribuido ('.$remaining.' '.$source->ingredient?->unit?->abbreviation.').',
            );
        }

        $ingredient = Ingredient::query()->findOrFail($source->ingredient_id);
        $operation = $source->reference;
        $item = $operation instanceof KitchenOperation ? $operation->item : null;

        $waste = Waste::query()->create([
            'code' => CorrelativeCode::next('MER', 'wastes', 'code', 4),
            'origin' => 'PREPARATION',
            'affects_stock' => false,
            'ingredient_id' => $ingredient->id,
            'user_id' => $actor->id,
            'quantity' => $quantity,
            'unit_id' => $ingredient->unit_id,
            'reason' => $this->wasteEnumFromReason($reason),
            'waste_reason_id' => $reason->id,
            'source_movement_id' => $source->id,
            'order_item_id' => $item?->id,
            'notes' => $notes !== '' ? $notes : null,
            'unit_cost' => (float) $source->unit_cost,
            'total_cost' => UnitConverter::qty($quantity * (float) $source->unit_cost),
            'stock_before' => (float) $ingredient->stock_current,
            'stock_after' => (float) $ingredient->stock_current,
            'idempotency_key' => $payload['idempotency_key'] ?? null,
        ]);

        return $this->wastePayload($waste->load(['ingredient.unit', 'user', 'unit', 'wasteReason', 'sourceMovement', 'orderItem.order']));
    }

    /**
     * @param  array{
     *     unit_cost?: float,
     *     document_reference?: string|null,
     *     supplier_id?: int|null,
     *     adjustment_reason_id?: int|null,
     *     update_average_cost?: bool,
     *     allow_negative?: bool
     * }  $options
     */
    private function applyDelta(
        Ingredient $ingredient,
        float $signedQty,
        InventoryMovementType $type,
        InventoryMovementReason $reason,
        ?User $actor,
        mixed $reference,
        ?string $notes,
        ?string $idempotencyKey,
        ?int $reversedId = null,
        array $options = [],
    ): InventoryMovement {
        if ($replay = $this->replayMovement($idempotencyKey)) {
            return $replay;
        }

        $qty = UnitConverter::qty($signedQty);
        $before = UnitConverter::qty((float) $ingredient->stock_current);
        $after = UnitConverter::qty($before + $qty);
        $allowNegative = array_key_exists('allow_negative', $options)
            ? (bool) $options['allow_negative']
            : (bool) Setting::get('general', 'allow_negative_stock', false);
        if ($after < -0.00005 && ! $allowNegative) {
            $unit = $ingredient->unit?->abbreviation ?? 'und';
            throw new BusinessConflictException(
                "Stock insuficiente de {$ingredient->name}. Se requieren ".UnitConverter::qty(abs($qty))." {$unit} y hay {$before} {$unit}.",
            );
        }

        $unitCost = array_key_exists('unit_cost', $options)
            ? UnitConverter::qty((float) $options['unit_cost'])
            : (float) $ingredient->average_cost;

        if (($options['update_average_cost'] ?? false) && $qty > 0) {
            $ingredient->average_cost = $this->weightedAverageCost($before, (float) $ingredient->average_cost, $qty, $unitCost);
        }

        $ingredient->stock_current = $after;
        $ingredient->last_stock_update = now();
        $ingredient->save();
        $this->syncWarehouseStock($ingredient);

        try {
            return InventoryMovement::query()->create([
                'ingredient_id' => $ingredient->id,
                'warehouse_id' => $ingredient->warehouse_id,
                'type' => $type,
                'reason' => $reason,
                'quantity' => $qty,
                'stock_before' => $before,
                'stock_after' => $after,
                'unit_cost' => $unitCost,
                'total_cost' => UnitConverter::qty(abs($qty) * $unitCost),
                'user_id' => $actor?->id ?? 1,
                'reference_type' => $reference ? $reference::class : null,
                'reference_id' => $reference->id ?? null,
                'notes' => $notes,
                'document_reference' => $options['document_reference'] ?? null,
                'supplier_id' => $options['supplier_id'] ?? null,
                'adjustment_reason_id' => $options['adjustment_reason_id'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'reversed_movement_id' => $reversedId,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if ($this->replayMovement($idempotencyKey)) {
                throw new BusinessConflictException('Este movimiento ya fue registrado.');
            }

            throw $exception;
        }
    }

    private function weightedAverageCost(float $previousQty, float $previousCost, float $inboundQty, float $inboundCost): float
    {
        $previousQty = UnitConverter::qty($previousQty);
        $inboundQty = UnitConverter::qty($inboundQty);
        $after = UnitConverter::qty($previousQty + $inboundQty);

        if ($after <= 0.00005) {
            return UnitConverter::qty($inboundCost);
        }

        if ($previousQty <= 0.00005) {
            return UnitConverter::qty($inboundCost);
        }

        return UnitConverter::qty((($previousQty * $previousCost) + ($inboundQty * $inboundCost)) / $after);
    }

    private function replayMovement(?string $key): ?InventoryMovement
    {
        if (! $key) {
            return null;
        }

        return InventoryMovement::query()->where('idempotency_key', $key)->first();
    }

    private function replayWaste(?string $key): ?Waste
    {
        if (! $key) {
            return null;
        }

        return Waste::query()
            ->with(['ingredient.unit', 'user', 'unit', 'wasteReason', 'sourceMovement', 'orderItem.order'])
            ->where('idempotency_key', $key)
            ->first();
    }

    private function syncWarehouseStock(Ingredient $ingredient): void
    {
        if ($ingredient->warehouse_id === null) {
            return;
        }

        WarehouseStock::query()->updateOrCreate(
            [
                'warehouse_id' => $ingredient->warehouse_id,
                'ingredient_id' => $ingredient->id,
            ],
            [
                'stock_current' => $ingredient->stock_current,
                'stock_minimum' => $ingredient->stock_minimum,
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function stockRow(Ingredient $ingredient): array
    {
        $qty = (float) $ingredient->stock_current;
        $min = (float) $ingredient->stock_minimum;
        $unit = $ingredient->unit?->abbreviation ?? 'und';

        return [
            'id' => (string) $ingredient->id,
            'code' => $ingredient->code,
            'name' => $ingredient->name,
            'category' => $ingredient->category?->name ?? '',
            'unit' => $unit,
            'stock_registered' => $qty,
            'min_stock' => $min,
            'average_cost' => (float) $ingredient->average_cost,
            'level' => $this->stockLevel($qty, $min),
            'level_label' => $this->stockLevelLabel($this->stockLevel($qty, $min)),
        ];
    }

    private function stockLevel(float $qty, float $min): string
    {
        if ($qty <= 0) {
            return 'out';
        }
        if ($min > 0 && $qty < $min) {
            return 'below';
        }
        if ($min > 0 && abs($qty - $min) < 0.0001) {
            return 'at';
        }

        return 'above';
    }

    private function stockLevelLabel(string $level): string
    {
        return match ($level) {
            'out' => 'Sin stock',
            'below' => 'Bajo mínimo',
            'at' => 'En mínimo',
            default => 'Sobre mínimo',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function movementPayload(InventoryMovement $movement): array
    {
        $reason = $movement->reason instanceof InventoryMovementReason
            ? $movement->reason
            : InventoryMovementReason::tryFrom((string) $movement->reason);
        $unit = $movement->ingredient?->unit?->abbreviation ?? 'und';

        return [
            'id' => (string) $movement->id,
            'occurred_at' => $movement->created_at?->toIso8601String(),
            'ingredient_id' => (string) $movement->ingredient_id,
            'ingredient_code' => $movement->ingredient?->code,
            'ingredient_name' => $movement->ingredient?->name,
            'type' => $movement->type instanceof InventoryMovementType ? $movement->type->value : (string) $movement->type,
            'reason' => $reason?->value ?? (string) $movement->reason,
            'reason_label' => $reason?->label() ?? (string) $movement->reason,
            'quantity' => (float) $movement->quantity,
            'unit' => $unit,
            'stock_before' => (float) $movement->stock_before,
            'stock_after' => (float) $movement->stock_after,
            'unit_cost' => (float) $movement->unit_cost,
            'total_cost' => (float) $movement->total_cost,
            'user_id' => $movement->user_id ? (string) $movement->user_id : null,
            'user_name' => $movement->user?->name,
            'document' => $this->documentOf($movement),
            'document_reference' => $movement->document_reference,
            'supplier_id' => $movement->supplier_id ? (string) $movement->supplier_id : null,
            'supplier_name' => $movement->supplier?->name,
            'notes' => $movement->notes,
            'reversed_movement_id' => $movement->reversed_movement_id ? (string) $movement->reversed_movement_id : null,
            'is_reversed' => (bool) ($movement->reversal_exists ?? InventoryMovement::query()->where('reversed_movement_id', $movement->id)->exists()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function wastePayload(Waste $waste): array
    {
        $unit = $waste->unit?->abbreviation ?? $waste->ingredient?->unit?->abbreviation ?? 'und';

        return [
            'id' => (string) $waste->id,
            'code' => $waste->code,
            'occurred_at' => $waste->created_at?->toIso8601String(),
            'ingredient_id' => (string) $waste->ingredient_id,
            'ingredient_name' => $waste->ingredient?->name,
            'quantity' => (float) $waste->quantity,
            'unit' => $unit,
            'origin' => $waste->origin,
            'affects_stock' => (bool) $waste->affects_stock,
            'effect_label' => $waste->affects_stock ? 'Salida de stock' : 'Sin nueva salida',
            'reason' => $waste->wasteReason?->name ?? (string) $waste->reason,
            'user_id' => $waste->user_id ? (string) $waste->user_id : null,
            'user_name' => $waste->user?->name,
            'unit_cost' => (float) $waste->unit_cost,
            'total_cost' => (float) $waste->total_cost,
            'stock_before' => $waste->stock_before !== null ? (float) $waste->stock_before : null,
            'stock_after' => $waste->stock_after !== null ? (float) $waste->stock_after : null,
            'notes' => $waste->notes,
            'source_movement_id' => $waste->source_movement_id ? (string) $waste->source_movement_id : null,
            'order_item_id' => $waste->order_item_id ? (string) $waste->order_item_id : null,
            'order_number' => $waste->orderItem ? $this->orderNumber($waste->orderItem) : null,
        ];
    }

    private function documentOf(InventoryMovement $movement): string
    {
        if (filled($movement->document_reference)) {
            $reason = $movement->reason instanceof InventoryMovementReason
                ? $movement->reason
                : InventoryMovementReason::tryFrom((string) $movement->reason);

            $prefix = match ($reason) {
                InventoryMovementReason::Receipt => 'Ingreso · ',
                InventoryMovementReason::Adjustment => 'Ajuste · ',
                default => '',
            };

            return $prefix.$movement->document_reference;
        }

        $reference = $movement->reference;
        if ($reference instanceof KitchenOperation) {
            $item = $reference->item()->with('order')->first();
            if (! $item) {
                return 'Preparación · Op '.$reference->id;
            }

            return 'Comanda #'.$this->orderNumber($item).' · Ítem '.$item->id.' · Op '.$reference->id;
        }
        if (in_array($movement->reason, [InventoryMovementReason::Waste, InventoryMovementReason::WasteDocumented, InventoryMovementReason::Waste->value], true)) {
            $waste = Waste::query()->where('source_movement_id', $movement->id)->first();

            return $waste?->code ?? 'Merma';
        }
        if ($movement->reversed_movement_id) {
            return 'Reverso #'.$movement->reversed_movement_id;
        }

        return $movement->notes ?: ($movement->type instanceof InventoryMovementType ? $movement->type->value : 'Movimiento');
    }

    /**
     * @param  Builder<InventoryMovement>  $query
     * @return array<string, mixed>|null
     */
    private function openingBalance(Builder $query, ?Carbon $from, mixed $ingredientId): ?array
    {
        if (! $from) {
            return null;
        }

        $previous = (clone $query)
            ->where('created_at', '<', $from)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($previous instanceof InventoryMovement) {
            return [
                'quantity' => (float) $previous->stock_after,
                'as_of' => $from->toIso8601String(),
                'ingredient_id' => $ingredientId ? (string) $ingredientId : null,
            ];
        }

        $first = (clone $query)
            ->where('created_at', '>=', $from)
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();

        if ($first instanceof InventoryMovement) {
            return [
                'quantity' => (float) $first->stock_before,
                'as_of' => $from->toIso8601String(),
                'ingredient_id' => $ingredientId ? (string) $ingredientId : null,
            ];
        }

        if ($ingredientId) {
            $ingredient = Ingredient::query()->find($ingredientId);
            if ($ingredient) {
                return [
                    'quantity' => (float) $ingredient->stock_current,
                    'as_of' => $from->toIso8601String(),
                    'ingredient_id' => (string) $ingredientId,
                ];
            }
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private function excludedIngredientIds(OrderItem $item): array
    {
        $ids = [];
        foreach ($item->removed_ingredients ?? [] as $value) {
            if (is_array($value) && isset($value['ingredient_id']) && is_numeric($value['ingredient_id'])) {
                $ids[] = (int) $value['ingredient_id'];
            } elseif (is_numeric($value)) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }

    private function startedUnits(OrderItem $item): int
    {
        return max((int) $item->started_qty, (int) $item->prepared_qty);
    }

    private function orderNumber(OrderItem $item): string
    {
        $item->loadMissing('order');

        return (string) ($item->order?->number ?: $item->order?->order_number ?: $item->order_id);
    }

    private function wasteEnumFromReason(WasteReasonModel $reason): string
    {
        $code = strtoupper($reason->code);

        return match (true) {
            str_contains($code, 'VENC') => 'EXPIRED',
            str_contains($code, 'DANA') || str_contains($code, 'DETER') => 'DAMAGED',
            str_contains($code, 'PREP') || str_contains($code, 'ERROR') => 'PREPARATION',
            default => 'OTHER',
        };
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
