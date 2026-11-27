<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\StrictJsonRequest;

/**
 * Answers to some questions of a running attempt: chosen option ids for a choice question, text for a written one.
 */
final class SaveAnswersRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'answers' => ['bail', 'required', 'array', 'min:1', 'max:200'],
            'answers.*' => ['bail', 'array:question_id,option_ids,text'],
            'answers.*.question_id' => ['bail', 'required', 'integer', 'min:1'],
            'answers.*.option_ids' => ['bail', 'sometimes', 'array', 'max:10'],
            'answers.*.option_ids.*' => ['bail', 'integer', 'min:1'],
            'answers.*.text' => ['bail', 'sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }
}
