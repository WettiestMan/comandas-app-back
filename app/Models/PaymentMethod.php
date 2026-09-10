<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'icon',
        'requires_reference',
        'allows_change',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'requires_reference' => 'boolean',
        'allows_change' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
