<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcements;

use App\Http\Requests\StrictJsonRequest;

/**
 * The text and the pin; the audience never changes.
 */
final class UpdateAnnouncementRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'title' => ['bail', 'sometimes', 'string', 'max:200'],
            'body' => ['bail', 'sometimes', 'string', 'max:10000'],
            'is_pinned' => ['bail', 'sometimes', 'boolean'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['title', 'body'];
    }
}
