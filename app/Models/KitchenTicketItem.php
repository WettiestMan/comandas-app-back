<?php

namespace App\Models;

use App\Enums\KitchenTicketStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KitchenTicketItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'kitchen_ticket_id',
        'order_item_id',
        'product_name',
        'quantity',
        'status',
        'notes',
        'allergen_warnings',
        'modifier_details',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'status' => KitchenTicketStatus::class,
        'allergen_warnings' => 'array',
        'modifier_details' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function timers(): HasMany
    {
        return $this->hasMany(PreparationTimer::class);
    }
}
