<?php

namespace App\Models;

use App\Enums\AccountStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Account extends Model
{
    use HasFactory;

    protected $fillable = [
        'table_session_id',
        'label',
        'customer_name',
        'status',
        'transferred_from_id',
        'transferred_to_table_session_id',
        'opened_at',
        'closed_at',
    ];

    protected $casts = [
        'status' => AccountStatus::class,
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'table_session_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class);
    }
}
