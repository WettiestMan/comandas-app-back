<?php

namespace App\Models;

use App\Enums\InventoryMovementReason;
use App\Enums\InventoryMovementType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class InventoryMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'ingredient_id',
        'warehouse_id',
        'type',
        'reason',
        'quantity',
        'stock_before',
        'stock_after',
        'unit_cost',
        'total_cost',
        'user_id',
        'reference_type',
        'reference_id',
        'notes',
        'document_reference',
        'supplier_id',
        'adjustment_reason_id',
        'idempotency_key',
        'reversed_movement_id',
    ];

    protected $casts = [
        'type' => InventoryMovementType::class,
        'reason' => InventoryMovementReason::class,
        'quantity' => 'decimal:4',
        'stock_before' => 'decimal:4',
        'stock_after' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'total_cost' => 'decimal:4',
    ];

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function adjustmentReason(): BelongsTo
    {
        return $this->belongsTo(AdjustmentReason::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversed_movement_id');
    }
}
