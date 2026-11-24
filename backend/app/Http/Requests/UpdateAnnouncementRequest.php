<?php

namespace App\Http\Requests;

class UpdateAnnouncementRequest extends StoreAnnouncementRequest
{
    public function rules(): array
    {
        return array_map(static fn (array $rule): array => ['sometimes', ...$rule], parent::rules());
    }

    /**
     * The merged announcement is validated by the controller against the stored record, because a partial
     * update can change the audience without naming its target.
     */
    public function after(): array
    {
        return [];
    }
}
