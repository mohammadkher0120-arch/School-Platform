<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;
use App\Models\Exam;
use Illuminate\Validation\Validator;

/**
 * Any field of the exam's own mode; the mode itself never changes.
 */
final class UpdateExamRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'title' => ['bail', 'sometimes', 'string', 'max:200'],
            'max_score' => ['bail', 'sometimes', ...Rules::score(positive: true)],
            'exam_date' => ['bail', 'sometimes', 'date_format:Y-m-d'],
            'opens_at' => ['bail', 'sometimes', ...Rules::DATETIME],
            'closes_at' => ['bail', 'sometimes', ...Rules::DATETIME],
            'duration_minutes' => ['bail', 'sometimes', 'integer', 'min:1', 'max:600'],
            'instructions' => ['bail', 'sometimes', 'nullable', 'string', 'max:20000'],
            'shuffle_questions' => ['bail', 'sometimes', 'boolean'],
            'shuffle_options' => ['bail', 'sometimes', 'boolean'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['title', 'instructions'];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var Exam $exam */
            $exam = $this->route('exam');
            $data = $validator->getData();
            $foreign = $exam->isOnline() ? ['exam_date'] : ['opens_at', 'closes_at', 'duration_minutes', 'instructions', 'shuffle_questions', 'shuffle_options'];
            foreach ($foreign as $field) {
                if (array_key_exists($field, $data)) {
                    $validator->errors()->add($field, 'This field does not apply to an '.$exam->mode->value.' exam.');
                }
            }
        }];
    }
}
