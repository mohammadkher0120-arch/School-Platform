<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\StrictJsonRequest;
use Illuminate\Validation\Validator;

/**
 * A bank question, created or replaced whole: its course, kind, body, points and options (see QuestionRules).
 */
final class BankQuestionRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'course_id' => ['bail', 'required', 'integer', 'min:1', 'exists:courses,id'],
            ...QuestionRules::fields(''),
        ];
    }

    protected function trimmedFields(): array
    {
        return ['body'];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                QuestionRules::checkOptions($validator, $validator->getData(), 'options');
            }
        }];
    }
}
