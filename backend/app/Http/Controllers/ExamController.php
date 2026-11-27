<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AttachmentsRequest;
use App\Http\Requests\Exams\CorrectMarkRequest;
use App\Http\Requests\Exams\RecordMarksRequest;
use App\Http\Requests\Exams\ReplaceQuestionsRequest;
use App\Http\Requests\Exams\StoreExamRequest;
use App\Http\Requests\Exams\UpdateExamRequest;
use App\Http\Resources\CorrectionResource;
use App\Http\Resources\ExamAttemptResource;
use App\Http\Resources\ExamMarkResource;
use App\Http\Resources\ExamQuestionResource;
use App\Http\Resources\ExamResource;
use App\Http\Resources\RosterResource;
use App\Http\Resources\StudentSummary;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamMark;
use App\Models\Group;
use App\Services\Access\AccessScope;
use App\Services\Exams\ExamService;
use App\Services\Exams\OnlineExamService;
use App\Services\Groups\RosterEntry;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ExamController extends Controller
{
    public function __construct(
        private readonly ExamService $exams,
        private readonly OnlineExamService $online,
        private readonly AccessScope $scope,
    ) {}

    public function index(Request $request, Group $group): JsonResponse
    {
        $studentId = $this->scope->restrictedStudentId($request->user(), $group);

        return $this->respondCollection($this->exams->list($group, $studentId), ExamResource::class);
    }

    public function store(StoreExamRequest $request, Group $group): JsonResponse
    {
        return $this->respond(new ExamResource($this->exams->create($group, $request->user(), $request->validated())), 201);
    }

    public function show(Request $request, Exam $exam): JsonResponse
    {
        $studentId = $this->scope->restrictedStudentId($request->user(), $exam->group);

        return $this->respond(new ExamResource($this->exams->show($exam, $studentId)));
    }

    public function update(UpdateExamRequest $request, Exam $exam): JsonResponse
    {
        return $this->respond(new ExamResource($this->exams->update($exam, $request->validated())));
    }

    public function destroy(Exam $exam): Response
    {
        $this->exams->delete($exam);

        return response()->noContent();
    }

    /** Every student and their mark. A student sees only their own line, and their mark once published. */
    public function marks(Request $request, Exam $exam): JsonResponse
    {
        $studentId = $this->scope->restrictedStudentId($request->user(), $exam->group);

        return $this->respond(RosterResource::present($this->exams->marks($exam, $studentId), 'mark', ExamMarkResource::class, $request));
    }

    public function recordMarks(RecordMarksRequest $request, Exam $exam): JsonResponse
    {
        $this->exams->recordMarks($exam, $request->validated('marks'));

        return $this->respond(RosterResource::present($this->exams->marks($exam, null), 'mark', ExamMarkResource::class, $request));
    }

    public function correct(CorrectMarkRequest $request, ExamMark $mark): JsonResponse
    {
        $corrected = $this->exams->correct($mark, $request->user(), $request->validated('score'), (bool) $request->validated('is_absent'), $request->validated('reason'));

        return $this->respond(new ExamMarkResource($corrected));
    }

    public function corrections(ExamMark $mark): JsonResponse
    {
        return $this->respondCollection($this->exams->corrections($mark), CorrectionResource::class);
    }

    public function publish(Exam $exam): JsonResponse
    {
        return $this->respond(new ExamResource($this->exams->publish($exam)));
    }

    public function addAttachments(AttachmentsRequest $request, Exam $exam): JsonResponse
    {
        return $this->respond(new ExamResource($this->exams->addAttachments($exam, $request->user(), array_values($request->file('attachments', [])))));
    }

    public function questions(Exam $exam): JsonResponse
    {
        return $this->respondCollection($this->online->questions($exam), ExamQuestionResource::class);
    }

    public function replaceQuestions(ReplaceQuestionsRequest $request, Exam $exam): JsonResponse
    {
        return $this->respondCollection($this->online->replaceQuestions($exam, $request->validated('questions')), ExamQuestionResource::class);
    }

    /** Every student of the group with their attempt: not started, in progress, handed in or graded. */
    public function attempts(Exam $exam): JsonResponse
    {
        $published = $exam->resultsPublished();

        return $this->respond(array_map(static fn (RosterEntry $entry): array => [
            'student' => StudentSummary::of($entry->student),
            'attempt' => $entry->record instanceof ExamAttempt ? ExamAttemptResource::summary($entry->record, $published, true) : null,
        ], $this->online->attempts($exam)));
    }

    /** The signed-in student's exams across their groups. */
    public function mine(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request);
        $studentId = $this->scope->studentId($request->user());

        return $this->respondPage($studentId === null ? collect() : $this->exams->forStudent($studentId, $filters['after_id']), ExamResource::class);
    }
}
