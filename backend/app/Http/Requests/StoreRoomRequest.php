<?php

namespace App\Http\Requests;

use App\Models\Room;
use Illuminate\Validation\Rule;

class StoreRoomRequest extends StrictJsonRequest
{
    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:50'],
            'name_ar' => ['bail', 'required', 'string', 'max:100'],
            'name_en' => ['bail', 'nullable', 'string', 'max:100'],
            'room_type' => ['bail', 'string', Rule::in(Room::TYPES)],
            'capacity' => ['bail', 'nullable', 'integer:strict', 'between:1,32767'],
        ];
    }

    protected function trimmedFields(): array
    {
        return ['code', 'name_ar', 'name_en'];
    }
}
