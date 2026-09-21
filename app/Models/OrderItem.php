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
        'started_qty',
        'prepared_qty',
        'released_qty',
        'served_qty',
        'service_mode',
        'service_course',
        'kitchen_version',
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
        'removed_ingredients',
        'allergen_warning',
        'allergen_acknowledged',
        'sent_at',
        'started_at',
        'ready_at',
        'prepared_at',
        'served_at',
        'cancelled_at',
        'cancellation_reason',
        'cancellation_reason_id',
        'cancellation_note',
        'cancelled_by',
        'started_by',
        'prepared_by',
        'released_by',
        'served_by',
        'inventory_deducted',
        'inventory_consumed_qty',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderItemStatus::class,
            'quantity' => 'integer',
            'started_qty' => 'integer',
            'prepared_qty' => 'integer',
            'released_qty' => 'integer',
            'served_qty' => 'integer',
            'kitchen_version' => 'integer',
            'unit_price' => 'decimal:2',
            'modifiers_total' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'product_price' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'removed_ingredients' => 'array',
            'allergen_warning' => 'boolean',
            'allergen_acknowledged' => 'boolean',
            'inventory_deducted' => 'boolean',
            'inventory_consumed_qty' => 'integer',
            'sent_at' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'prepared_at' => 'datetime',
            'served_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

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

    public function allocations(): HasMany
    {
        return $this->hasMany(AccountItemAllocation::class);
    }

    public function cancellationReason(): BelongsTo
    {
        return $this->belongsTo(CancellationReason::class);
    }

    public function ticketItem(): HasOne
    {
        return $this->hasOne(KitchenTicketItem::class);
    }

    public function kitchenOperations(): HasMany
    {
        return $this->hasMany(KitchenOperation::class);
    }

    public function servedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'served_by');
    }
}
