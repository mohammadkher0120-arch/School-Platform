<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * A request that accepts only a JSON object containing the fields its rules name.
 */
abstract class StrictJsonRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization runs in the route middleware (policies), before the request is resolved.
        return true;
    }

    /**
     * Whether an empty JSON object is acceptable. Updates normally require at least one field.
     */
    protected function allowsEmptyPayload(): bool
    {
        return false;
    }

    /**
     * Top-level string fields that are trimmed and checked for null bytes. A blank value becomes null,
     * so a required field rejects it and a nullable field is cleared.
     *
     * @return list<string>
     */
    protected function trimmedFields(): array
    {
        return [];
    }

    public function validationData(): array
    {
        $mediaType = strtolower(trim(explode(';', (string) $this->header('Content-Type'), 2)[0]));
        abort_unless($mediaType === 'application/json', 415);

        $body = json_decode($this->getContent());
        // An empty JSON array is the usual encoding of an empty object in PHP clients.
        $data = $body instanceof stdClass ? get_object_vars($body) : ($body === [] && $this->allowsEmptyPayload() ? [] : null);
        $rootFields = array_unique(array_map(static fn (string $key): string => explode('.', $key)[0], array_keys($this->rules())));
        if ($data === null || (string) $this->server->get('QUERY_STRING', '') !== ''
            || ($data === [] && ! $this->allowsEmptyPayload()) || array_diff_key($data, array_flip($rootFields)) !== []) {
            throw ValidationException::withMessages(['payload' => 'Supply a JSON object containing only the documented fields.']);
        }

        // An empty string never reaches the database as a value: validators skip it, so it becomes null here.
        foreach ($data as $field => $value) {
            if ($value === '') {
                $data[$field] = null;
            }
        }
        foreach ($this->trimmedFields() as $field) {
            if (! is_string($data[$field] ?? null)) {
                continue;
            }
            if (str_contains($data[$field], "\0")) {
                throw ValidationException::withMessages([$field => 'Null characters are not allowed.']);
            }
            $data[$field] = trim($data[$field]) === '' ? null : trim($data[$field]);
        }

        // json_decode leaves nested objects as stdClass instances. Validation expects arrays.
        return json_decode((string) json_encode($data), true);
    }
}
