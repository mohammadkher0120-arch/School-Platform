<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStaffPositionRequest;
use App\Http\Requests\UpdateStaffPositionRequest;
use App\Models\Department;
use App\Models\StaffPosition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffPositionController extends CatalogController
{
    protected function modelClass(): string
    {
        return StaffPosition::class;
    }

    protected function extraFilters(): array
    {
        return ['department_id' => 'id'];
    }

    protected function applyFilter(Builder $query, string $name, string $value): void
    {
        $query->where($name, (int) $value);
    }

    protected function guardUpdate(Model $record, array $attributes): void
    {
        if ($record->isDirty('department_id') && $record->department_id !== null
            && ! Department::query()->whereKey($record->department_id)->where('is_active', true)->exists()) {
            $this->conflict('The department is inactive or does not exist.');
        }
        if ($record->isDirty('is_active') && ! $record->is_active && $record->staff()->where('is_active', true)->exists()) {
            $this->conflict('The position is held by active staff members.');
        }
    }

    protected function present(Model $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'code' => $record->code,
            'name_ar' => $record->name_ar,
            'name_en' => $record->name_en,
            'department_id' => $record->department_id === null ? null : (string) $record->department_id,
            'is_active' => $record->is_active,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->indexResponse($request);
    }

    public function show(string $position): JsonResponse
    {
        return $this->showResponse($position);
    }

    public function store(StoreStaffPositionRequest $request): JsonResponse
    {
        $department = $request->validated('department_id');
        if ($department !== null && ! Department::query()->whereKey($department)->where('is_active', true)->exists()) {
            $this->conflict('The department is inactive or does not exist.');
        }

        return $this->storeResponse($request->validated());
    }

    public function update(UpdateStaffPositionRequest $request, string $position): JsonResponse
    {
        return $this->updateResponse($position, $request->validated());
    }
}
