<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Enrollments\StoreEnrollmentRequest;
use App\Http\Requests\Enrollments\UpdateEnrollmentRequest;
use App\Http\Resources\EnrollmentResource;
use App\Models\Enrollment;
use App\Models\Group;
use App\Services\Enrollments\EnrollmentService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EnrollmentController extends Controller
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    public function index(Request $request, Group $group): JsonResponse
    {
        $filters = Keyset::parse($request, ['status' => ['active', 'withdrawn', 'completed']]);

        return $this->respondPage($this->enrollments->listForGroup($group, $filters), EnrollmentResource::class);
    }

    public function store(StoreEnrollmentRequest $request, Group $group): JsonResponse
    {
        return $this->respond(new EnrollmentResource($this->enrollments->enroll($group, $request->validated())->load('student')), 201);
    }

    public function update(UpdateEnrollmentRequest $request, Enrollment $enrollment): JsonResponse
    {
        return $this->respond(new EnrollmentResource($this->enrollments->update($enrollment, $request->validated())->load('student')));
    }
}
