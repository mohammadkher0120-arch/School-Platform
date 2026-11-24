<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFeeCategoryRequest;
use App\Http\Requests\UpdateFeeCategoryRequest;
use App\Models\FeeCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeeCategoryController extends CatalogController
{
    protected function modelClass(): string
    {
        return FeeCategory::class;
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

    public function show(string $category): JsonResponse
    {
        return $this->showResponse($category);
    }

    public function store(StoreFeeCategoryRequest $request): JsonResponse
    {
        return $this->storeResponse($request->validated());
    }

    public function update(UpdateFeeCategoryRequest $request, string $category): JsonResponse
    {
        return $this->updateResponse($category, $request->validated());
    }
}
