<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Attachment
 */
final class AttachmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size_bytes,
            'download_path' => '/api/attachments/'.$this->id.'/download',
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    /**
     * @param  iterable<Attachment>  $attachments
     * @return list<array<string, mixed>>
     */
    public static function list(iterable $attachments, Request $request): array
    {
        $items = [];
        foreach ($attachments as $attachment) {
            $items[] = (new self($attachment))->resolve($request);
        }

        return $items;
    }
}
