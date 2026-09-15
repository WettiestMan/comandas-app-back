<?php

namespace App\Services\Settings;

use App\Exceptions\BusinessConflictException;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Models\Tax;

class PaymentSettingsService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function methods(): array
    {
        return PaymentMethod::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (PaymentMethod $method) => $this->methodPayload($method))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createMethod(array $payload): array
    {
        $maxOrder = (int) PaymentMethod::query()->max('sort_order');

        $method = PaymentMethod::query()->create([
            'code' => strtoupper($payload['code']),
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'requires_reference' => (bool) ($payload['requires_reference'] ?? false),
            'allows_change' => (bool) ($payload['allows_change'] ?? false),
            'is_active' => (bool) ($payload['is_active'] ?? true),
            'sort_order' => $maxOrder + 1,
        ]);

        return $this->methodPayload($method);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateMethod(PaymentMethod $method, array $payload): array
    {
        $method->fill([
            'code' => strtoupper($payload['code']),
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'requires_reference' => (bool) ($payload['requires_reference'] ?? false),
            'allows_change' => (bool) ($payload['allows_change'] ?? false),
            'is_active' => (bool) ($payload['is_active'] ?? true),
        ])->save();

        return $this->methodPayload($method->fresh());
    }

    public function deleteMethod(PaymentMethod $method): void
    {
        if ($method->payments()->exists()) {
            throw new BusinessConflictException('No se puede eliminar: hay cobros asociados a este método.');
        }

        $method->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function taxes(): array
    {
        $tax = $this->igvTax();

        return [
            'igv_percent' => $tax ? round(((float) $tax->rate) * 100, 2) : 18.0,
            'include_tax_in_prices' => $tax ? (bool) $tax->is_included_in_price : true,
            'invoice_prefix' => (string) Setting::get('billing', 'invoice_prefix', 'B001'),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateTaxes(array $payload): array
    {
        $tax = $this->igvTax();
        $rate = ((float) $payload['igv_percent']) / 100;

        if ($tax instanceof Tax) {
            $tax->fill([
                'rate' => $rate,
                'is_included_in_price' => (bool) $payload['include_tax_in_prices'],
                'is_active' => true,
            ])->save();
        } else {
            Tax::query()->create([
                'code' => 'IGV',
                'name' => 'IGV',
                'rate' => $rate,
                'is_included_in_price' => (bool) $payload['include_tax_in_prices'],
                'is_active' => true,
            ]);
        }

        Setting::put('billing', 'invoice_prefix', $payload['invoice_prefix'], 'string');

        return $this->taxes();
    }

    /**
     * @return array<string, mixed>
     */
    public function methodPayload(PaymentMethod $method): array
    {
        return [
            'id' => (string) $method->id,
            'code' => $method->code,
            'name' => $method->name,
            'description' => $method->description ?: $method->icon,
            'requires_reference' => (bool) $method->requires_reference,
            'allows_change' => (bool) $method->allows_change,
            'is_active' => (bool) $method->is_active,
        ];
    }

    private function igvTax(): ?Tax
    {
        return Tax::query()
            ->where(function ($query): void {
                $query->where('code', 'IGV')->orWhere('name', 'IGV');
            })
            ->orderBy('id')
            ->first()
            ?? Tax::query()->where('is_active', true)->orderBy('id')->first();
    }
}
