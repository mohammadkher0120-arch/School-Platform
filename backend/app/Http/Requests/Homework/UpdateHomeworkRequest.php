<?php

declare(strict_types=1);

namespace App\Http\Requests\Homework;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;

final class UpdateHomeworkRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'bail', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'bail', 'required', 'string', 'max:20000'],
            'due_at' => ['sometimes', 'bail', 'required', ...Rules::DATETIME],
            'max_score' => ['sometimes', 'bail', 'nullable', ...Rules::score(positive: true)],
            'allow_late' => ['sometimes', 'bail', 'required', 'boolean'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['title', 'description'];
    }
}
