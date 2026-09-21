<?php

namespace App\Models;

use App\Enums\WasteReason;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Waste extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'origin',
        'affects_stock',
        'ingredient_id',
        'user_id',
        'quantity',
        'unit_id',
        'reason',
        'waste_reason_id',
        'source_movement_id',
        'order_item_id',
        'notes',
        'unit_cost',
        'total_cost',
        'stock_before',
        'stock_after',
        'idempotency_key',
    ];

    protected $casts = [
        'reason' => WasteReason::class,
        'quantity' => 'decimal:4',
        'affects_stock' => 'boolean',
        'unit_cost' => 'decimal:4',
        'total_cost' => 'decimal:4',
        'stock_before' => 'decimal:4',
        'stock_after' => 'decimal:4',
    ];

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function wasteReason(): BelongsTo
    {
        return $this->belongsTo(WasteReasonModel::class, 'waste_reason_id');
    }

    public function sourceMovement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class, 'source_movement_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
