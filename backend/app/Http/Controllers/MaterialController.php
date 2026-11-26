<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Materials\StoreMaterialRequest;
use App\Http\Requests\Materials\UpdateMaterialRequest;
use App\Http\Resources\GroupMaterialResource;
use App\Models\Group;
use App\Models\GroupMaterial;
use App\Services\Materials\MaterialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MaterialController extends Controller
{
    public function __construct(private readonly MaterialService $materials) {}

    public function index(Request $request, Group $group): JsonResponse
    {
        $includeScheduled = $request->user()->can('manageMaterials', $group);

        return $this->respondCollection($this->materials->list($group, $includeScheduled), GroupMaterialResource::class);
    }

    public function store(StoreMaterialRequest $request, Group $group): JsonResponse
    {
        $material = $this->materials->create($group, $request->user(), $request->safe()->except('file'), $request->file('file'));

        return $this->respond(new GroupMaterialResource($material), 201);
    }

    public function update(UpdateMaterialRequest $request, GroupMaterial $material): JsonResponse
    {
        return $this->respond(new GroupMaterialResource($this->materials->update($material, $request->validated())));
    }

    public function destroy(GroupMaterial $material): Response
    {
        $this->materials->delete($material);

        return response()->noContent();
    }

    public function download(GroupMaterial $material): StreamedResponse
    {
        return $this->materials->download($material);
    }
}
