<?php

namespace App\Http\Requests;

class PublishResultsRequest extends StrictJsonRequest
{
    protected function allowsEmptyPayload(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['grading_scale_id' => ['bail', 'nullable', 'string', 'regex:/\\A[1-9][0-9]{0,17}\\z/']];
    }
}
