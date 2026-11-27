<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;

/**
 * An offline exam needs a date; an online one needs its window (opens_at, closes_at) and a duration in minutes.
 */
class StoreExamRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'mode' => ['bail', 'sometimes', 'string', 'in:offline,online'],
            'title' => ['bail', 'required', 'string', 'max:200'],
            'max_score' => ['bail', 'required', ...Rules::score(positive: true)],
            'exam_date' => ['bail', 'required_unless:mode,online', 'prohibited_if:mode,online', 'date_format:Y-m-d'],
            'opens_at' => ['bail', 'required_if:mode,online', 'prohibited_unless:mode,online', ...Rules::DATETIME],
            'closes_at' => ['bail', 'required_if:mode,online', 'prohibited_unless:mode,online', ...Rules::DATETIME, 'after:opens_at'],
            'duration_minutes' => ['bail', 'required_if:mode,online', 'prohibited_unless:mode,online', 'integer', 'min:1', 'max:600'],
            'instructions' => ['bail', 'nullable', 'prohibited_unless:mode,online', 'string', 'max:20000'],
            'shuffle_questions' => ['bail', 'sometimes', 'prohibited_unless:mode,online', 'boolean'],
            'shuffle_options' => ['bail', 'sometimes', 'prohibited_unless:mode,online', 'boolean'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['title', 'instructions'];
    }
}
