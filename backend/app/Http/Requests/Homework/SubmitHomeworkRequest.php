<?php

declare(strict_types=1);

namespace App\Http\Requests\Homework;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT as JSON for text only, or POST multipart/form-data with _method=PUT when a file is attached.
 */
final class SubmitHomeworkRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'body' => ['bail', 'nullable', 'required_without:attachment', 'string', 'max:20000'],
            'attachment' => [
                'bail', 'nullable', 'file',
                'extensions:'.implode(',', (array) config('institute.uploads.homework.extensions')),
                'max:'.(int) config('institute.uploads.homework.max_kb'),
            ],
        ];
    }
}
