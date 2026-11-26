<?php

declare(strict_types=1);

namespace App\Http\Requests\Materials;

use App\Enums\MaterialType;
use App\Http\Requests\Rules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Sent as multipart/form-data: a file for pdf, video and file materials, or external_url for a link.
 */
final class StoreMaterialRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['bail', 'required', 'string', 'max:200'],
            'description' => ['bail', 'nullable', 'string', 'max:5000'],
            'type' => ['bail', 'required', 'string', Rule::enum(MaterialType::class)],
            'file' => [
                'bail', 'exclude_if:type,link', 'required', 'file',
                'extensions:'.implode(',', (array) config('institute.uploads.materials.extensions')),
                'max:'.(int) config('institute.uploads.materials.max_kb'),
            ],
            'external_url' => ['bail', 'exclude_unless:type,link', 'required', 'string', 'max:2000', 'url:http,https'],
            'sort_order' => ['bail', 'nullable', 'integer', 'min:0', 'max:100000'],
            'published_at' => ['bail', 'nullable', ...Rules::DATETIME],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $type = MaterialType::tryFrom((string) $this->input('type'));
            $file = $this->file('file');
            $allowed = $type?->requiredExtensions();
            if ($validator->errors()->isEmpty() && $allowed !== null && $file !== null
                && ! in_array(strtolower($file->getClientOriginalExtension()), $allowed, true)) {
                $validator->errors()->add('file', 'A '.$type->value.' material must be a '.implode(' or ', $allowed).' file.');
            }
            if ($type === MaterialType::Link && $file !== null) {
                $validator->errors()->add('file', 'A link material has no file.');
            }
        }];
    }
}
