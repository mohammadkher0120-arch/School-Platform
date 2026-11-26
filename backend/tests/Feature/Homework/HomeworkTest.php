<?php

declare(strict_types=1);

namespace Tests\Feature\Homework;

use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class HomeworkTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_the_full_homework_cycle(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);

        $assignment = $this->actingAs($teacherUser, 'web')->postJson("/api/groups/{$group->id}/homework", [
            'title' => 'Chapter 3', 'description' => 'Solve exercises 1-10.', 'due_at' => now()->addDays(3)->toIso8601String(), 'max_score' => 10,
        ])->assertCreated()->assertJsonPath('data.max_score', '10.00')->assertJsonPath('data.is_open', true)->json('data.id');

        $this->actingAs($studentUser, 'web')->getJson("/api/homework/{$assignment}/submission")->assertOk()->assertJsonPath('data', null);
        $this->call('PUT', "/api/homework/{$assignment}/submission", ['body' => 'My answers'], [], ['attachment' => UploadedFile::fake()->create('answers.pdf', 100, 'application/pdf')], ['HTTP_ACCEPT' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.is_late', false)->assertJsonPath('data.body', 'My answers');
        $this->putJson("/api/homework/{$assignment}/submission", ['body' => 'Revised answers'])->assertOk()->assertJsonPath('data.body', 'Revised answers');
        $submission = HomeworkSubmission::query()->where('assignment_id', $assignment)->firstOrFail();
        $this->assertNotNull($submission->attachment_path, 'A text-only update keeps the earlier file.');

        $this->getJson('/api/me/homework?state=submitted')->assertOk()->assertJsonPath('data.0.id', $assignment)->assertJsonPath('data.0.my_state', 'submitted');

        $this->actingAs($teacherUser, 'web')->getJson("/api/homework/{$assignment}/submissions")->assertOk()
            ->assertJsonPath('data.0.student.id', $student->id)
            ->assertJsonPath('data.0.submission.id', $submission->id);
        $this->getJson('/api/teacher/homework/pending')->assertOk()->assertJsonPath('data.0.id', $submission->id);
        $this->postJson("/api/submissions/{$submission->id}/grade", ['score' => 11, 'feedback' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('score');
        $this->postJson("/api/submissions/{$submission->id}/grade", ['score' => 8.5, 'feedback' => 'Good work'])->assertOk()
            ->assertJsonPath('data.score', '8.50')->assertJsonPath('data.graded_by.id', $teacherUser->id);
        $this->getJson("/api/submissions/{$submission->id}/download")->assertOk();

        $this->actingAs($studentUser, 'web')->putJson("/api/homework/{$assignment}/submission", ['body' => 'Too late to change'])
            ->assertConflict()->assertJsonPath('error_code', 'submission_graded');
        $this->getJson("/api/submissions/{$submission->id}/download")->assertOk();
        $this->getJson('/api/me/homework?state=graded')->assertOk()->assertJsonPath('data.0.my_submission.score', '8.50');
        $this->postJson("/api/submissions/{$submission->id}/grade", ['score' => 10])->assertForbidden();
    }

    public function test_late_submissions_follow_the_assignment_setting(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);
        $closed = HomeworkAssignment::factory()->overdue()->create(['group_id' => $group->id]);
        $lateAllowed = HomeworkAssignment::factory()->overdue(allowLate: true)->create(['group_id' => $group->id]);
        $this->actingAs($studentUser, 'web');

        $this->putJson("/api/homework/{$closed->id}/submission", ['body' => 'x'])->assertConflict()->assertJsonPath('error_code', 'submission_closed');
        $this->putJson("/api/homework/{$lateAllowed->id}/submission", ['body' => 'x'])->assertCreated()->assertJsonPath('data.is_late', true);
        $this->putJson("/api/homework/{$lateAllowed->id}/submission", [])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->getJson('/api/me/homework?state=missed')->assertOk()->assertJsonPath('data.0.id', $closed->id);
    }

    public function test_only_actively_enrolled_students_hand_in_work(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$completedUser, $completed] = $this->studentAccount();
        [$outsiderUser] = $this->studentAccount();
        [$teacherUser] = $this->teacherAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($completed, $group, 'completed');
        $assignment = HomeworkAssignment::factory()->create(['group_id' => $group->id]);

        $this->actingAs($completedUser, 'web')->getJson("/api/homework/{$assignment->id}")->assertOk();
        $this->putJson("/api/homework/{$assignment->id}/submission", ['body' => 'x'])->assertForbidden();
        $this->actingAs($outsiderUser, 'web')->getJson("/api/homework/{$assignment->id}")->assertNotFound();
        $this->putJson("/api/homework/{$assignment->id}/submission", ['body' => 'x'])->assertNotFound();
        $this->actingAs($teacherUser, 'web')->putJson("/api/homework/{$assignment->id}/submission", ['body' => 'x'])->assertForbidden();
    }

    public function test_students_never_see_each_others_work(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        [$bobUser, $bob] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($alice, $group);
        $this->enroll($bob, $group);
        $assignment = HomeworkAssignment::factory()->create(['group_id' => $group->id]);
        $bobs = HomeworkSubmission::factory()->create(['assignment_id' => $assignment->id, 'student_id' => $bob->id, 'attachment_path' => 'homework/x.pdf']);

        $this->actingAs($aliceUser, 'web')->getJson("/api/homework/{$assignment->id}/submissions")->assertForbidden();
        $this->getJson("/api/submissions/{$bobs->id}/download")->assertNotFound();
        $this->getJson("/api/homework/{$assignment->id}/submission")->assertOk()->assertJsonPath('data', null);
        $this->postJson("/api/submissions/{$bobs->id}/grade", ['score' => 1])->assertForbidden();
        $this->getJson("/api/groups/{$group->id}/homework")->assertOk()->assertJsonPath('data.0.my_submission', null);
    }

    public function test_homework_with_submissions_is_kept_and_max_score_respects_given_scores(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher);
        $assignment = HomeworkAssignment::factory()->create(['group_id' => $group->id, 'max_score' => '20.00']);
        HomeworkSubmission::factory()->create(['assignment_id' => $assignment->id, 'score' => '15.00', 'graded_by' => $teacherUser->id, 'graded_at' => now()]);
        $empty = HomeworkAssignment::factory()->create(['group_id' => $group->id]);
        $this->actingAs($teacherUser, 'web');

        $this->patchJson("/api/homework/{$assignment->id}", ['max_score' => 10])->assertConflict()->assertJsonPath('error_code', 'max_score_below_grades');
        $this->patchJson("/api/homework/{$assignment->id}", ['max_score' => 15, 'allow_late' => true])->assertOk()->assertJsonPath('data.allow_late', true);
        $this->deleteJson("/api/homework/{$assignment->id}")->assertConflict()->assertJsonPath('error_code', 'resource_in_use');
        $this->deleteJson("/api/homework/{$empty->id}")->assertNoContent();
    }
}
