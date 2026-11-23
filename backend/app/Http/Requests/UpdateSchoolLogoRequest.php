<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSchoolLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The school.profile.update permission is enforced by route middleware.
        return true;
    }

    public function rules(): array
    {
        return [
            'logo' => [
                'bail', 'required', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048',
                Rule::dimensions()->minWidth(64)->minHeight(64)->maxWidth(4000)->maxHeight(4000),
            ],
        ];
    }
}
