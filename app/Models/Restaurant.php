<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Restaurant extends Model
{
    use HasFactory;

    protected $fillable = [
        'commercial_name',
        'legal_name',
        'tax_id',
        'address',
        'phone',
        'email',
        'logo_url',
        'currency',
        'currency_symbol',
        'timezone',
        'country',
        'language',
        'service_charge_percentage',
        'service_charge_enabled',
        'is_active',
    ];

    protected $casts = [
        'service_charge_percentage' => 'decimal:2',
        'service_charge_enabled' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
