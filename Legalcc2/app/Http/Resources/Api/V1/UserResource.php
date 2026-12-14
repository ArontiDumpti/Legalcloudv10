<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'plan' => $this->organization?->planKey() ?? 'free',
            'permissions' => $this->permissionNames(),
            'status' => $this->status,
            'createdAt' => $this->created_at,
        ];
    }
}
