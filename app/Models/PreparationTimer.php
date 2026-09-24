<?php

namespace App\Models;

use App\Enums\TimerAction;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PreparationTimer extends Model
{
    use HasFactory;

    protected $fillable = [
        'kitchen_ticket_item_id',
        'user_id',
        'action',
        'performed_at',
        'notes',
    ];

    protected $casts = [
        'action' => TimerAction::class,
        'performed_at' => 'datetime',
    ];

    public function ticketItem(): BelongsTo
    {
        return $this->belongsTo(KitchenTicketItem::class, 'kitchen_ticket_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
