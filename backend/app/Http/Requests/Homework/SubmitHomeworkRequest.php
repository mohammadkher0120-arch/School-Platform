<?php

declare(strict_types=1);

namespace App\Http\Requests\Homework;

use App\Http\Requests\Rules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT as JSON for text only, or POST multipart/form-data with _method=PUT when files are attached. `attachments[]`
 * adds files; `remove_attachment_ids[]` removes earlier ones. The result keeps some text or at least one file.
 */
final class SubmitHomeworkRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'body' => ['bail', 'nullable', 'string', 'max:20000'],
            ...Rules::attachments(),
            'remove_attachment_ids' => ['bail', 'sometimes', 'array', 'max:'.(int) config('institute.uploads.max_files')],
            'remove_attachment_ids.*' => ['bail', 'integer', 'min:1'],
        ];
    }
}
