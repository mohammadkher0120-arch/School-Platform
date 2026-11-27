<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\NotificationType;
use App\Jobs\DeliverNotifications;
use App\Models\Exam;
use App\Models\GroupSession;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class NotificationTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_group_events_reach_active_students_with_a_login_only(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$activeUser, $active] = $this->studentAccount();
        [$withdrawnUser, $withdrawn] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($active, $group);
        $this->enroll($withdrawn, $group, 'withdrawn');
        $this->enroll(Student::factory()->create(), $group);

        $this->actingAs($teacherUser, 'web')->postJson("/api/groups/{$group->id}/materials", ['title' => 'Recording', 'type' => 'link', 'external_url' => 'https://v.example.test/1'])->assertCreated();
        $assignment = $this->postJson("/api/groups/{$group->id}/homework", ['title' => 'Essay', 'description' => 'Write it', 'due_at' => now()->addDay()->toIso8601String()])->assertCreated()->json('data.id');

        $types = fn (int $userId): array => UserNotification::query()->where('user_id', $userId)->orderBy('id')->pluck('type')->map->value->all();
        $this->assertSame(['material_published', 'homework_assigned'], $types($activeUser->id));
        $this->assertSame([], $types($withdrawnUser->id));
        $this->assertSame([], $types($teacherUser->id));
        $this->assertSame($assignment, UserNotification::query()->where('user_id', $activeUser->id)->where('type', 'homework_assigned')->value('data')['assignment_id']);
    }

    public function test_personal_events_reach_the_student_concerned(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$aliceUser, $alice] = $this->studentAccount();
        [$bobUser, $bob] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($alice, $group);
        $this->enroll($bob, $group);
        $session = GroupSession::factory()->create(['group_id' => $group->id]);
        $exam = Exam::factory()->create(['group_id' => $group->id]);
        $submission = HomeworkSubmission::factory()->create(['assignment_id' => HomeworkAssignment::factory()->create(['group_id' => $group->id])->id, 'student_id' => $alice->id]);
        $this->actingAs($teacherUser, 'web');

        $this->postJson("/api/sessions/{$session->id}/attendance", ['records' => [['student_id' => $alice->id, 'status' => 'present'], ['student_id' => $bob->id, 'status' => 'absent']]])->assertOk();
        $this->postJson("/api/exams/{$exam->id}/marks", ['marks' => [['student_id' => $alice->id, 'score' => 15]]])->assertOk();
        $this->postJson("/api/submissions/{$submission->id}/grade", ['score' => 9])->assertOk();
        $types = fn (int $userId): array => UserNotification::query()->where('user_id', $userId)->orderBy('type')->pluck('type')->map->value->all();
        $this->assertSame([], $types($aliceUser->id), 'Results reach the student only once published.');

        $this->postJson("/api/exams/{$exam->id}/publish")->assertOk();
        $this->postJson("/api/homework/{$submission->assignment_id}/publish")->assertOk();
        $this->postJson("/api/homework/{$submission->assignment_id}/publish")->assertOk();
        $this->actingAs($this->admin(), 'web')->postJson('/api/invoices', ['student_id' => $bob->id, 'lines' => [['description' => 'Course', 'amount' => '10.00']]])->assertCreated();

        $this->assertSame(['exam_graded', 'homework_graded'], $types($aliceUser->id));
        $this->assertSame(['attendance_absent', 'invoice_issued'], $types($bobUser->id));
    }

    public function test_hand_ins_reach_the_group_teacher(): void
    {
        [$teacherUser, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);
        $assignment = HomeworkAssignment::factory()->create(['group_id' => $group->id]);
        $this->actingAs($studentUser, 'web');

        $this->putJson("/api/homework/{$assignment->id}/submission", ['body' => 'First'])->assertCreated();
        $this->putJson("/api/homework/{$assignment->id}/submission", ['body' => 'Revised'])->assertOk();

        $received = UserNotification::query()->where('user_id', $teacherUser->id)->get();
        $this->assertCount(1, $received, 'Only the first hand-in notifies.');
        $this->assertSame('homework_submitted', $received->first()->type->value);
        $this->assertStringContainsString($student->full_name, $received->first()->body);
        $this->assertSame($assignment->id, $received->first()->data['assignment_id']);
    }

    public function test_a_job_queued_by_an_earlier_release_still_delivers(): void
    {
        [$user, $student] = $this->studentAccount();
        // A job without explicit accounts is stored without userIds: the same payload an earlier release queued.
        $stored = serialize(new DeliverNotifications(NotificationType::InvoiceIssued, 'invoice:old-release', 'T', 'B', [], studentIds: [$student->id]));
        $this->assertStringNotContainsString('userIds', $stored);

        unserialize($stored)->handle();

        $this->assertSame(1, UserNotification::query()->where('user_id', $user->id)->count());
    }

    public function test_a_retried_delivery_does_not_duplicate(): void
    {
        [$user, $student] = $this->studentAccount();
        $job = new DeliverNotifications(NotificationType::InvoiceIssued, 'invoice:retry-test', 'Title', 'Body', [], studentIds: [$student->id]);

        $job->handle();
        $job->handle();

        $this->assertSame(1, UserNotification::query()->where('user_id', $user->id)->count());
    }

    public function test_listing_and_marking_notifications(): void
    {
        [$user, $student] = $this->studentAccount();
        [$otherUser, $other] = $this->studentAccount();
        foreach (['one', 'two', 'three'] as $key) {
            (new DeliverNotifications(NotificationType::MaterialPublished, $key, 'T '.$key, 'B', ['material_id' => 1], studentIds: [$student->id]))->handle();
        }
        (new DeliverNotifications(NotificationType::MaterialPublished, 'other', 'T', 'B', [], studentIds: [$other->id]))->handle();
        $foreign = UserNotification::query()->where('user_id', $otherUser->id)->firstOrFail();
        $this->actingAs($user, 'web');

        $list = $this->getJson('/api/notifications')->assertOk()->assertJsonPath('meta.unread_count', 3);
        $this->assertSame(['T three', 'T two', 'T one'], array_column($list->json('data'), 'title'));
        $this->postJson('/api/notifications/'.$list->json('data.0.id').'/read')->assertOk()->assertJsonPath('data.read_at', fn ($value) => $value !== null);
        $this->getJson('/api/notifications?unread=true')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson("/api/notifications/{$foreign->id}/read")->assertNotFound();
        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 2);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.metrics.unread_notifications', 0);
    }
}
