<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * Validation rule sets shared by several requests.
 */
final class Rules
{
    /** An ISO 8601 date-time with an explicit offset, such as 2026-12-01T18:00:00+03:00 or 2026-12-01T15:00:00Z. */
    public const DATETIME = ['date', 'regex:/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})\z/'];

    /**
     * A score with at most two decimals between 0 and 9999.99, sent as a JSON number or a numeric string.
     *
     * @return list<string>
     */
    public static function score(bool $positive = false): array
    {
        return ['numeric', 'decimal:0,2', $positive ? 'gt:0' : 'min:0', 'max:9999.99'];
    }

    /**
     * Several uploaded files (homework, submissions, exam papers, answer sheets) under `attachments[]`.
     *
     * @return array<string, list<string>>
     */
    public static function attachments(bool $required = false): array
    {
        return [
            'attachments' => ['bail', $required ? 'required' : 'sometimes', 'array', 'min:1', 'max:'.(int) config('institute.uploads.max_files')],
            'attachments.*' => [
                'bail', 'file',
                'extensions:'.implode(',', (array) config('institute.uploads.homework.extensions')),
                'max:'.(int) config('institute.uploads.homework.max_kb'),
            ],
        ];
    }
}
