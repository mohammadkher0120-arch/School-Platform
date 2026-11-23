<?php

namespace App\Http\Requests;

use App\Models\AdmissionDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdmissionDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Permissions are enforced by route middleware before the request is resolved.
        return true;
    }

    public function rules(): array
    {
        return [
            'document_type' => ['bail', 'required', 'string', Rule::in(AdmissionDocument::TYPES)],
            'file' => ['bail', 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function validationData(): array
    {
        // Only the two documented fields are accepted, and only as a single multipart upload.
        $extra = array_diff(array_merge(array_keys($this->request->all()), array_keys($this->files->all())), ['document_type', 'file']);
        abort_if($extra !== [] || $this->query->count() !== 0, 422, 'Supply only document_type and file.');

        return $this->all();
    }
}
