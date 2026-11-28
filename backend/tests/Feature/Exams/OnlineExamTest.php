<?php

declare(strict_types=1);

namespace Tests\Feature\Exams;

use App\Models\Attachment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class OnlineExamTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_the_full_online_exam_cycle(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);
        $this->actingAs($teacherUser, 'web');

        $this->postJson("/api/groups/{$group->id}/exams", ['mode' => 'online', 'title' => 'Unit 1', 'max_score' => 10])
            ->assertUnprocessable()->assertJsonValidationErrors(['opens_at', 'closes_at', 'duration_minutes']);
        $this->postJson("/api/groups/{$group->id}/exams", ['mode' => 'online', 'title' => 'Unit 1', 'max_score' => 10, 'exam_date' => '2026-12-01',
            'opens_at' => now()->subMinute()->toIso8601String(), 'closes_at' => now()->addDay()->toIso8601String(), 'duration_minutes' => 30])
            ->assertUnprocessable()->assertJsonValidationErrors('exam_date');
        $examId = $this->postJson("/api/groups/{$group->id}/exams", [
            'mode' => 'online', 'title' => 'Unit 1', 'max_score' => 10, 'instructions' => 'Answer everything.',
            'opens_at' => now()->subMinute()->toIso8601String(), 'closes_at' => now()->addDay()->toIso8601String(), 'duration_minutes' => 30,
        ])->assertCreated()->assertJsonPath('data.mode', 'online')->assertJsonPath('data.is_open', true)->assertJsonPath('data.duration_minutes', 30)->json('data.id');
        $this->assertSame('exam_scheduled', UserNotification::query()->where('user_id', $studentUser->id)->value('type')?->value);

        $this->putJson("/api/exams/{$examId}/questions", ['questions' => [
            ['kind' => 'single', 'body' => 'Q1', 'points' => 2, 'options' => [['body' => 'a', 'is_correct' => true], ['body' => 'b', 'is_correct' => true]]],
        ]])->assertUnprocessable()->assertJsonValidationErrors('questions.0.options');
        $this->putJson("/api/exams/{$examId}/questions", ['questions' => [
            ['kind' => 'text', 'body' => 'Q', 'points' => 2, 'options' => [['body' => 'a']]],
        ]])->assertUnprocessable()->assertJsonValidationErrors('questions.0.options');
        $questions = $this->putJson("/api/exams/{$examId}/questions", ['questions' => [
            ['kind' => 'single', 'body' => '2 + 3 =', 'points' => 2, 'options' => [['body' => '4'], ['body' => '5', 'is_correct' => true]]],
            ['kind' => 'multiple', 'body' => 'Even numbers', 'points' => 3, 'options' => [['body' => '2', 'is_correct' => true], ['body' => '3'], ['body' => '4', 'is_correct' => true]]],
            ['kind' => 'text', 'body' => 'Explain', 'points' => 5],
        ]])->assertOk()->assertJsonPath('data.0.options.1.is_correct', true)->json('data');
        $this->getJson("/api/exams/{$examId}")->assertOk()->assertJsonPath('data.max_score', '10.00')->assertJsonPath('data.questions_count', 3);
        [$single, $multiple, $text] = $questions;

        // The student starts, sees no correct answers, and resumes the same attempt.
        $this->actingAs($studentUser, 'web');
        $this->getJson('/api/me/exams')->assertOk()->assertJsonPath('data.0.id', $examId)->assertJsonPath('data.0.my_attempt', null);
        $attempt = $this->postJson("/api/exams/{$examId}/attempt")->assertCreated()
            ->assertJsonPath('data.status', 'in_progress')->assertJsonPath('data.questions.0.options.0.is_correct', null)
            ->assertJsonPath('data.exam.instructions', 'Answer everything.')->json('data');
        $this->assertEqualsWithDelta(30 * 60, $attempt['remaining_seconds'], 5);
        $this->postJson("/api/exams/{$examId}/attempt")->assertOk()->assertJsonPath('data.id', $attempt['id']);

        $this->actingAs($teacherUser, 'web')->putJson("/api/exams/{$examId}/questions", ['questions' => []])
            ->assertConflict()->assertJsonPath('error_code', 'exam_has_attempts');

        $this->actingAs($studentUser, 'web');
        $this->putJson("/api/attempts/{$attempt['id']}/answers", ['answers' => [['question_id' => $single['id'], 'option_ids' => [$multiple['options'][0]['id']]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.0.option_ids');
        $this->putJson("/api/attempts/{$attempt['id']}/answers", ['answers' => [['question_id' => $single['id'], 'option_ids' => [$single['options'][0]['id'], $single['options'][1]['id']]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.0.option_ids');
        $this->putJson("/api/attempts/{$attempt['id']}/answers", ['answers' => [
            ['question_id' => $single['id'], 'option_ids' => [$single['options'][1]['id']]],
            ['question_id' => $multiple['id'], 'option_ids' => [$multiple['options'][0]['id']]],
            ['question_id' => $text['id'], 'text' => 'Because.'],
        ]])->assertOk()->assertJsonPath('data.questions.0.answer.option_ids', [$single['options'][1]['id']])->assertJsonPath('data.questions.2.answer.text', 'Because.');
        $this->call('POST', "/api/attempts/{$attempt['id']}/files", [], [], ['attachments' => [UploadedFile::fake()->image('sheet.jpg')]], ['HTTP_ACCEPT' => 'application/json'])
            ->assertOk()->assertJsonPath('data.attachments.0.name', 'sheet.jpg');

        $this->postJson("/api/attempts/{$attempt['id']}/submit")->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.score', null);
        $this->postJson("/api/attempts/{$attempt['id']}/submit")->assertConflict()->assertJsonPath('error_code', 'attempt_already_submitted');
        $this->putJson("/api/attempts/{$attempt['id']}/answers", ['answers' => [['question_id' => $text['id'], 'text' => 'Later']]])
            ->assertConflict()->assertJsonPath('error_code', 'attempt_closed');
        $this->postJson("/api/exams/{$examId}/attempt")->assertConflict()->assertJsonPath('error_code', 'attempt_already_submitted');
        $this->assertSame('exam_submitted', UserNotification::query()->where('user_id', $teacherUser->id)->value('type')?->value);

        // The teacher grades the written answer; the automatic part is already scored.
        $this->actingAs($teacherUser, 'web');
        $this->getJson('/api/teacher/exams/pending')->assertOk()->assertJsonPath('data.0.id', $attempt['id'])->assertJsonPath('data.0.exam.title', 'Unit 1');
        $this->getJson("/api/exams/{$examId}/attempts")->assertOk()->assertJsonPath('data.0.attempt.status', 'submitted');
        $this->getJson("/api/attempts/{$attempt['id']}")->assertOk()->assertJsonPath('data.auto_score', '2.00')
            ->assertJsonPath('data.questions.0.answer.points', '2.00')->assertJsonPath('data.questions.1.answer.points', '0.00')
            ->assertJsonPath('data.questions.1.answer.is_correct', false)->assertJsonPath('data.questions.2.answer.points', null);
        $this->postJson("/api/attempts/{$attempt['id']}/grade", ['feedback' => 'x'])->assertConflict()->assertJsonPath('error_code', 'grading_incomplete');
        $this->postJson("/api/attempts/{$attempt['id']}/grade", ['answers' => [['question_id' => $text['id'], 'points' => 6]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.0.points');
        $this->postJson("/api/attempts/{$attempt['id']}/grade", ['answers' => [['question_id' => $text['id'], 'points' => 4, 'feedback' => 'Good']], 'feedback' => 'Well done'])
            ->assertOk()->assertJsonPath('data.status', 'graded')->assertJsonPath('data.score', '6.00')->assertJsonPath('data.graded_by.id', $teacherUser->id);

        // Hidden until published, then visible with the correct answers.
        $this->actingAs($studentUser, 'web');
        $this->getJson("/api/exams/{$examId}/attempt")->assertOk()->assertJsonPath('data.status', 'graded')->assertJsonPath('data.score', null)
            ->assertJsonPath('data.questions.0.options.1.is_correct', null)->assertJsonPath('data.feedback', null);
        $this->getJson("/api/groups/{$group->id}/exams")->assertOk()->assertJsonPath('data.0.my_attempt.score', null);
        $this->actingAs($teacherUser, 'web')->postJson("/api/exams/{$examId}/publish")->assertConflict()->assertJsonPath('error_code', 'exam_still_open');
        $this->travel(2)->days();
        $this->postJson("/api/exams/{$examId}/publish")->assertOk()->assertJsonPath('data.results_published', true);
        $this->actingAs($studentUser, 'web');
        $this->getJson("/api/exams/{$examId}/attempt")->assertOk()->assertJsonPath('data.score', '6.00')->assertJsonPath('data.feedback', 'Well done')
            ->assertJsonPath('data.questions.0.options.1.is_correct', true)->assertJsonPath('data.questions.2.answer.feedback', 'Good');
        $this->getJson('/api/me/exams')->assertOk()->assertJsonPath('data.0.my_attempt.score', '6.00');
        $this->assertTrue(UserNotification::query()->where('user_id', $studentUser->id)->where('type', 'exam_graded')->exists());
    }

    public function test_time_runs_out_and_a_choice_only_exam_grades_itself(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);
        $exam = Exam::factory()->online()->create(['group_id' => $group->id, 'created_by' => $teacherUser->id, 'results_published_at' => now()]);
        $question = ExamQuestion::query()->create(['exam_id' => $exam->id, 'position' => 1, 'kind' => 'single', 'body' => 'Q', 'points' => '5']);
        $right = $question->options()->create(['position' => 1, 'body' => 'yes', 'is_correct' => true]);
        $question->options()->create(['position' => 2, 'body' => 'no']);
        $this->actingAs($studentUser, 'web');

        $attemptId = $this->postJson("/api/exams/{$exam->id}/attempt")->assertCreated()->json('data.id');
        $this->putJson("/api/attempts/{$attemptId}/answers", ['answers' => [['question_id' => $question->id, 'option_ids' => [$right->id]]]])->assertOk();
        $this->travel(31)->minutes();

        $this->putJson("/api/attempts/{$attemptId}/answers", ['answers' => [['question_id' => $question->id, 'option_ids' => []]]])
            ->assertConflict()->assertJsonPath('error_code', 'attempt_closed');
        $attempt = ExamAttempt::query()->findOrFail($attemptId);
        $this->assertTrue($attempt->submitted_at->equalTo($attempt->deadline_at), 'An expired attempt is handed in at its deadline.');
        $this->assertSame('5.00', $attempt->score);
        $this->assertNotNull($attempt->graded_at);
        $this->assertNull($attempt->graded_by);
        $this->getJson("/api/exams/{$exam->id}/attempt")->assertOk()->assertJsonPath('data.status', 'graded')->assertJsonPath('data.score', '5.00');
    }

    public function test_the_command_closes_abandoned_attempts(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $exam = Exam::factory()->online()->create(['group_id' => $group->id]);
        ExamQuestion::query()->create(['exam_id' => $exam->id, 'position' => 1, 'kind' => 'text', 'body' => 'Q', 'points' => '5']);
        $attempt = ExamAttempt::query()->create(['exam_id' => $exam->id, 'student_id' => $student->id, 'started_at' => now()->subHour(), 'deadline_at' => now()->subMinute()]);

        $this->artisan('exams:finalize-expired')->assertSuccessful();

        $attempt->refresh();
        $this->assertNotNull($attempt->submitted_at);
        $this->assertNotNull($attempt->graded_at, 'An unanswered written question scores zero, so nothing is left to grade.');
        $this->assertSame('0.00', $attempt->score);
        $this->assertTrue(UserNotification::query()->where('user_id', $teacherUser->id)->where('type', 'exam_submitted')->exists());
    }

    public function test_the_window_readiness_and_mode_are_enforced(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);
        $later = Exam::factory()->online()->create(['group_id' => $group->id, 'opens_at' => now()->addHour(), 'closes_at' => now()->addDay()]);
        ExamQuestion::query()->create(['exam_id' => $later->id, 'position' => 1, 'kind' => 'text', 'body' => 'Q', 'points' => '5']);
        $empty = Exam::factory()->online()->create(['group_id' => $group->id]);
        $offline = Exam::factory()->create(['group_id' => $group->id]);
        $closing = Exam::factory()->online()->create(['group_id' => $group->id, 'closes_at' => now()->addMinutes(10), 'duration_minutes' => 30]);
        ExamQuestion::query()->create(['exam_id' => $closing->id, 'position' => 1, 'kind' => 'text', 'body' => 'Q', 'points' => '5']);
        $this->actingAs($studentUser, 'web');

        $this->postJson("/api/exams/{$later->id}/attempt")->assertConflict()->assertJsonPath('error_code', 'exam_not_open');
        $this->postJson("/api/exams/{$empty->id}/attempt")->assertConflict()->assertJsonPath('error_code', 'exam_not_ready');
        $this->postJson("/api/exams/{$offline->id}/attempt")->assertConflict()->assertJsonPath('error_code', 'exam_not_online');
        $deadline = $this->postJson("/api/exams/{$closing->id}/attempt")->assertCreated()->json('data.deadline_at');
        $this->assertSame($closing->closes_at->toIso8601String(), $deadline, 'The deadline never passes the closing time.');

        $this->actingAs($teacherUser, 'web');
        $this->postJson("/api/exams/{$offline->id}/marks", ['marks' => []])->assertUnprocessable();
        $this->postJson("/api/exams/{$closing->id}/marks", ['marks' => [['student_id' => $student->id, 'score' => 1]]])
            ->assertConflict()->assertJsonPath('error_code', 'exam_is_online');
        $this->patchJson("/api/exams/{$closing->id}", ['duration_minutes' => 60])->assertConflict()->assertJsonPath('error_code', 'exam_has_attempts');
        $this->patchJson("/api/exams/{$closing->id}", ['closes_at' => now()->addDay()->toIso8601String()])->assertOk();
        $this->patchJson("/api/exams/{$closing->id}", ['exam_date' => '2026-12-01'])->assertUnprocessable()->assertJsonValidationErrors('exam_date');
        $this->patchJson("/api/exams/{$offline->id}", ['duration_minutes' => 60])->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');
        $this->deleteJson("/api/exams/{$closing->id}")->assertConflict()->assertJsonPath('error_code', 'resource_in_use');
        $this->deleteJson("/api/exams/{$empty->id}")->assertNoContent();
    }

    public function test_an_exam_paper_without_questions_is_graded_by_score(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        [$otherUser, $other] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);
        $this->enroll($other, $group);
        $exam = Exam::factory()->online()->create(['group_id' => $group->id, 'max_score' => '20.00', 'opens_at' => now()->addMinutes(5)]);
        $json = ['HTTP_ACCEPT' => 'application/json'];

        $this->actingAs($teacherUser, 'web')->call('POST', "/api/exams/{$exam->id}/attachments", [], [], ['attachments' => [UploadedFile::fake()->create('paper.pdf', 30, 'application/pdf')]], $json)
            ->assertOk()->assertJsonPath('data.attachments.0.name', 'paper.pdf');
        $paper = Attachment::query()->where('exam_id', $exam->id)->firstOrFail();

        // The paper stays hidden until the exam opens.
        $this->actingAs($studentUser, 'web');
        $this->getJson("/api/exams/{$exam->id}")->assertOk()->assertJsonPath('data.attachments', []);
        $this->get("/api/attachments/{$paper->id}/download")->assertForbidden();
        $this->travel(6)->minutes();
        $this->get("/api/attachments/{$paper->id}/download")->assertOk();

        $attemptId = $this->postJson("/api/exams/{$exam->id}/attempt")->assertCreated()->assertJsonPath('data.exam.attachments.0.name', 'paper.pdf')->json('data.id');
        $this->call('POST', "/api/attempts/{$attemptId}/files", [], [], ['attachments' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]], $json)->assertOk();
        $sheet = Attachment::query()->where('attempt_id', $attemptId)->orderBy('id')->firstOrFail();
        $this->deleteJson("/api/attachments/{$sheet->id}")->assertNoContent();
        $this->actingAs($otherUser, 'web')->get("/api/attachments/{$paper->id}/download")->assertOk();
        $this->getJson("/api/attempts/{$attemptId}")->assertNotFound();
        $this->actingAs($studentUser, 'web')->postJson("/api/attempts/{$attemptId}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');

        $this->actingAs($teacherUser, 'web');
        $this->deleteJson("/api/attachments/{$paper->id}")->assertConflict()->assertJsonPath('error_code', 'exam_has_attempts');
        $this->postJson("/api/attempts/{$attemptId}/grade", [])->assertUnprocessable();
        $this->postJson("/api/attempts/{$attemptId}/grade", ['score' => 25])->assertConflict()->assertJsonPath('error_code', 'mark_exceeds_maximum');
        $this->postJson("/api/attempts/{$attemptId}/grade", ['score' => 17.5])->assertOk()->assertJsonPath('data.score', '17.50');
        $this->getJson("/api/exams/{$exam->id}/attempts")->assertOk()->assertJsonCount(2, 'data');
    }
}
