<?php

namespace App\Models;

use App\Enums\AccountStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Account extends Model
{
    use HasFactory;

    protected $fillable = [
        'table_session_id',
        'label',
        'name',
        'customer_name',
        'diner_count',
        'is_general',
        'status',
        'transferred_from_id',
        'transferred_to_table_session_id',
        'opened_at',
        'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AccountStatus::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'diner_count' => 'integer',
            'is_general' => 'boolean',
        ];
    }

    public function displayName(): string
    {
        return $this->name ?: ($this->label ?: 'Cuenta');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'table_session_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(AccountItemAllocation::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function assignedDiners(): BelongsToMany
    {
        return $this->belongsToMany(Diner::class, 'account_diner');
    }

    public function sale(): HasOne
    {
        return $this->hasOne(Sale::class);
    }
}
