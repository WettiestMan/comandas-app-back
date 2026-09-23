<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\OrderItemStatus;
use App\Enums\SaleStatus;
use App\Models\Account;
use App\Models\AccountItemAllocation;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\KitchenOperation;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PreparationArea;
use App\Models\Restaurant;
use App\Models\Sale;
use App\Models\Waste;
use App\Support\Money;
use App\Support\ReportCsv;
use App\Support\ReportOperation;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportService
{
    public function timezone(): string
    {
        return Restaurant::query()->where('is_active', true)->orderBy('id')->value('timezone') ?: 'America/Lima';
    }

    /**
     * @return array{currency: string, currency_symbol: string, tax_included: bool}
     */
    public function restaurantMeta(): array
    {
        $restaurant = Restaurant::query()->where('is_active', true)->orderBy('id')->first();
        $tax = app(BillingService::class)->taxSettings();

        return [
            'currency' => $restaurant?->currency ?: 'PEN',
            'currency_symbol' => $restaurant?->currency_symbol ?: 'S/',
            'tax_included' => (bool) $tax['include_tax_in_prices'],
            'tax_percent' => $tax['tax_percent'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function period(array $input): ReportPeriod
    {
        return ReportPeriod::fromInput($input, $this->timezone());
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function overview(array $input): array
    {
        $period = $this->period($input);
        $current = $this->salesSnapshot($period->utcFrom(), $period->utcTo());
        $previous = $period->compare
            ? $this->salesSnapshot($period->previousUtcFrom(), $period->previousUtcTo())
            : null;

        $paymentScope = $this->paymentScope($input);
        $methods = $this->paymentMethodsBreakdown($current['sales'], $period, $paymentScope);
        $products = $this->productRanking($current['sales'], null, 'amount', 6);
        $kitchen = $this->kitchenMetrics($period, null);
        $stock = $this->currentStockAlerts();
        $wastes = $this->wasteSummary($period, $current['sales_total']);

        return [
            'generated_at' => now()->toIso8601String(),
            'period' => $period->toArray(),
            'restaurant' => $this->restaurantMeta(),
            'recognition' => [
                'event' => 'La venta se reconoce con el comprobante de venta (primer pago) o, si es anterior a ese registro, con la cuenta pagada al cierre.',
                'amount_basis' => $this->restaurantMeta()['tax_included']
                    ? 'Importes con impuestos incluidos. Los descuentos registrados reducen el total. No hay anulaciones ni devoluciones de pago en el sistema.'
                    : 'Importes más impuestos. Los descuentos registrados reducen el total. No hay anulaciones ni devoluciones de pago en el sistema.',
                'ticket_basis' => 'Una atención es la sesión de mesa. Dividir la cuenta no duplica la atención.',
                'collected_basis' => 'Cobrado de esas ventas usa el importe aplicado al saldo (no el efectivo recibido antes del vuelto) de los pagos de las mismas ventas, hasta el corte.',
                'received_basis' => 'Cobros recibidos en el período incluyen pagos de ventas anteriores cobrados dentro del rango.',
            ],
            'kpis' => [
                'sales' => $this->moneyKpi($current['sales_total'], $previous['sales_total'] ?? null, 'Ventas del período', 'Importe de ventas reconocidas en el rango, con impuestos.'),
                'collected' => $this->moneyKpi($current['collected'], $previous['collected'] ?? null, 'Cobrado de esas ventas', 'Pagos aplicados a esas mismas ventas hasta el corte.'),
                'balance' => $this->moneyKpi($current['balance'], $previous['balance'] ?? null, 'Saldo de esas ventas', 'Pendiente de esas mismas operaciones al mismo corte.'),
                'ticket' => $this->ticketKpi($current, $previous),
            ],
            'series' => $this->salesSeries($current['sales'], $period),
            'payments' => [
                'scope' => $paymentScope,
                'scope_label' => $paymentScope === 'received_in_period' ? 'Cobros recibidos en el período' : 'Cobros de las ventas seleccionadas',
                'total' => $methods['total'],
                'methods' => $methods['methods'],
            ],
            'products' => $products,
            'kitchen' => $kitchen,
            'stock' => $stock,
            'wastes' => $wastes,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function sales(array $input): array
    {
        $period = $this->period($input);
        $snapshot = $this->salesSnapshot($period->utcFrom(), $period->utcTo());
        $bucket = is_string($input['bucket'] ?? null) ? (string) $input['bucket'] : null;
        $search = trim((string) ($input['search'] ?? ''));

        $rows = $snapshot['sales']->filter(function (ReportOperation $sale) use ($bucket, $period, $search) {
            if ($bucket && $this->saleBucket($sale, $period) !== $bucket) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $haystack = strtolower(implode(' ', [
                $sale->saleNumber,
                $sale->accountName,
                $sale->tableName,
            ]));

            return str_contains($haystack, strtolower($search));
        })->values();

        return $this->paginate($rows, $input, $snapshot['sales_total'], function (ReportOperation $sale) use ($period) {
            return $sale->toRow($period, $period->utcTo());
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function payments(array $input): array
    {
        $period = $this->period($input);
        $scope = $this->paymentScope($input);
        $snapshot = $this->salesSnapshot($period->utcFrom(), $period->utcTo());
        $methodId = $input['payment_method_id'] ?? null;
        $search = trim((string) ($input['search'] ?? ''));

        $payments = $scope === 'received_in_period'
            ? $this->paymentsReceived($period->utcFrom(), $period->utcTo())
            : $this->paymentsOfSales($snapshot['sales'], $period->utcTo());

        $filtered = $payments->filter(function (Payment $payment) use ($methodId, $search) {
            if ($methodId && (string) $payment->payment_method_id !== (string) $methodId) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $haystack = strtolower(implode(' ', [
                $payment->paymentMethod?->name,
                $payment->method,
                $payment->reference,
                $payment->sale?->sale_number,
                $payment->account?->displayName(),
            ]));

            return str_contains($haystack, strtolower($search));
        })->values();

        $total = Money::round($filtered->sum(fn (Payment $payment) => (float) $payment->amount));

        $page = $this->paginate($filtered, $input, $total, fn (Payment $payment) => $this->paymentRow($payment));
        $page['scope'] = $scope;
        $page['scope_label'] = $scope === 'received_in_period' ? 'Cobros recibidos en el período' : 'Cobros de las ventas seleccionadas';
        $page['methods'] = $this->paymentMethodsBreakdown($snapshot['sales'], $period, $scope)['methods'];

        return $page;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function products(array $input): array
    {
        $period = $this->period($input);
        $snapshot = $this->salesSnapshot($period->utcFrom(), $period->utcTo());
        $sort = in_array($input['sort'] ?? '', ['quantity', 'amount'], true) ? (string) $input['sort'] : 'amount';
        $categoryId = $input['category_id'] ?? null;
        $productId = $input['product_id'] ?? null;

        $ranking = $this->productRanking($snapshot['sales'], $categoryId ? (int) $categoryId : null, $sort, null);
        $rows = collect($ranking['items']);
        if ($productId) {
            $rows = $rows->where('product_id', (string) $productId)->values();
        }

        $page = $this->paginate($rows, $input, $ranking['total_amount'], fn (array $row) => $row);
        $page['categories'] = $ranking['categories'];
        $page['sort'] = $sort;
        $page['quantity_total'] = $ranking['total_quantity'];

        return $page;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function kitchen(array $input): array
    {
        $period = $this->period($input);
        $areaId = filled($input['area_id'] ?? null) ? (int) $input['area_id'] : null;
        $metrics = $this->kitchenMetrics($period, $areaId);
        $cases = collect($metrics['cases'] ?? []);
        $search = trim((string) ($input['search'] ?? ''));
        if ($search !== '') {
            $cases = $cases->filter(function (array $row) use ($search) {
                return str_contains(strtolower($row['product_name'].' '.$row['order_number'].' '.$row['table_name']), strtolower($search));
            })->values();
        }
        if (filter_var($input['over_target'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $cases = $cases->filter(fn (array $row) => (bool) $row['over_target'])->values();
        }

        $page = $this->paginate($cases, $input, count($cases), fn (array $row) => $row);
        unset($metrics['cases']);
        $page['metrics'] = $metrics;

        return $page;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function wastes(array $input): array
    {
        $period = $this->period($input);
        $snapshot = $this->salesSnapshot($period->utcFrom(), $period->utcTo());
        $summary = $this->wasteSummary($period, $snapshot['sales_total']);
        $query = Waste::query()
            ->with(['ingredient.unit', 'user', 'unit', 'wasteReason', 'orderItem.order'])
            ->whereBetween('created_at', [$period->utcFrom(), $period->utcTo()])
            ->when(filled($input['origin'] ?? null), fn (Builder $builder) => $builder->where('origin', strtoupper((string) $input['origin'])))
            ->when(filled($input['waste_reason_id'] ?? null), fn (Builder $builder) => $builder->where('waste_reason_id', $input['waste_reason_id']))
            ->when(filled($input['ingredient_id'] ?? null), fn (Builder $builder) => $builder->where('ingredient_id', $input['ingredient_id']))
            ->when(filled($input['user_id'] ?? null), fn (Builder $builder) => $builder->where('user_id', $input['user_id']))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $search = trim((string) ($input['search'] ?? ''));
        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $like = '%'.$search.'%';
                $builder->where('code', 'like', $like)
                    ->orWhereHas('ingredient', fn (Builder $ingredient) => $ingredient->where('name', 'like', $like))
                    ->orWhereHas('wasteReason', fn (Builder $reason) => $reason->where('name', 'like', $like))
                    ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like));
            });
        }

        $rows = $query->get();
        $total = Money::round($rows->sum(fn (Waste $waste) => (float) $waste->total_cost));
        $page = $this->paginate($rows, $input, $total, fn (Waste $waste) => $this->wasteRow($waste));
        $page['summary'] = $summary;

        return $page;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function export(string $section, array $input): StreamedResponse
    {
        $input['page'] = 1;
        $input['page_size'] = 10000;
        $period = $this->period($input);
        $meta = $this->restaurantMeta();
        $generated = now($period->timezone)->format('d/m/Y H:i');

        $metaLines = [
            'Resumen del negocio',
            'Período: '.$period->label,
            'Zona horaria: '.$period->timezone,
            'Generado: '.$generated,
            'Moneda: '.$meta['currency_symbol'].' '.$meta['currency'],
        ];

        return match ($section) {
            'sales' => $this->exportSales($input, $metaLines, $period),
            'payments' => $this->exportPayments($input, $metaLines, $period),
            'products' => $this->exportProducts($input, $metaLines, $period),
            'kitchen' => $this->exportKitchen($input, $metaLines, $period),
            'wastes' => $this->exportWastes($input, $metaLines, $period),
            'overview' => $this->exportOverview($input, $metaLines, $period),
            default => throw new InvalidArgumentException('La exportación solicitada no existe.'),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $metaLines
     */
    private function exportOverview(array $input, array $metaLines, ReportPeriod $period): StreamedResponse
    {
        $overview = $this->overview($input);
        $rows = [
            ['Ventas del período', $overview['kpis']['sales']['value'], $overview['kpis']['sales']['description']],
            ['Cobrado de esas ventas', $overview['kpis']['collected']['value'], $overview['kpis']['collected']['description']],
            ['Saldo de esas ventas', $overview['kpis']['balance']['value'], $overview['kpis']['balance']['description']],
            ['Ticket por atención', $overview['kpis']['ticket']['value'] ?? 'Información no disponible', $overview['kpis']['ticket']['description']],
        ];

        return ReportCsv::stream(
            'reporte-resumen-'.$period->from->format('Ymd').'.csv',
            $metaLines,
            ['Indicador', 'Importe', 'Criterio'],
            $rows,
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $metaLines
     */
    private function exportSales(array $input, array $metaLines, ReportPeriod $period): StreamedResponse
    {
        $page = $this->sales($input);

        return ReportCsv::stream(
            'reporte-ventas-'.$period->from->format('Ymd').'.csv',
            $metaLines,
            ['Venta', 'Reconocida', 'Mesa', 'Cuenta', 'Estado', 'Total', 'Cobrado', 'Saldo', 'Atención'],
            array_map(fn (array $row) => [
                $row['sale_number'],
                $row['recognized_at'],
                $row['table_name'],
                $row['account_name'],
                $row['status_label'],
                $row['total'],
                $row['collected'],
                $row['balance'],
                $row['session_id'],
            ], $page['items']),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $metaLines
     */
    private function exportPayments(array $input, array $metaLines, ReportPeriod $period): StreamedResponse
    {
        $page = $this->payments($input);
        $metaLines[] = 'Criterio: '.$page['scope_label'];

        return ReportCsv::stream(
            'reporte-cobros-'.$period->from->format('Ymd').'.csv',
            $metaLines,
            ['Fecha', 'Método', 'Importe aplicado', 'Recibido', 'Vuelto', 'Venta', 'Cuenta', 'Referencia', 'Cajero'],
            array_map(fn (array $row) => [
                $row['created_at'],
                $row['method_name'],
                $row['amount'],
                $row['received_amount'],
                $row['change_amount'],
                $row['sale_number'],
                $row['account_name'],
                $row['reference'],
                $row['user_name'],
            ], $page['items']),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $metaLines
     */
    private function exportProducts(array $input, array $metaLines, ReportPeriod $period): StreamedResponse
    {
        $page = $this->products($input);

        return ReportCsv::stream(
            'reporte-productos-'.$period->from->format('Ymd').'.csv',
            $metaLines,
            ['Producto', 'Categoría', 'Unidades', 'Importe', 'Participación %'],
            array_map(fn (array $row) => [
                $row['name'],
                $row['category_name'],
                $row['quantity'],
                $row['amount'],
                $row['share_percent'],
            ], $page['items']),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $metaLines
     */
    private function exportKitchen(array $input, array $metaLines, ReportPeriod $period): StreamedResponse
    {
        $page = $this->kitchen($input);

        return ReportCsv::stream(
            'reporte-cocina-'.$period->from->format('Ymd').'.csv',
            $metaLines,
            ['Comanda', 'Mesa', 'Producto', 'Estación', 'Unidades', 'Prep. (min)', 'Entrega (min)', 'Modo', 'Fuera de objetivo'],
            array_map(fn (array $row) => [
                $row['order_number'],
                $row['table_name'],
                $row['product_name'],
                $row['area_name'],
                $row['quantity'],
                $row['prep_minutes'],
                $row['handoff_minutes'],
                $row['service_mode'],
                $row['over_target'] ? 'Sí' : 'No',
            ], $page['items']),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $metaLines
     */
    private function exportWastes(array $input, array $metaLines, ReportPeriod $period): StreamedResponse
    {
        $page = $this->wastes($input);

        return ReportCsv::stream(
            'reporte-mermas-'.$period->from->format('Ymd').'.csv',
            $metaLines,
            ['Código', 'Fecha', 'Origen', 'Afecta stock', 'Insumo', 'Cantidad', 'Unidad', 'Motivo', 'Costo', 'Responsable'],
            array_map(fn (array $row) => [
                $row['code'],
                $row['created_at'],
                $row['origin_label'],
                $row['affects_stock'] ? 'Sí' : 'No',
                $row['ingredient_name'],
                $row['quantity'],
                $row['unit'],
                $row['reason_name'],
                $row['total_cost'],
                $row['user_name'],
            ], $page['items']),
        );
    }

    /**
     * @return array{sales: Collection<int, ReportOperation>, sales_total: float, collected: float, balance: float, attendances: int, ticket: float|null}
     */
    private function salesSnapshot(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $fromSales = $this->salesQuery($from, $to)
            ->with(['account', 'session.table', 'payments'])
            ->get()
            ->map(fn (Sale $sale) => ReportOperation::fromSale($sale));

        $fromAccounts = Account::query()
            ->with(['payments.paymentMethod', 'payments.user', 'payments.sale', 'session.table'])
            ->whereIn('status', [AccountStatus::Paid->value, AccountStatus::PartiallyPaid->value])
            ->whereDoesntHave('sale')
            ->where(function (Builder $builder) use ($from, $to): void {
                $builder->whereBetween('closed_at', [$from, $to])
                    ->orWhere(function (Builder $open) use ($from, $to): void {
                        $open->whereNull('closed_at')
                            ->whereHas('payments', fn (Builder $payments) => $payments->whereBetween('created_at', [$from, $to]));
                    });
            })
            ->get()
            ->map(fn (Account $account) => ReportOperation::fromPaidAccount($account));

        $sales = $fromSales
            ->concat($fromAccounts)
            ->sortBy(fn (ReportOperation $sale) => $sale->recognizedAt->timestamp)
            ->values();

        $salesTotal = Money::round($sales->sum(fn (ReportOperation $sale) => $sale->total));
        $collected = Money::round($sales->sum(function (ReportOperation $sale) use ($to) {
            return $sale->payments
                ->filter(fn (Payment $payment) => $payment->created_at !== null && $payment->created_at->lte($to))
                ->sum(fn (Payment $payment) => (float) $payment->amount);
        }));
        $balance = max(0, Money::subtract($salesTotal, $collected));
        $attendances = $sales->pluck('sessionId')->filter()->unique()->count();
        $ticket = $attendances > 0 ? Money::round($salesTotal / $attendances) : null;

        return [
            'sales' => $sales,
            'sales_total' => $salesTotal,
            'collected' => $collected,
            'balance' => $balance,
            'attendances' => $attendances,
            'ticket' => $ticket,
        ];
    }

    /**
     * @return Builder<Sale>
     */
    private function salesQuery(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Sale::query()
            ->where('status', '!=', SaleStatus::Cancelled->value)
            ->where(function (Builder $builder) use ($from, $to): void {
                $builder->whereBetween('closed_at', [$from, $to])
                    ->orWhere(function (Builder $open) use ($from, $to): void {
                        $open->whereNull('closed_at')->whereBetween('created_at', [$from, $to]);
                    });
            });
    }

    /**
     * @param  Collection<int, ReportOperation>  $sales
     * @return array{total: float, methods: list<array<string, mixed>>}
     */
    private function paymentMethodsBreakdown(Collection $sales, ReportPeriod $period, string $scope): array
    {
        $payments = $scope === 'received_in_period'
            ? $this->paymentsReceived($period->utcFrom(), $period->utcTo())
            : $this->paymentsOfSales($sales, $period->utcTo());

        $total = Money::round($payments->sum(fn (Payment $payment) => (float) $payment->amount));
        $grouped = $payments->groupBy(fn (Payment $payment) => (string) ($payment->payment_method_id ?: $payment->method));

        $methods = $grouped->map(function (Collection $group) use ($total) {
            $sample = $group->first();
            $amount = Money::round($group->sum(fn (Payment $payment) => (float) $payment->amount));

            return [
                'payment_method_id' => $sample?->payment_method_id ? (string) $sample->payment_method_id : null,
                'code' => $sample?->method,
                'name' => $sample?->paymentMethod?->name ?: ($sample?->method ?: 'Otro'),
                'amount' => $amount,
                'share_percent' => $total > 0 ? round(($amount / $total) * 100, 1) : 0,
                'count' => $group->count(),
            ];
        })->sortByDesc('amount')->values()->all();

        return ['total' => $total, 'methods' => $methods];
    }

    /**
     * @param  Collection<int, ReportOperation>  $sales
     * @return Collection<int, Payment>
     */
    private function paymentsOfSales(Collection $sales, CarbonImmutable $cutoff): Collection
    {
        $saleIds = $sales->pluck('saleId')->filter()->unique()->values();
        $accountIds = $sales->pluck('accountId')->filter()->unique()->values();
        if ($saleIds->isEmpty() && $accountIds->isEmpty()) {
            return collect();
        }

        return Payment::query()
            ->with(['paymentMethod', 'sale', 'account.session.table', 'user'])
            ->where(function (Builder $builder) use ($saleIds, $accountIds): void {
                if ($saleIds->isNotEmpty()) {
                    $builder->orWhereIn('sale_id', $saleIds);
                }
                if ($accountIds->isNotEmpty()) {
                    $builder->orWhereIn('account_id', $accountIds);
                }
            })
            ->where('created_at', '<=', $cutoff)
            ->orderBy('created_at')
            ->get()
            ->unique('id')
            ->values();
    }

    /**
     * @return Collection<int, Payment>
     */
    private function paymentsReceived(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Payment::query()
            ->with(['paymentMethod', 'sale', 'account.session.table', 'user'])
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();
    }

    /**
     * @param  Collection<int, ReportOperation>  $sales
     * @return array<string, mixed>
     */
    private function productRanking(Collection $sales, ?int $categoryId, string $sort, ?int $limit): array
    {
        $accountIds = $sales->pluck('accountId')->filter()->unique();
        $categories = Category::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Category $category) => ['id' => (string) $category->id, 'name' => $category->name])
            ->values()
            ->all();

        if ($accountIds->isEmpty()) {
            return ['items' => [], 'others' => null, 'total_amount' => 0, 'total_quantity' => 0, 'categories' => $categories];
        }

        $allocations = AccountItemAllocation::query()
            ->with(['orderItem.product.category'])
            ->whereIn('account_id', $accountIds)
            ->get()
            ->filter(function (AccountItemAllocation $allocation) {
                $item = $allocation->orderItem;
                if ($item === null) {
                    return false;
                }

                return ! in_array($item->status, [OrderItemStatus::Cancelled, OrderItemStatus::Rejected, OrderItemStatus::Draft], true);
            });

        $groups = $allocations
            ->groupBy(fn (AccountItemAllocation $allocation) => (string) ($allocation->orderItem?->product_id ?: 'name:'.$allocation->orderItem?->product_name))
            ->map(function (Collection $group) {
                $item = $group->first()?->orderItem;
                $quantity = (float) $group->sum(fn (AccountItemAllocation $allocation) => (float) $allocation->quantity);
                $amount = Money::round($group->sum(fn (AccountItemAllocation $allocation) => (float) $allocation->amount));

                return [
                    'product_id' => $item?->product_id ? (string) $item->product_id : null,
                    'name' => $item?->product_name ?: ($item?->product?->name ?: 'Producto'),
                    'category_id' => $item?->product?->category_id ? (string) $item->product->category_id : null,
                    'category_name' => $item?->product?->category?->name ?: 'Sin categoría',
                    'quantity' => round($quantity, 4),
                    'amount' => $amount,
                    'is_others' => false,
                ];
            })
            ->when($categoryId, fn (Collection $rows) => $rows->where('category_id', (string) $categoryId))
            ->values();

        $totalAmount = Money::round($groups->sum('amount'));
        $totalQuantity = round($groups->sum('quantity'), 4);
        $sorted = $groups->sortByDesc($sort === 'quantity' ? 'quantity' : 'amount')->values();

        $others = null;
        $items = $sorted;
        if ($limit !== null && $sorted->count() > $limit) {
            $top = $sorted->take($limit - 1)->values();
            $rest = $sorted->slice($limit - 1);
            $others = [
                'product_id' => null,
                'name' => 'Otros productos',
                'category_id' => null,
                'category_name' => '',
                'quantity' => round($rest->sum('quantity'), 4),
                'amount' => Money::round($rest->sum('amount')),
                'is_others' => true,
                'share_percent' => $totalAmount > 0 ? round(($rest->sum('amount') / $totalAmount) * 100, 1) : 0,
            ];
            $items = $top;
        }

        $mapped = $items->map(function (array $row) use ($totalAmount) {
            $row['share_percent'] = $totalAmount > 0 ? round(($row['amount'] / $totalAmount) * 100, 1) : 0;

            return $row;
        })->all();

        if ($others) {
            $mapped[] = $others;
        }

        return [
            'items' => $mapped,
            'others' => $others,
            'total_amount' => $totalAmount,
            'total_quantity' => $totalQuantity,
            'categories' => $categories,
        ];
    }

    /**
     * @param  Collection<int, ReportOperation>  $sales
     * @return list<array<string, mixed>>
     */
    private function salesSeries(Collection $sales, ReportPeriod $period): array
    {
        $buckets = $this->emptyBuckets($period);
        foreach ($sales as $sale) {
            $key = $this->saleBucket($sale, $period);
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'key' => $key,
                    'label' => $this->bucketLabel($key, $period),
                    'amount' => 0.0,
                    'attendances' => [],
                ];
            }
            $buckets[$key]['amount'] = Money::round($buckets[$key]['amount'] + $sale->total);
            if ($sale->sessionId) {
                $buckets[$key]['attendances'][$sale->sessionId] = true;
            }
        }

        ksort($buckets);

        return array_values(array_map(function (array $bucket) {
            return [
                'key' => $bucket['key'],
                'label' => $bucket['label'],
                'amount' => Money::round($bucket['amount']),
                'attendances' => count($bucket['attendances']),
            ];
        }, $buckets));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function emptyBuckets(ReportPeriod $period): array
    {
        $buckets = [];
        if ($period->grain === 'hour') {
            $day = $period->from->startOfDay();
            $cursor = $day->setTime(10, 0);
            $end = $period->to;
            while ($cursor->lte($end) && $cursor->hour < 24) {
                $startHour = $cursor->hour - ($cursor->hour % 2);
                $slot = $day->setTime($startHour, 0);
                $key = $this->hourSlotKey($slot);
                $buckets[$key] = ['key' => $key, 'label' => $this->hourSlotLabel($slot), 'amount' => 0.0, 'attendances' => []];
                $cursor = $slot->addHours(2);
            }

            return $buckets;
        }

        $cursor = $period->from->startOfDay();
        $end = $period->to;
        while ($cursor->lte($end)) {
            $key = $cursor->format('Y-m-d');
            $buckets[$key] = ['key' => $key, 'label' => $cursor->format('d/m'), 'amount' => 0.0, 'attendances' => []];
            $cursor = $cursor->addDay();
        }

        return $buckets;
    }

    private function saleBucket(ReportOperation $sale, ReportPeriod $period): string
    {
        $at = $sale->recognizedAt->timezone($period->timezone);

        return $period->grain === 'hour' ? $this->hourSlotKey($at) : $at->format('Y-m-d');
    }

    private function hourSlotKey(CarbonImmutable $at): string
    {
        $startHour = ((int) $at->format('G')) - (((int) $at->format('G')) % 2);

        return $at->format('Y-m-d').' '.sprintf('%02d', $startHour).'-'.sprintf('%02d', $startHour + 2);
    }

    private function hourSlotLabel(CarbonImmutable $at): string
    {
        $startHour = ((int) $at->format('G')) - (((int) $at->format('G')) % 2);

        return sprintf('%02d-%02d', $startHour, $startHour + 2);
    }

    private function bucketLabel(string $key, ReportPeriod $period): string
    {
        if ($period->grain === 'hour') {
            return explode(' ', $key)[1] ?? $key;
        }

        return CarbonImmutable::parse($key, $period->timezone)->format('d/m');
    }

    /**
     * @return array<string, mixed>
     */
    private function kitchenMetrics(ReportPeriod $period, ?int $areaId): array
    {
        $items = OrderItem::query()
            ->with(['preparationArea', 'kitchenOperations', 'order.table'])
            ->whereNotIn('status', [
                OrderItemStatus::Draft->value,
                OrderItemStatus::Cancelled->value,
                OrderItemStatus::Rejected->value,
            ])
            ->where(function (Builder $builder) use ($period): void {
                $builder->whereBetween('ready_at', [$period->utcFrom(), $period->utcTo()])
                    ->orWhereBetween('served_at', [$period->utcFrom(), $period->utcTo()])
                    ->orWhereBetween('started_at', [$period->utcFrom(), $period->utcTo()]);
            })
            ->when($areaId, fn (Builder $builder) => $builder->where('preparation_area_id', $areaId))
            ->get();

        $prep = [];
        $handoff = [];
        $cases = [];
        $areas = [];

        foreach (PreparationArea::query()->orderBy('sort_order')->orderBy('name')->get() as $area) {
            $areas[(string) $area->id] = [
                'id' => (string) $area->id,
                'name' => $area->name,
                'prep_seconds' => 0,
                'prep_qty' => 0,
                'handoff_seconds' => 0,
                'handoff_qty' => 0,
                'over_target_qty' => 0,
                'target_qty' => 0,
            ];
        }

        foreach ($items as $item) {
            $areaKey = $item->preparation_area_id ? (string) $item->preparation_area_id : 'none';
            if (! isset($areas[$areaKey])) {
                $areas[$areaKey] = [
                    'id' => $areaKey === 'none' ? null : $areaKey,
                    'name' => $item->preparationArea?->name ?: 'Sin estación',
                    'prep_seconds' => 0,
                    'prep_qty' => 0,
                    'handoff_seconds' => 0,
                    'handoff_qty' => 0,
                    'over_target_qty' => 0,
                    'target_qty' => 0,
                ];
            }

            $ops = $item->kitchenOperations->sortBy('id')->values();
            $prepPairs = $this->fifoPairs($ops->where('type', 'START')->values(), $ops->where('type', 'PREPARE')->values(), $item, 'start', 'ready');
            $readyOps = $item->service_mode === 'COORDINATED'
                ? $ops->where('type', 'RELEASE')->values()
                : $ops->where('type', 'PREPARE')->values();
            $handoffPairs = $this->fifoPairs($readyOps, $ops->where('type', 'SERVE')->values(), $item, 'ready_to_serve', 'served');

            $targetMinutes = $this->targetMinutes($item);
            $prepMinutesAvg = 0.0;
            $prepQty = 0;
            $over = 0;
            foreach ($prepPairs as $pair) {
                $prep[] = $pair;
                $areas[$areaKey]['prep_seconds'] += $pair['seconds'] * $pair['quantity'];
                $areas[$areaKey]['prep_qty'] += $pair['quantity'];
                $prepMinutesAvg += $pair['seconds'] * $pair['quantity'];
                $prepQty += $pair['quantity'];
                if ($targetMinutes !== null) {
                    $areas[$areaKey]['target_qty'] += $pair['quantity'];
                    if ($pair['seconds'] > $targetMinutes * 60) {
                        $areas[$areaKey]['over_target_qty'] += $pair['quantity'];
                        $over += $pair['quantity'];
                    }
                }
            }
            $handoffMinutesAvg = 0.0;
            $handoffQty = 0;
            foreach ($handoffPairs as $pair) {
                $handoff[] = $pair;
                $areas[$areaKey]['handoff_seconds'] += $pair['seconds'] * $pair['quantity'];
                $areas[$areaKey]['handoff_qty'] += $pair['quantity'];
                $handoffMinutesAvg += $pair['seconds'] * $pair['quantity'];
                $handoffQty += $pair['quantity'];
            }

            if ($prepQty > 0 || $handoffQty > 0) {
                $cases[] = [
                    'id' => (string) $item->id,
                    'order_id' => (string) $item->order_id,
                    'order_number' => (string) ($item->order?->order_number ?: $item->order?->number ?: $item->order_id),
                    'table_id' => $item->order?->table_id ? (string) $item->order->table_id : null,
                    'table_name' => $item->order?->table?->displayCode() ?: 'Mesa',
                    'product_name' => $item->product_name ?: 'Producto',
                    'area_id' => $item->preparation_area_id ? (string) $item->preparation_area_id : null,
                    'area_name' => $item->preparationArea?->name ?: 'Sin estación',
                    'quantity' => $prepQty ?: $handoffQty,
                    'prep_minutes' => $prepQty > 0 ? round(($prepMinutesAvg / $prepQty) / 60, 1) : null,
                    'handoff_minutes' => $handoffQty > 0 ? round(($handoffMinutesAvg / $handoffQty) / 60, 1) : null,
                    'service_mode' => $item->service_mode,
                    'status' => $item->status?->value ?? (string) $item->status,
                    'over_target' => $over > 0,
                    'target_minutes' => $targetMinutes,
                    'coordination_note' => $item->service_mode === 'COORDINATED'
                        ? 'La espera por entrega conjunta se mide desde la liberación del grupo, no desde el listo de cocina.'
                        : null,
                ];
            }
        }

        $prepMetric = $this->weightedAverage($prep, 'No hay lotes con marcas de inicio y listo. El promedio no usa la hora de la primera unidad para el resto.');
        $handoffMetric = $this->weightedAverage($handoff, 'No hay lotes con marcas de listo para entregar y entrega.');

        $targetQty = array_sum(array_column($areas, 'target_qty'));
        $overQty = array_sum(array_column($areas, 'over_target_qty'));
        $sla = $targetQty > 0
            ? [
                'available' => true,
                'quantity' => $overQty,
                'percent' => round(($overQty / $targetQty) * 100, 1),
                'sample_quantity' => $targetQty,
                'reason' => null,
            ]
            : [
                'available' => false,
                'quantity' => null,
                'percent' => null,
                'sample_quantity' => 0,
                'reason' => 'No hay un objetivo de preparación configurado para los lotes del período.',
            ];

        $areaRows = [];
        foreach ($areas as $area) {
            if ($area['prep_qty'] < 1 && $area['handoff_qty'] < 1 && ! $areaId) {
                continue;
            }
            $areaRows[] = [
                'id' => $area['id'],
                'name' => $area['name'],
                'prep_minutes' => $area['prep_qty'] > 0 ? round(($area['prep_seconds'] / $area['prep_qty']) / 60, 1) : null,
                'handoff_minutes' => $area['handoff_qty'] > 0 ? round(($area['handoff_seconds'] / $area['handoff_qty']) / 60, 1) : null,
                'sample_quantity' => $area['prep_qty'] ?: $area['handoff_qty'],
            ];
        }

        usort($cases, fn (array $left, array $right) => ($right['over_target'] <=> $left['over_target']) ?: ($right['prep_minutes'] <=> $left['prep_minutes']));

        return [
            'prep' => $prepMetric,
            'handoff' => $handoffMetric,
            'over_target' => $sla,
            'areas' => $areaRows,
            'area_options' => PreparationArea::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
                ->map(fn (PreparationArea $area) => ['id' => (string) $area->id, 'name' => $area->name])
                ->values()
                ->all(),
            'cases' => $cases,
        ];
    }

    /**
     * @param  Collection<int, KitchenOperation>  $starts
     * @param  Collection<int, KitchenOperation>  $ends
     * @return list<array{seconds: int, quantity: int}>
     */
    private function fifoPairs(Collection $starts, Collection $ends, OrderItem $item, string $startField, string $endField): array
    {
        $pairs = [];
        if ($starts->isNotEmpty() && $ends->isNotEmpty()) {
            $queue = [];
            foreach ($starts as $start) {
                $queue[] = ['at' => CarbonImmutable::parse($start->created_at), 'qty' => (int) $start->quantity];
            }
            foreach ($ends as $end) {
                $need = (int) $end->quantity;
                $endAt = CarbonImmutable::parse($end->created_at);
                while ($need > 0 && $queue !== []) {
                    $take = min($need, $queue[0]['qty']);
                    $seconds = max(0, $endAt->timestamp - $queue[0]['at']->timestamp);
                    $pairs[] = ['seconds' => $seconds, 'quantity' => $take];
                    $queue[0]['qty'] -= $take;
                    $need -= $take;
                    if ($queue[0]['qty'] <= 0) {
                        array_shift($queue);
                    }
                }
            }

            return $pairs;
        }

        if ((int) $item->quantity === 1) {
            $startAt = $item->{$startField === 'start' ? 'started_at' : ($startField === 'ready_to_serve' ? 'prepared_at' : 'ready_at')};
            $endAt = $item->{$endField === 'ready' ? 'ready_at' : 'served_at'};
            if ($startAt && $endAt) {
                $seconds = max(0, CarbonImmutable::parse($endAt)->timestamp - CarbonImmutable::parse($startAt)->timestamp);
                $pairs[] = ['seconds' => $seconds, 'quantity' => 1];
            }
        }

        return $pairs;
    }

    /**
     * @param  list<array{seconds: int, quantity: int}>  $samples
     * @return array{available: bool, minutes: float|null, sample_quantity: int, reason: string|null}
     */
    private function weightedAverage(array $samples, string $missingReason): array
    {
        $qty = array_sum(array_column($samples, 'quantity'));
        if ($qty < 1) {
            return ['available' => false, 'minutes' => null, 'sample_quantity' => 0, 'reason' => $missingReason];
        }
        $seconds = 0;
        foreach ($samples as $sample) {
            $seconds += $sample['seconds'] * $sample['quantity'];
        }

        return [
            'available' => true,
            'minutes' => round(($seconds / $qty) / 60, 1),
            'sample_quantity' => $qty,
            'reason' => null,
        ];
    }

    private function targetMinutes(OrderItem $item): ?float
    {
        $itemTarget = (int) $item->preparation_time_minutes;
        if ($itemTarget > 0) {
            return (float) $itemTarget;
        }
        $areaTarget = (int) ($item->preparationArea?->target_time_minutes ?? 0);

        return $areaTarget > 0 ? (float) $areaTarget : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function currentStockAlerts(): array
    {
        $rows = Ingredient::query()
            ->with(['unit', 'category'])
            ->where('is_active', true)
            ->get()
            ->map(function (Ingredient $ingredient) {
                $qty = (float) $ingredient->stock_current;
                $min = (float) $ingredient->stock_minimum;
                $level = $qty <= 0 ? 'out' : ($min > 0 && $qty < $min ? 'below' : ($min > 0 && abs($qty - $min) < 0.0001 ? 'at' : 'above'));

                return [
                    'id' => (string) $ingredient->id,
                    'name' => $ingredient->name,
                    'category' => $ingredient->category?->name ?: '',
                    'stock' => $qty,
                    'min_stock' => $min,
                    'unit' => $ingredient->unit?->abbreviation ?: 'und',
                    'level' => $level,
                    'level_label' => match ($level) {
                        'out' => 'Sin stock',
                        'below' => 'Bajo mínimo',
                        'at' => 'En mínimo',
                        default => 'Dentro del nivel',
                    },
                ];
            })
            ->filter(fn (array $row) => in_array($row['level'], ['out', 'below'], true))
            ->sortBy(fn (array $row) => $row['level'] === 'out' ? 0 : 1)
            ->values();

        return [
            'current' => true,
            'notice' => 'Este bloque muestra el stock actual. No cambia con el filtro histórico de ventas.',
            'items' => $rows->take(8)->all(),
            'out_count' => $rows->where('level', 'out')->count(),
            'below_count' => $rows->where('level', 'below')->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function wasteSummary(ReportPeriod $period, float $salesTotal = 0): array
    {
        $rows = Waste::query()
            ->with(['wasteReason', 'ingredient'])
            ->whereBetween('created_at', [$period->utcFrom(), $period->utcTo()])
            ->get();

        $cost = Money::round($rows->sum(fn (Waste $waste) => (float) $waste->total_cost));
        $percentOfSales = $salesTotal > 0 ? round(($cost / $salesTotal) * 100, 2) : null;
        $byReason = $rows->groupBy(fn (Waste $waste) => $waste->wasteReason?->name ?: 'Otro')
            ->map(function (Collection $group, string $name) {
                $sample = $group->first();

                return [
                    'waste_reason_id' => $sample?->waste_reason_id ? (string) $sample->waste_reason_id : null,
                    'name' => $name,
                    'count' => $group->count(),
                    'amount' => Money::round($group->sum(fn (Waste $waste) => (float) $waste->total_cost)),
                ];
            })
            ->sortByDesc('amount')
            ->values()
            ->all();

        $topIngredients = $rows->groupBy(fn (Waste $waste) => (string) $waste->ingredient_id)
            ->map(function (Collection $group) {
                $sample = $group->first();

                return [
                    'ingredient_id' => $sample?->ingredient_id ? (string) $sample->ingredient_id : null,
                    'name' => $sample?->ingredient?->name ?: 'Insumo',
                    'amount' => Money::round($group->sum(fn (Waste $waste) => (float) $waste->total_cost)),
                    'quantity' => round($group->sum(fn (Waste $waste) => (float) $waste->quantity), 4),
                ];
            })
            ->sortByDesc('amount')
            ->take(5)
            ->values()
            ->all();

        return [
            'available' => true,
            'amount' => $cost,
            'count' => $rows->count(),
            'percent_of_sales' => $percentOfSales,
            'notice' => ($percentOfSales !== null
                ? number_format($percentOfSales, 2, '.', '').'% sobre ventas con impuestos · Referencia operativa. '
                : 'Referencia operativa. ').
                'La merma de stock descuenta inventario; la pérdida de preparación documenta insumos ya consumidos y no vuelve a descontar.',
            'by_reason' => $byReason,
            'top_ingredients' => $topIngredients,
            'stock_count' => $rows->where('origin', 'STOCK')->count(),
            'preparation_count' => $rows->where('origin', 'PREPARATION')->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentRow(Payment $payment): array
    {
        return [
            'id' => (string) $payment->id,
            'created_at' => optional($payment->created_at)?->toIso8601String(),
            'payment_method_id' => $payment->payment_method_id ? (string) $payment->payment_method_id : null,
            'method_name' => $payment->paymentMethod?->name ?: ($payment->method ?: 'Otro'),
            'amount' => Money::round((float) $payment->amount),
            'received_amount' => Money::round((float) ($payment->received_amount ?? $payment->amount)),
            'change_amount' => Money::round((float) $payment->change_amount),
            'sale_id' => $payment->sale_id ? (string) $payment->sale_id : null,
            'sale_number' => $payment->sale?->sale_number,
            'account_id' => (string) $payment->account_id,
            'account_name' => $payment->account?->displayName() ?: 'Cuenta',
            'table_id' => $payment->account?->session?->table_id ? (string) $payment->account->session->table_id : null,
            'reference' => $payment->reference,
            'user_name' => $payment->user?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function wasteRow(Waste $waste): array
    {
        return [
            'id' => (string) $waste->id,
            'code' => $waste->code,
            'created_at' => optional($waste->created_at)?->toIso8601String(),
            'origin' => $waste->origin,
            'origin_label' => $waste->origin === 'PREPARATION' ? 'Pérdida de preparación ya consumida' : 'Merma de insumo en stock',
            'affects_stock' => (bool) $waste->affects_stock,
            'ingredient_id' => $waste->ingredient_id ? (string) $waste->ingredient_id : null,
            'ingredient_name' => $waste->ingredient?->name ?: 'Insumo',
            'quantity' => (float) $waste->quantity,
            'unit' => $waste->unit?->abbreviation ?: ($waste->ingredient?->unit?->abbreviation ?: 'und'),
            'reason_name' => $waste->wasteReason?->name ?: 'Otro',
            'total_cost' => Money::round((float) $waste->total_cost),
            'user_id' => $waste->user_id ? (string) $waste->user_id : null,
            'user_name' => $waste->user?->name,
            'order_item_id' => $waste->order_item_id ? (string) $waste->order_item_id : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $kpi
     * @return array<string, mixed>
     */
    private function moneyKpi(float $current, ?float $previous, string $label, string $description): array
    {
        return [
            'label' => $label,
            'description' => $description,
            'value' => $current,
            'previous_value' => $previous,
            'change_percent' => $this->changePercent($current, $previous),
            'change_label' => $this->changeLabel($current, $previous),
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>|null  $previous
     * @return array<string, mixed>
     */
    private function ticketKpi(array $current, ?array $previous): array
    {
        $value = $current['ticket'];
        $previousValue = $previous['ticket'] ?? null;

        return [
            'label' => 'Ticket por atención',
            'description' => $current['attendances'] === 1
                ? '1 atención · las cuentas divididas no se duplican.'
                : $current['attendances'].' atenciones · las cuentas divididas no se duplican.',
            'value' => $value,
            'previous_value' => $previousValue,
            'attendances' => $current['attendances'],
            'available' => $value !== null,
            'reason' => $value === null ? 'No hay atenciones válidas en el período para calcular el ticket.' : null,
            'change_percent' => $this->changePercent($value, $previousValue),
            'change_label' => $this->changeLabel($value, $previousValue),
        ];
    }

    private function changePercent(?float $current, ?float $previous): ?float
    {
        if ($current === null || $previous === null || $previous == 0.0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function changeLabel(?float $current, ?float $previous): ?string
    {
        if ($current === null || $previous === null) {
            return null;
        }
        if ($previous == 0.0) {
            return $current == 0.0 ? 'Sin variación' : 'Sin base comparable (período anterior en cero)';
        }
        $percent = $this->changePercent($current, $previous);
        if ($percent === null) {
            return null;
        }
        $sign = $percent > 0 ? '+' : '';

        return $sign.$percent.'% vs. período anterior equivalente';
    }

    /**
     * @param  Collection<int, mixed>  $rows
     * @param  array<string, mixed>  $input
     * @param  callable(mixed): array<string, mixed>  $mapper
     * @return array<string, mixed>
     */
    private function paginate(Collection $rows, array $input, float|int $totalValue, callable $mapper): array
    {
        $page = max(1, (int) ($input['page'] ?? 1));
        $pageSize = max(1, min(50, (int) ($input['page_size'] ?? 20)));
        $total = $rows->count();
        $items = $rows->forPage($page, $pageSize)->values()->map($mapper)->all();

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'total_pages' => max(1, (int) ceil($total / $pageSize)),
            'total_amount' => is_numeric($totalValue) ? Money::round((float) $totalValue) : $totalValue,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function paymentScope(array $input): string
    {
        return ($input['payment_scope'] ?? 'selected_sales') === 'received_in_period'
            ? 'received_in_period'
            : 'selected_sales';
    }
}
