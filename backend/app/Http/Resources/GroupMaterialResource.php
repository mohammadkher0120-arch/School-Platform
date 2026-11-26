<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\MaterialType;
use App\Models\GroupMaterial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GroupMaterial
 */
final class GroupMaterialResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isFile = $this->type !== MaterialType::Link;

        return [
            'id' => $this->id,
            'group_id' => $this->group_id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type->value,
            'external_url' => $this->external_url,
            'download_path' => $isFile ? '/api/materials/'.$this->id.'/download' : null,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'sort_order' => $this->sort_order,
            'published_at' => $this->published_at->toIso8601String(),
            'is_published' => $this->isPublished(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
