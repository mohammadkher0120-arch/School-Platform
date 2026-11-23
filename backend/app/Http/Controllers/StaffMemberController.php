<?php

namespace App\Http\Controllers;

use App\Http\Requests\LinkUserRequest;
use App\Http\Requests\StoreStaffMemberRequest;
use App\Http\Requests\UpdateStaffMemberRequest;
use App\Models\Department;
use App\Models\StaffMember;
use App\Models\StaffPosition;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffMemberController extends CatalogController
{
    protected function modelClass(): string
    {
        return StaffMember::class;
    }

    protected function searchColumns(): array
    {
        return ['employee_number', 'name_ar', 'name_en', 'national_id', 'phone', 'email'];
    }

    protected function extraFilters(): array
    {
        return ['department_id' => 'id', 'position_id' => 'id'];
    }

    protected function applyFilter(Builder $query, string $name, string $value): void
    {
        $query->where($name, (int) $value);
    }

    protected function guardUpdate(Model $record, array $attributes): void
    {
        if ($record->isDirty(['department_id', 'position_id'])) {
            $this->assertUsable($record->department_id, $record->position_id);
        }
    }

    /**
     * A staff member may only be placed in an active department and position, and the position must
     * belong to the department when it names one.
     */
    private function assertUsable(?int $departmentId, ?int $positionId): void
    {
        if ($departmentId !== null && ! Department::query()->whereKey($departmentId)->where('is_active', true)->exists()) {
            $this->conflict('The department is inactive or does not exist.');
        }
        if ($positionId === null) {
            return;
        }
        $position = StaffPosition::query()->whereKey($positionId)->where('is_active', true)->first();
        if ($position === null) {
            $this->conflict('The position is inactive or does not exist.');
        }
        if ($position->department_id !== null && $position->department_id !== $departmentId) {
            $this->conflict('The position belongs to a different department.');
        }
    }

    protected function present(Model $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'employee_number' => $record->employee_number,
            'name_ar' => $record->name_ar,
            'name_en' => $record->name_en,
            'national_id' => $record->national_id,
            'gender' => $record->gender,
            'birth_date' => $record->birth_date?->format('Y-m-d'),
            'phone' => $record->phone,
            'email' => $record->email,
            'hire_date' => $record->hire_date?->format('Y-m-d'),
            'department_id' => $record->department_id === null ? null : (string) $record->department_id,
            'position_id' => $record->position_id === null ? null : (string) $record->position_id,
            'user_id' => $record->user_id === null ? null : (string) $record->user_id,
            'is_active' => $record->is_active,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->indexResponse($request);
    }

    public function show(string $staff): JsonResponse
    {
        return $this->showResponse($staff);
    }

    public function store(StoreStaffMemberRequest $request): JsonResponse
    {
        $this->assertUsable($request->validated('department_id'), $request->validated('position_id'));

        return $this->storeResponse($request->validated());
    }

    public function update(UpdateStaffMemberRequest $request, string $staff): JsonResponse
    {
        return $this->updateResponse($staff, $request->validated());
    }

    public function linkUser(LinkUserRequest $request, string $staff): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $staff): StaffMember {
            $record = $this->find($staff, lock: true);
            $user = User::query()->lockForUpdate()->find($request->validated('user_id'));
            abort_if($user === null, 404);
            if (! $user->is_active) {
                $this->conflict('The user account is disabled.');
            }
            $record->user_id = $user->getKey();
            $record->save();

            return $record;
        });

        return $this->respond($this->present($record));
    }

    public function unlinkUser(string $staff): JsonResponse
    {
        $record = DB::transaction(function () use ($staff): StaffMember {
            $record = $this->find($staff, lock: true);
            $record->user_id = null;
            $record->save();

            return $record;
        });

        return $this->respond($this->present($record));
    }
}
