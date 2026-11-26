<?php

declare(strict_types=1);

namespace App\Http\Requests\Homework;

use App\Http\Requests\Rules;
use App\Http\Requests\StrictJsonRequest;
use App\Models\HomeworkSubmission;
use Illuminate\Validation\Validator;

final class GradeSubmissionRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'score' => ['bail', 'present', 'nullable', ...Rules::score()],
            'feedback' => ['bail', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['feedback'];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var HomeworkSubmission $submission */
            $submission = $this->route('submission');
            $maximum = $submission->assignment->max_score;
            $score = $validator->getData()['score'] ?? null;
            if ($validator->errors()->isNotEmpty() || $maximum === null) {
                return;
            }
            if ($score === null) {
                $validator->errors()->add('score', 'This homework is scored out of '.$maximum.'. Give a score.');
            } elseif ((float) $score > (float) $maximum) {
                $validator->errors()->add('score', 'The score cannot exceed '.$maximum.'.');
            }
        }];
    }
}
