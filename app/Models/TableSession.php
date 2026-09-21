<?php

namespace App\Models;

use App\Enums\TableSessionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TableSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'table_id',
        'opened_by',
        'waiter_id',
        'closed_by',
        'diners_count',
        'status',
        'opened_at',
        'closed_at',
        'notes',
        'service_mode',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TableSessionStatus::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'diners_count' => 'integer',
        ];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    public function waiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    public function openedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function diners(): HasMany
    {
        return $this->hasMany(Diner::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function generalAccount(): ?Account
    {
        return $this->accounts->firstWhere('is_general', true)
            ?? $this->accounts()->where('is_general', true)->first();
    }
}
