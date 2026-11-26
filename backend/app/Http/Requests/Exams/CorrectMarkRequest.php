<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;
use App\Models\ExamMark;
use Illuminate\Validation\Validator;

final class CorrectMarkRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'score' => ['bail', 'present', 'nullable', ...Rules::score()],
            'is_absent' => ['bail', 'required', 'boolean'],
            'reason' => ['bail', 'required', 'string', 'min:3', 'max:1000'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['reason'];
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
            /** @var ExamMark $mark */
            $mark = $this->route('mark');
            $data = $validator->getData();
            MarkRules::check($validator, 'score', $data['score'] ?? null, (bool) $data['is_absent'], $mark->exam->max_score);
        }];
    }
}
