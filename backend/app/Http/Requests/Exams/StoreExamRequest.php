<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;

class StoreExamRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'title' => ['bail', 'required', 'string', 'max:200'],
            'exam_date' => ['bail', 'required', 'date_format:Y-m-d'],
            'max_score' => ['bail', 'required', ...Rules::score(positive: true)],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['title'];
    }
}
