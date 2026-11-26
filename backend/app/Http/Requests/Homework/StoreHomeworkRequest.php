<?php

declare(strict_types=1);

namespace App\Http\Requests\Homework;

use App\Http\Requests\Rules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * JSON, or multipart/form-data when an attachment is included (booleans then as 1 or 0).
 */
final class StoreHomeworkRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['bail', 'required', 'string', 'max:200'],
            'description' => ['bail', 'required', 'string', 'max:20000'],
            'due_at' => ['bail', 'required', ...Rules::DATETIME],
            'max_score' => ['bail', 'nullable', ...Rules::score(positive: true)],
            'allow_late' => ['bail', 'sometimes', 'boolean'],
            'attachment' => [
                'bail', 'nullable', 'file',
                'extensions:'.implode(',', (array) config('institute.uploads.homework.extensions')),
                'max:'.(int) config('institute.uploads.homework.max_kb'),
            ],
        ];
    }
}
