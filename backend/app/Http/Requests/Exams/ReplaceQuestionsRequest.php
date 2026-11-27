<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Validator;

/**
 * The whole question set of an online exam (see QuestionRules).
 */
final class ReplaceQuestionsRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'questions' => ['bail', 'present', 'array', 'max:200'],
            'questions.*' => ['bail', 'array:kind,body,points,options'],
            ...QuestionRules::fields('questions.*.'),
        ];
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
                QuestionRules::checkOptions($validator, (array) $question, "questions.$index.options");
            }
        }];
    }
}
