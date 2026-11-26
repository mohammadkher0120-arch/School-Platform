<?php

declare(strict_types=1);

namespace App\Http\Requests\Materials;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;

final class UpdateMaterialRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'bail', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'bail', 'nullable', 'string', 'max:5000'],
            'external_url' => ['sometimes', 'bail', 'required', 'string', 'max:2000', 'url:http,https'],
            'sort_order' => ['sometimes', 'bail', 'required', 'integer', 'min:0', 'max:100000'],
            'published_at' => ['sometimes', 'bail', 'required', ...Rules::DATETIME],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['title', 'description', 'external_url'];
    }
}
