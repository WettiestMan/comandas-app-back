<?php

namespace App\Http\Resources;

use App\Models\Diner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Diner
 */
class DinerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'session_id' => (string) $this->table_session_id,
            'name' => $this->name,
            'account_id' => $this->account_id ? (string) $this->account_id : null,
        ];
    }
}
