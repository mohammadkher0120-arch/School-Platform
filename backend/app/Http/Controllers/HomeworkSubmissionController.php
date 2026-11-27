<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Homework\GradeSubmissionRequest;
use App\Http\Requests\Homework\SubmitHomeworkRequest;
use App\Http\Resources\HomeworkSubmissionResource;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Services\Access\AccessScope;
use App\Services\Homework\HomeworkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HomeworkSubmissionController extends Controller
{
    public function __construct(
        private readonly HomeworkService $homework,
        private readonly AccessScope $scope,
    ) {}

    /** The signed-in student's own submission, or null before they hand anything in. */
    public function show(Request $request, HomeworkAssignment $assignment): JsonResponse
    {
        $submission = $this->homework->submissionOf($assignment, (int) $this->scope->studentId($request->user()));

        return $this->respond($submission === null ? null : HomeworkSubmissionResource::forStudent($submission, $assignment->resultsPublished()));
    }

    public function upsert(SubmitHomeworkRequest $request, HomeworkAssignment $assignment): JsonResponse
    {
        $student = Student::query()->findOrFail($this->scope->studentId($request->user()));
        $existed = $this->homework->submissionOf($assignment, $student->id) !== null;
        $submission = $this->homework->submit(
            $assignment,
            $student,
            $request->validated('body'),
            array_values($request->file('attachments', [])),
            array_map('intval', (array) $request->validated('remove_attachment_ids', [])),
        );

        return $this->respond(HomeworkSubmissionResource::forStudent($submission, $assignment->resultsPublished()), $existed ? 200 : 201);
    }

    public function grade(GradeSubmissionRequest $request, HomeworkSubmission $submission): JsonResponse
    {
        $graded = $this->homework->grade($submission, $request->user(), $request->validated('score'), $request->validated('feedback'));

        return $this->respond(new HomeworkSubmissionResource($graded->load(['student', 'grader:id,name', 'attachments'])));
    }
}
