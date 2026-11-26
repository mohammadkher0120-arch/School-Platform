<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
final class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'display_name_ar' => $this->display_name_ar,
            'display_name_en' => $this->display_name_en,
            'permissions' => $this->whenLoaded('permissions', fn (): array => $this->permissions->pluck('name')->sort()->values()->all()),
        ];
    }
}
