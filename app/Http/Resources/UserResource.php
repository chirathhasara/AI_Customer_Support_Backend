<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_platform_admin' => (bool) $this->is_platform_admin,
            'role' => $this->whenPivotLoaded('company_user', fn () => $this->pivot->role),
            'companies' => CompanyResource::collection($this->whenLoaded('companies')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
