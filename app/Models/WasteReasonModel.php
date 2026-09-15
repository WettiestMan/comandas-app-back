<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WasteReasonModel extends Model
{
    use HasFactory;

    protected $table = 'waste_reasons';

    protected $fillable = [
        'code',
        'name',
        'description',
        'requires_note',
        'is_active',
    ];

    protected $casts = [
        'requires_note' => 'boolean',
        'is_active' => 'boolean',
    ];
}
