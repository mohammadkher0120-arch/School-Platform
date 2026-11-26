<?php

declare(strict_types=1);

namespace App\Http\Requests\Exams;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;
use App\Models\Exam;
use Illuminate\Validation\Validator;

final class RecordMarksRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'marks' => ['bail', 'required', 'array', 'list', 'min:1', 'max:500'],
            'marks.*' => ['bail', 'required', 'array:student_id,score,is_absent,note'],
            'marks.*.student_id' => ['bail', 'required', 'integer', 'min:1', 'distinct'],
            'marks.*.score' => ['bail', 'nullable', ...Rules::score()],
            'marks.*.is_absent' => ['bail', 'sometimes', 'boolean'],
            'marks.*.note' => ['bail', 'nullable', 'string', 'max:500'],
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
            /** @var Exam $exam */
            $exam = $this->route('exam');
            foreach ($validator->getData()['marks'] as $index => $mark) {
                MarkRules::check($validator, "marks.{$index}.score", $mark['score'] ?? null, (bool) ($mark['is_absent'] ?? false), $exam->max_score);
            }
        }];
    }
}
