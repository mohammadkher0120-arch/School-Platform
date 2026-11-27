<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Validator;

/**
 * The whole question set of an online exam: single choice (exactly one correct option), multiple choice (at least
 * one correct option) or written (no options). Choice questions have 2 to 10 options.
 */
final class ReplaceQuestionsRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'questions' => ['bail', 'present', 'array', 'max:200'],
            'questions.*' => ['bail', 'array:kind,body,points,options'],
            'questions.*.kind' => ['bail', 'required', 'string', 'in:single,multiple,text'],
            'questions.*.body' => ['bail', 'required', 'string', 'max:5000'],
            'questions.*.points' => ['bail', 'required', ...Rules::score(positive: true)],
            'questions.*.options' => ['bail', 'sometimes', 'array', 'max:10'],
            'questions.*.options.*' => ['bail', 'array:body,is_correct'],
            'questions.*.options.*.body' => ['bail', 'required', 'string', 'max:1000'],
            'questions.*.options.*.is_correct' => ['bail', 'sometimes', 'boolean'],
        ];
    }

    protected function allowsEmptyPayload(): bool
    {
        return false;
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ((array) ($validator->getData()['questions'] ?? []) as $index => $question) {
                $options = (array) ($question['options'] ?? []);
                $correct = count(array_filter($options, static fn (array $option): bool => (bool) ($option['is_correct'] ?? false)));
                $field = "questions.$index.options";
                match ($question['kind']) {
                    'text' => $options === [] ?: $validator->errors()->add($field, 'A written question has no options.'),
                    'single' => count($options) >= 2 && $correct === 1 ?: $validator->errors()->add($field, 'Give at least two options and mark exactly one as correct.'),
                    default => count($options) >= 2 && $correct >= 1 ?: $validator->errors()->add($field, 'Give at least two options and mark at least one as correct.'),
                };
            }
        }];
    }
}
