<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use Illuminate\Validation\Validator;

/**
 * An absent student has no score; a present student has a score within the exam maximum.
 */
final class MarkRules
{
    public static function check(Validator $validator, string $field, mixed $score, bool $absent, string $maximum): void
    {
        if ($absent && $score !== null) {
            $validator->errors()->add($field, 'An absent student has no score.');
        } elseif (! $absent && $score === null) {
            $validator->errors()->add($field, 'Give a score, or mark the student absent.');
        } elseif ($score !== null && (float) $score > (float) $maximum) {
            $validator->errors()->add($field, 'The score cannot exceed '.$maximum.'.');
        }
    }
}
