<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\Rules;
use Illuminate\Validation\Validator;

/**
 * The rules of one question (an exam's or the bank's): a kind, a body, points, and options that fit the kind —
 * single choice: 2–10 options, exactly one correct; multiple choice: 2–10, at least one correct; written: none.
 */
final class QuestionRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function fields(string $prefix): array
    {
        return [
            $prefix.'kind' => ['bail', 'required', 'string', 'in:single,multiple,text'],
            $prefix.'body' => ['bail', 'required', 'string', 'max:5000'],
            $prefix.'points' => ['bail', 'required', ...Rules::score(positive: true)],
            $prefix.'options' => ['bail', 'sometimes', 'array', 'max:10'],
            $prefix.'options.*' => ['bail', 'array:body,is_correct'],
            $prefix.'options.*.body' => ['bail', 'required', 'string', 'max:1000'],
            $prefix.'options.*.is_correct' => ['bail', 'sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $question
     */
    public static function checkOptions(Validator $validator, array $question, string $field): void
    {
        $options = (array) ($question['options'] ?? []);
        $correct = count(array_filter($options, static fn (array $option): bool => (bool) ($option['is_correct'] ?? false)));
        match ($question['kind'] ?? null) {
            'text' => $options === [] ?: $validator->errors()->add($field, 'A written question has no options.'),
            'single' => count($options) >= 2 && $correct === 1 ?: $validator->errors()->add($field, 'Give at least two options and mark exactly one as correct.'),
            'multiple' => count($options) >= 2 && $correct >= 1 ?: $validator->errors()->add($field, 'Give at least two options and mark at least one as correct.'),
            default => null,
        };
    }
}
