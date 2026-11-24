<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAnnouncementRequest extends StrictJsonRequest
{
    public const AUDIENCES = ['school', 'grade_level', 'class_section', 'guardians'];

    public function rules(): array
    {
        $moment = ['bail', 'nullable', 'string', 'date_format:Y-m-d\TH:i:sP'];

        return [
            'title' => ['bail', 'required', 'string', 'max:200'],
            'body' => ['bail', 'required', 'string', 'max:10000'],
            'audience' => ['bail', 'required', 'string', Rule::in(self::AUDIENCES)],
            'grade_level_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'class_section_id' => ['bail', 'nullable', 'integer:strict', 'min:1'],
            'publish_at' => $moment,
            'expires_at' => $moment,
        ];
    }

    protected function trimmedFields(): array
    {
        return ['title', 'body'];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $data = $validator->getData();
            $this->checkTargets($validator, $data['audience'], $data['grade_level_id'] ?? null, $data['class_section_id'] ?? null);
            if (($data['expires_at'] ?? null) !== null && strtotime($data['expires_at']) <= strtotime($data['publish_at'] ?? 'now')) {
                $validator->errors()->add('expires_at', 'The expiry must be after the publish time.');
            }
        }];
    }

    protected function checkTargets(Validator $validator, string $audience, mixed $grade, mixed $section): void
    {
        if ($audience === 'grade_level' && ($grade === null || $section !== null)) {
            $validator->errors()->add('grade_level_id', 'A grade-level announcement names a grade level and no class section.');
        } elseif ($audience === 'class_section' && ($section === null || $grade !== null)) {
            $validator->errors()->add('class_section_id', 'A class-section announcement names a class section and no grade level.');
        } elseif (in_array($audience, ['school', 'guardians'], true) && ($grade !== null || $section !== null)) {
            $validator->errors()->add('audience', 'This audience takes no grade level or class section.');
        }
    }
}
