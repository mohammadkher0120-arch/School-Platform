<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAssessmentTypeRequest;
use App\Http\Requests\UpdateAssessmentTypeRequest;
use App\Models\AssessmentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssessmentTypeController extends CatalogController
{
    protected function modelClass(): string
    {
        return AssessmentType::class;
    }

    protected function present(Model $record): array
    {
        return [
            'id' => (string) $record->getKey(), 'code' => $record->code, 'name_ar' => $record->name_ar,
            'name_en' => $record->name_en, 'is_active' => $record->is_active,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->indexResponse($request);
    }

    public function show(string $type): JsonResponse
    {
        return $this->showResponse($type);
    }

    public function store(StoreAssessmentTypeRequest $request): JsonResponse
    {
        return $this->storeResponse($request->validated());
    }

    public function update(UpdateAssessmentTypeRequest $request, string $type): JsonResponse
    {
        return $this->updateResponse($type, $request->validated());
    }
}
