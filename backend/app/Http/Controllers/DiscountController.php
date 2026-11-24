<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDiscountRequest;
use App\Http\Requests\UpdateDiscountRequest;
use App\Models\Discount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DiscountController extends CatalogController
{
    protected function modelClass(): string
    {
        return Discount::class;
    }

    protected function extraFilters(): array
    {
        return ['kind' => ['percentage', 'fixed'], 'is_scholarship' => ['true', 'false']];
    }

    protected function applyFilter(Builder $query, string $name, string $value): void
    {
        $name === 'is_scholarship' ? $query->where($name, $value === 'true') : $query->where($name, $value);
    }

    protected function present(Model $record): array
    {
        return [
            'id' => (string) $record->getKey(), 'code' => $record->code, 'name_ar' => $record->name_ar, 'name_en' => $record->name_en,
            'kind' => $record->kind, 'value' => $record->value, 'is_scholarship' => $record->is_scholarship, 'is_active' => $record->is_active,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->indexResponse($request);
    }

    public function show(string $discount): JsonResponse
    {
        return $this->showResponse($discount);
    }

    public function store(StoreDiscountRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        if ($attributes['kind'] === 'percentage' && (float) $attributes['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'A percentage discount cannot exceed 100.']);
        }

        return $this->storeResponse($attributes);
    }

    public function update(UpdateDiscountRequest $request, string $discount): JsonResponse
    {
        $attributes = $request->validated();
        if (isset($attributes['value']) && $this->find($discount)->kind === 'percentage' && (float) $attributes['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'A percentage discount cannot exceed 100.']);
        }

        return $this->updateResponse($discount, $attributes);
    }
}
