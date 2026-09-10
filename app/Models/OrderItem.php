<?php

namespace App\Models;

use App\Enums\OrderItemStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'preparation_area_id',
        'quantity',
        'unit_price',
        'modifiers_total',
        'subtotal',
        'tax_amount',
        'total',
        'status',
        'notes',
        'product_name',
        'product_price',
        'tax_rate',
        'preparation_time_minutes',
        'prepared_at',
        'served_at',
        'cancelled_at',
        'cancellation_reason',
        'cancelled_by',
        'inventory_deducted',
    ];

    protected $casts = [
        'status' => OrderItemStatus::class,
        'unit_price' => 'decimal:2',
        'modifiers_total' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'product_price' => 'decimal:2',
        'tax_rate' => 'decimal:4',
        'inventory_deducted' => 'boolean',
        'prepared_at' => 'datetime',
        'served_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function preparationArea(): BelongsTo
    {
        return $this->belongsTo(PreparationArea::class);
    }

    public function modifiers(): HasMany
    {
        return $this->hasMany(OrderItemModifier::class);
    }

    public function allergens(): HasMany
    {
        return $this->hasMany(OrderItemAllergen::class);
    }

    public function ticketItem(): HasOne
    {
        return $this->hasOne(KitchenTicketItem::class);
    }
}
