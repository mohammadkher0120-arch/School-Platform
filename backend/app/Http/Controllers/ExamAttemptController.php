<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AttachmentsRequest;
use App\Http\Requests\Exams\GradeAttemptRequest;
use App\Http\Requests\Exams\SaveAnswersRequest;
use App\Http\Resources\ExamAttemptResource;
use App\Http\Resources\StudentSummary;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Student;
use App\Services\Access\AccessScope;
use App\Services\Exams\OnlineExamService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Taking an online exam (the student) and grading it (whoever runs the group).
 */
final class ExamAttemptController extends Controller
{
    public function __construct(
        private readonly OnlineExamService $online,
        private readonly AccessScope $scope,
    ) {}

    /** Start the exam, or resume the attempt already running. */
    public function start(Request $request, Exam $exam): JsonResponse
    {
        $student = Student::query()->findOrFail($this->scope->studentId($request->user()));
        [$attempt, $created] = $this->online->start($exam, $student);

        return $this->respond(ExamAttemptResource::forStudent($this->online->detail($attempt)), $created ? 201 : 200);
    }

    /** The signed-in student's attempt at this exam, or null before they start it. */
    public function own(Request $request, Exam $exam): JsonResponse
    {
        $attempt = $this->online->attemptOf($exam, (int) $this->scope->studentId($request->user()));

        return $this->respond($attempt === null ? null : ExamAttemptResource::forStudent($attempt));
    }

    public function show(Request $request, ExamAttempt $attempt): JsonResponse
    {
        return $this->present($request, $this->online->detail($attempt));
    }

    public function saveAnswers(SaveAnswersRequest $request, ExamAttempt $attempt): JsonResponse
    {
        return $this->present($request, $this->online->saveAnswers($attempt, $request->validated('answers')));
    }

    public function addFiles(AttachmentsRequest $request, ExamAttempt $attempt): JsonResponse
    {
        return $this->present($request, $this->online->addFiles($attempt, $request->user(), array_values($request->file('attachments', []))));
    }

    public function submit(Request $request, ExamAttempt $attempt): JsonResponse
    {
        return $this->present($request, $this->online->submit($attempt));
    }

    public function grade(GradeAttemptRequest $request, ExamAttempt $attempt): JsonResponse
    {
        $graded = $this->online->grade($attempt, $request->user(), $request->validated('answers', []), $request->validated('score'), $request->validated('feedback'));

        return $this->respond(new ExamAttemptResource($graded));
    }

    /** Handed-in attempts waiting for grading in the groups the account runs, oldest first. */
    public function gradingQueue(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['group_id' => 'id']);
        $page = Keyset::page($this->online->pendingFor($request->user(), $filters), static fn (ExamAttempt $attempt): array => [
            ...ExamAttemptResource::summary($attempt, true, true),
            'student' => StudentSummary::of($attempt->student),
            'exam' => [
                'id' => $attempt->exam->id,
                'title' => $attempt->exam->title,
                'max_score' => $attempt->exam->max_score,
                'group' => ['id' => $attempt->exam->group->id, 'name' => $attempt->exam->group->name],
            ],
        ]);

        return $this->respond($page['data'], 200, $page['meta']);
    }

    /** The student sees their own attempt through the student view; whoever runs the group sees all of it. */
    private function present(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $own = $this->scope->studentId($request->user()) === $attempt->student_id;

        return $this->respond($own ? ExamAttemptResource::forStudent($attempt) : new ExamAttemptResource($attempt));
    }
}
