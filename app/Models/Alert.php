<?php

namespace App\Models;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'severity',
        'title',
        'message',
        'reference_type',
        'reference_id',
        'is_read',
        'read_by',
        'read_at',
    ];

    protected $casts = [
        'type' => AlertType::class,
        'severity' => AlertSeverity::class,
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function readByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by');
    }
}
