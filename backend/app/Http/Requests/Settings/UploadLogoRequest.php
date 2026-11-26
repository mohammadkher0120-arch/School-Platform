<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

final class UploadLogoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'logo' => [
                'bail', 'required', 'file', 'image',
                'mimes:'.implode(',', (array) config('institute.uploads.logo.extensions')),
                'max:'.(int) config('institute.uploads.logo.max_kb'),
            ],
        ];
    }
}
