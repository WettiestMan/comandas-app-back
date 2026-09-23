<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleSequence extends Model
{
    protected $fillable = [
        'serie',
        'current_number',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_number' => 'integer',
        ];
    }
}
