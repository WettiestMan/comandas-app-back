<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ingredient extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ingredient_category_id',
        'unit_id',
        'warehouse_id',
        'code',
        'name',
        'description',
        'stock_current',
        'stock_minimum',
        'stock_maximum',
        'average_cost',
        'is_active',
        'last_stock_update',
    ];

    protected $casts = [
        'stock_current' => 'decimal:4',
        'stock_minimum' => 'decimal:4',
        'stock_maximum' => 'decimal:4',
        'average_cost' => 'decimal:4',
        'is_active' => 'boolean',
        'last_stock_update' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(IngredientCategory::class, 'ingredient_category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function wastes(): HasMany
    {
        return $this->hasMany(Waste::class);
    }
}
