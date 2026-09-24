<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Tax extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'rate',
        'is_included_in_price',
        'is_active',
    ];

    protected $casts = [
        'rate' => 'decimal:4',
        'is_included_in_price' => 'boolean',
        'is_active' => 'boolean',
    ];
}
