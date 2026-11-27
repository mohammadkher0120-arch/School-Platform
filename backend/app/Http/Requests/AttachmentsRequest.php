<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * multipart/form-data with one or more files under attachments[].
 */
final class AttachmentsRequest extends FormRequest
{
    public function rules(): array
    {
        return Rules::attachments(required: true);
    }
}
