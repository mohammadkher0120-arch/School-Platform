<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\People\StoreTeacherRequest;
use App\Http\Requests\People\UpdateTeacherRequest;
use App\Http\Resources\TeacherResource;
use App\Models\Teacher;
use App\Services\People\TeacherService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TeacherController extends Controller
{
    public function __construct(private readonly TeacherService $teachers) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['is_active' => ['true', 'false'], 'search' => 'text']);

        return $this->respondPage($this->teachers->list($filters), TeacherResource::class);
    }

    public function store(StoreTeacherRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $account = $attributes['account'] ?? null;
        unset($attributes['account']);

        return $this->respond(new TeacherResource($this->teachers->create($attributes, $account)), 201);
    }

    public function show(Teacher $teacher): JsonResponse
    {
        return $this->respond(new TeacherResource($teacher->load('user')->loadCount('groups')));
    }

    public function update(UpdateTeacherRequest $request, Teacher $teacher): JsonResponse
    {
        return $this->respond(new TeacherResource($this->teachers->update($teacher, $request->validated())));
    }
}
