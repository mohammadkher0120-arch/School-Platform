<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\People\StoreStudentRequest;
use App\Http\Requests\People\UpdateStudentRequest;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use App\Services\People\StudentService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StudentController extends Controller
{
    public function __construct(private readonly StudentService $students) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, [
            'status' => ['active', 'inactive', 'archived'],
            'group_id' => 'id',
            'search' => 'text',
        ]);

        return $this->respondPage($this->students->list($request->user(), $filters), StudentResource::class);
    }

    public function store(StoreStudentRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $account = $attributes['account'] ?? null;
        unset($attributes['account']);

        return $this->respond(new StudentResource($this->students->create($attributes, $account)->load('user')), 201);
    }

    public function show(Student $student): JsonResponse
    {
        return $this->respond(new StudentResource($student->load('user')));
    }

    public function update(UpdateStudentRequest $request, Student $student): JsonResponse
    {
        return $this->respond(new StudentResource($this->students->update($student, $request->validated())->load('user')));
    }

    public function archive(Student $student): JsonResponse
    {
        return $this->respond(new StudentResource($this->students->archive($student)->load('user')));
    }
}
