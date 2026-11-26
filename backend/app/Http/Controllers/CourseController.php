<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Courses\StoreCourseRequest;
use App\Http\Requests\Courses\UpdateCourseRequest;
use App\Http\Resources\CourseResource;
use App\Models\Course;
use App\Services\Courses\CourseService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class CourseController extends Controller
{
    public function __construct(private readonly CourseService $courses) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['is_active' => ['true', 'false'], 'search' => 'text']);

        return $this->respondPage($this->courses->list($filters), CourseResource::class);
    }

    public function store(StoreCourseRequest $request): JsonResponse
    {
        return $this->respond(new CourseResource($this->courses->create($request->validated())), 201);
    }

    public function show(Course $course): JsonResponse
    {
        return $this->respond(new CourseResource($course->loadCount('groups')));
    }

    public function update(UpdateCourseRequest $request, Course $course): JsonResponse
    {
        return $this->respond(new CourseResource($this->courses->update($course, $request->validated())));
    }

    public function destroy(Course $course): Response
    {
        $this->courses->delete($course);

        return response()->noContent();
    }
}
