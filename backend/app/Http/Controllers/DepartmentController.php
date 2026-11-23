<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Requests\UpdateDepartmentRequest;
use App\Models\Department;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentController extends CatalogController
{
    protected function modelClass(): string
    {
        return Department::class;
    }

    protected function guardUpdate(Model $record, array $attributes): void
    {
        if ($record->isDirty('is_active') && ! $record->is_active
            && ($record->positions()->where('is_active', true)->exists() || $record->staff()->where('is_active', true)->exists())) {
            $this->conflict('The department still has active positions or staff members.');
        }
    }

    protected function present(Model $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'code' => $record->code,
            'name_ar' => $record->name_ar,
            'name_en' => $record->name_en,
            'is_active' => $record->is_active,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->indexResponse($request);
    }

    public function show(string $department): JsonResponse
    {
        return $this->showResponse($department);
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        return $this->storeResponse($request->validated());
    }

    public function update(UpdateDepartmentRequest $request, string $department): JsonResponse
    {
        return $this->updateResponse($department, $request->validated());
    }
}
