<?php

namespace App\Models;

use App\Enums\KitchenTicketStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KitchenTicket extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'preparation_area_id',
        'table_number',
        'account_label',
        'status',
        'priority',
        'items_count',
        'items_ready_count',
        'started_at',
        'completed_at',
        'estimated_completion_at',
    ];

    protected $casts = [
        'status' => KitchenTicketStatus::class,
        'priority' => 'integer',
        'items_count' => 'integer',
        'items_ready_count' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'estimated_completion_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(PreparationArea::class, 'preparation_area_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(KitchenTicketItem::class);
    }
}
