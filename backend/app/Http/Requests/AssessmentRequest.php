<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class AssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Permissions and section scope are enforced by the section.access route middleware.
        return true;
    }

    public function rules(): array
    {
        $updating = $this->isMethod('PATCH');
        $required = $updating ? ['bail', 'sometimes', 'required'] : ['bail', 'required'];
        $rules = [
            'title' => [...$required, 'string', 'max:150'],
            'scheduled_date' => [...$required, 'string', 'regex:/\A(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'],
            'maximum_score' => [...$required, 'numeric', 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/', 'gt:0'],
            'category' => ['bail', 'nullable', 'string', 'max:100'],
            'assessment_type_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
        ];
        if (! $updating) {
            $rules['subject_id'] = ['bail', 'required', 'integer:strict', 'min:1'];
        }

        return $rules;
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $content = $this->getContent();
        $body = json_decode($content);
        $data = $body instanceof stdClass ? get_object_vars($body) : [];
        if ((string) $this->server->get('QUERY_STRING', '') !== '' || $data === [] || array_diff_key($data, $this->rules()) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only allowed assessment fields.']);
        }

        // Count object members outside string literals to detect duplicate keys discarded by json_decode.
        $stringPattern = <<<'REGEX'
            ~"(?:[^"\\]++|\\.)*"~s
            REGEX;
        $members = preg_replace($stringPattern, '""', $content);
        if ($members === null || substr_count($members, ':') !== count($data)) {
            throw ValidationException::withMessages(['payload' => 'Supply each assessment field once, using scalar values or null.']);
        }

        foreach (['title', 'category'] as $field) {
            if (is_string($data[$field] ?? null)) {
                if (str_contains($data[$field], "\0")) {
                    throw ValidationException::withMessages([$field => 'Null characters are not allowed.']);
                }
                $data[$field] = Str::trim($data[$field]);
            }
        }
        if (($data['category'] ?? null) === '') {
            $data['category'] = null;
        }

        return $data;
    }
}
