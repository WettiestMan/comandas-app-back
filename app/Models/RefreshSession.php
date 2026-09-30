<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefreshSession extends Model
{
    protected $fillable = [
        'id',
        'user_id',
        'token_hash',
        'token_version',
        'remember',
        'expires_at',
        'absolute_expires_at',
        'last_used_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'token_version' => 'integer',
            'remember' => 'boolean',
            'expires_at' => 'datetime',
            'absolute_expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
