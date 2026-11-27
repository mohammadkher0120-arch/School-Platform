<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;

/**
 * Points per question (exams with questions) or a score (an exam paper without questions), plus overall feedback.
 */
final class GradeAttemptRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'answers' => ['bail', 'sometimes', 'array', 'max:200'],
            'answers.*' => ['bail', 'array:question_id,points,feedback'],
            'answers.*.question_id' => ['bail', 'required', 'integer', 'min:1'],
            'answers.*.points' => ['bail', 'required', ...Rules::score()],
            'answers.*.feedback' => ['bail', 'sometimes', 'nullable', 'string', 'max:5000'],
            'score' => ['bail', 'sometimes', 'nullable', ...Rules::score()],
            'feedback' => ['bail', 'sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['feedback'];
    }
}
