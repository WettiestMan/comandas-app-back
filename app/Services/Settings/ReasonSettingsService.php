<?php

namespace App\Services\Settings;

use App\Models\CancellationReason;
use App\Models\WasteReasonModel;
use App\Support\CorrelativeCode;
use App\Support\SettingsReasonId;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ReasonSettingsService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function list(?string $kind = null): array
    {
        $items = collect();

        if ($kind === null || $kind === 'cancellation') {
            $items = $items->concat(
                CancellationReason::query()->orderBy('id')->get()->map(
                    fn (CancellationReason $reason) => $this->cancellationPayload($reason)
                )
            );
        }

        if ($kind === null || $kind === 'waste') {
            $items = $items->concat(
                WasteReasonModel::query()->orderBy('id')->get()->map(
                    fn (WasteReasonModel $reason) => $this->wastePayload($reason)
                )
            );
        }

        return $items->values()->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function create(array $payload): array
    {
        if ($payload['kind'] === 'waste') {
            $reason = WasteReasonModel::query()->create($this->attributes($payload, true));

            return $this->wastePayload($reason);
        }

        $reason = CancellationReason::query()->create($this->attributes($payload, true));

        return $this->cancellationPayload($reason);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function update(string $id, array $payload): array
    {
        $model = $this->resolve($id);

        if ($model instanceof WasteReasonModel && $payload['kind'] === 'cancellation') {
            $model->delete();
            $reason = CancellationReason::query()->create($this->attributes($payload, true));

            return $this->cancellationPayload($reason);
        }

        if ($model instanceof CancellationReason && $payload['kind'] === 'waste') {
            $model->delete();
            $reason = WasteReasonModel::query()->create($this->attributes($payload, true));

            return $this->wastePayload($reason);
        }

        $model->fill($this->attributes($payload))->save();

        return $model instanceof WasteReasonModel
            ? $this->wastePayload($model->fresh())
            : $this->cancellationPayload($model->fresh());
    }

    public function delete(string $id): void
    {
        $this->resolve($id)->delete();
    }

    public function resolve(string $id): CancellationReason|WasteReasonModel
    {
        $decoded = SettingsReasonId::decode($id);

        if ($decoded['kind'] === 'waste') {
            $reason = WasteReasonModel::query()->find($decoded['id']);
            if ($reason instanceof WasteReasonModel) {
                return $reason;
            }
        } else {
            $reason = CancellationReason::query()->find($decoded['id']);
            if ($reason instanceof CancellationReason) {
                return $reason;
            }
        }

        throw new NotFoundHttpException('El recurso no existe.');
    }

    /**
     * @return array<string, mixed>
     */
    public function cancellationPayload(CancellationReason $reason): array
    {
        return [
            'id' => SettingsReasonId::encode('cancellation', $reason->id),
            'kind' => 'cancellation',
            'code' => $reason->code,
            'name' => $reason->name,
            'description' => $reason->description ?? '',
            'requires_note' => (bool) $reason->requires_note,
            'is_active' => (bool) $reason->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function wastePayload(WasteReasonModel $reason): array
    {
        return [
            'id' => SettingsReasonId::encode('waste', $reason->id),
            'kind' => 'waste',
            'code' => $reason->code,
            'name' => $reason->name,
            'description' => $reason->description ?? '',
            'requires_note' => (bool) $reason->requires_note,
            'is_active' => (bool) $reason->is_active,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function attributes(array $payload, bool $withCode = false): array
    {
        $attributes = [
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'requires_note' => (bool) ($payload['requires_note'] ?? false),
            'is_active' => (bool) ($payload['is_active'] ?? true),
        ];

        if ($withCode) {
            $attributes['code'] = CorrelativeCode::nextReason((string) $payload['kind']);
        }

        return $attributes;
    }

    public function codeExists(string $code, ?string $ignoreId = null): bool
    {
        $upper = strtoupper($code);
        $ignore = $ignoreId !== null ? SettingsReasonId::decode($ignoreId) : null;

        $cancellation = CancellationReason::query()->whereRaw('UPPER(code) = ?', [$upper]);
        $waste = WasteReasonModel::query()->whereRaw('UPPER(code) = ?', [$upper]);

        if ($ignore !== null && $ignore['kind'] === 'cancellation') {
            $cancellation->where('id', '!=', $ignore['id']);
        }
        if ($ignore !== null && $ignore['kind'] === 'waste') {
            $waste->where('id', '!=', $ignore['id']);
        }

        return $cancellation->exists() || $waste->exists();
    }
}
