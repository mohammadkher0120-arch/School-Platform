<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Homework\StoreHomeworkRequest;
use App\Http\Requests\Homework\UpdateHomeworkRequest;
use App\Http\Resources\HomeworkAssignmentResource;
use App\Http\Resources\HomeworkSubmissionResource;
use App\Http\Resources\RosterResource;
use App\Models\Group;
use App\Models\HomeworkAssignment;
use App\Services\Access\AccessScope;
use App\Services\Homework\HomeworkService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class HomeworkController extends Controller
{
    public function __construct(
        private readonly HomeworkService $homework,
        private readonly AccessScope $scope,
    ) {}

    public function index(Request $request, Group $group): JsonResponse
    {
        $studentId = $this->scope->restrictedStudentId($request->user(), $group);

        return $this->respondCollection($this->homework->list($group, $studentId), HomeworkAssignmentResource::class);
    }

    public function store(StoreHomeworkRequest $request, Group $group): JsonResponse
    {
        $assignment = $this->homework->create($group, $request->user(), $request->safe()->except('attachment'), $request->file('attachment'));

        return $this->respond(new HomeworkAssignmentResource($assignment), 201);
    }

    public function show(Request $request, HomeworkAssignment $assignment): JsonResponse
    {
        $studentId = $this->scope->restrictedStudentId($request->user(), $assignment->group);
        if ($studentId !== null) {
            $assignment->load(['submissions' => fn ($own) => $own->where('student_id', $studentId)]);
        } else {
            $assignment->loadCount('submissions');
        }

        return $this->respond(new HomeworkAssignmentResource($assignment));
    }

    public function update(UpdateHomeworkRequest $request, HomeworkAssignment $assignment): JsonResponse
    {
        return $this->respond(new HomeworkAssignmentResource($this->homework->update($assignment, $request->validated())));
    }

    public function destroy(HomeworkAssignment $assignment): Response
    {
        $this->homework->delete($assignment);

        return response()->noContent();
    }

    public function attachment(HomeworkAssignment $assignment): StreamedResponse
    {
        return $this->homework->downloadAttachment($assignment);
    }

    public function submissions(Request $request, HomeworkAssignment $assignment): JsonResponse
    {
        return $this->respond(RosterResource::present($this->homework->submissions($assignment), 'submission', HomeworkSubmissionResource::class, $request));
    }

    public function mine(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['state' => ['pending', 'submitted', 'graded', 'missed']]);
        $studentId = $this->scope->studentId($request->user());

        return $this->respondPage($studentId === null ? collect() : $this->homework->forStudent($studentId, $filters), HomeworkAssignmentResource::class);
    }

    public function gradingQueue(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['group_id' => 'id']);

        return $this->respondPage($this->homework->pendingFor($request->user(), $filters), HomeworkSubmissionResource::class);
    }
}
