<?php

declare(strict_types=1);

namespace App\Http\Requests\Groups;

use App\Models\Group;
use Illuminate\Validation\Validator;

final class UpdateGroupRequest extends StoreGroupRequest
{
    public function rules(): array
    {
        $rules = array_map(static fn (array $rules): array => ['sometimes', ...$rules], parent::rules());
        // The pair rules compare against the stored values in after(), since either side may be sent alone.
        $rules['end_date'] = ['sometimes', 'bail', 'required', 'date_format:Y-m-d'];
        $rules['end_time'] = ['sometimes', 'bail', 'required', 'date_format:H:i'];

        return $rules;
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
            /** @var Group $group */
            $group = $this->route('group');
            $data = $validator->getData();
            $start = $data['start_date'] ?? $group->start_date->toDateString();
            $end = $data['end_date'] ?? $group->end_date->toDateString();
            if ($end < $start) {
                $validator->errors()->add('end_date', 'The end date must be on or after the start date.');
            }
            $from = $data['start_time'] ?? substr($group->start_time, 0, 5);
            $to = $data['end_time'] ?? substr($group->end_time, 0, 5);
            if ($to <= $from) {
                $validator->errors()->add('end_time', 'The end time must be after the start time.');
            }
        }];
    }
}
