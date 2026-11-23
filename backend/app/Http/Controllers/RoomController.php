<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRoomRequest;
use App\Http\Requests\UpdateRoomRequest;
use App\Models\Room;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoomController extends CatalogController
{
    protected function modelClass(): string
    {
        return Room::class;
    }

    protected function extraFilters(): array
    {
        return ['room_type' => Room::TYPES];
    }

    protected function guardUpdate(Model $record, array $attributes): void
    {
        if ($record->isDirty('is_active') && ! $record->is_active && $record->sections()->where('is_active', true)->exists()) {
            $this->conflict('The room is assigned to active class sections.');
        }
    }

    protected function present(Model $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'code' => $record->code,
            'name_ar' => $record->name_ar,
            'name_en' => $record->name_en,
            'room_type' => $record->room_type,
            'capacity' => $record->capacity,
            'is_active' => $record->is_active,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->indexResponse($request);
    }

    public function show(string $room): JsonResponse
    {
        return $this->showResponse($room);
    }

    public function store(StoreRoomRequest $request): JsonResponse
    {
        return $this->storeResponse($request->validated());
    }

    public function update(UpdateRoomRequest $request, string $room): JsonResponse
    {
        return $this->updateResponse($room, $request->validated());
    }
}
