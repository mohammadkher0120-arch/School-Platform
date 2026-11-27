<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcements;

use App\Http\Requests\StrictJsonRequest;

/**
 * `group_id` null speaks to the whole institute (the administration only); otherwise to one group the author runs.
 */
class StoreAnnouncementRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'title' => ['bail', 'required', 'string', 'max:200'],
            'body' => ['bail', 'required', 'string', 'max:10000'],
            'group_id' => ['bail', 'present', 'nullable', 'integer', 'min:1'],
            'is_pinned' => ['bail', 'sometimes', 'boolean'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['title', 'body'];
    }
}
