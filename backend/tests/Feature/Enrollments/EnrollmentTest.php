<?php

declare(strict_types=1);

namespace Tests\Feature\Enrollments;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class EnrollmentTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_enrolling_defaults_the_price_to_the_course_price(): void
    {
        [, $teacher] = $this->teacherAccount();
        $course = Course::factory()->create(['default_price' => '210.00']);
        $group = $this->groupOf($teacher, ['course_id' => $course->id]);
        $student = Student::factory()->create();

        $this->actingAs($this->admin(), 'web')->postJson("/api/groups/{$group->id}/enrollments", ['student_id' => $student->id])
            ->assertCreated()
            ->assertJsonPath('data.agreed_price', '210.00')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.student.id', $student->id);

        $this->postJson("/api/groups/{$group->id}/enrollments", ['student_id' => Student::factory()->create()->id, 'agreed_price' => '99.50'])
            ->assertCreated()->assertJsonPath('data.agreed_price', '99.50');
    }

    public function test_the_student_hears_of_the_enrollment_and_of_completing_the_course(): void
    {
        [, $teacher] = $this->teacherAccount();
        [$studentUser, $student] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $types = fn (): array => UserNotification::query()->where('user_id', $studentUser->id)->orderBy('id')->pluck('type')->map->value->all();

        $enrollmentId = $this->actingAs($this->admin(), 'web')->postJson("/api/groups/{$group->id}/enrollments", ['student_id' => $student->id])
            ->assertCreated()->json('data.id');
        $this->assertSame(['enrollment_created'], $types());
        $this->assertSame(['group_id' => $group->id, 'enrollment_id' => $enrollmentId], UserNotification::query()->where('user_id', $studentUser->id)->value('data'));

        $this->patchJson("/api/enrollments/{$enrollmentId}", ['status' => 'completed'])->assertOk();
        $this->assertSame(['enrollment_created', 'course_completed'], $types());
    }

    public function test_a_full_group_rejects_another_student(): void
    {
        [, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher, ['capacity' => 1]);
        $this->enroll(Student::factory()->create(), $group);

        $this->actingAs($this->admin(), 'web')->postJson("/api/groups/{$group->id}/enrollments", ['student_id' => Student::factory()->create()->id])
            ->assertConflict()->assertJsonPath('error_code', 'group_full');
    }

    public function test_closed_groups_inactive_students_and_duplicates_are_rejected(): void
    {
        [, $teacher] = $this->teacherAccount();
        $open = $this->groupOf($teacher);
        $cancelled = $this->groupOf($teacher, ['status' => 'cancelled']);
        $student = Student::factory()->create();
        $this->enroll($student, $open);
        $this->actingAs($this->admin(), 'web');

        $this->postJson("/api/groups/{$cancelled->id}/enrollments", ['student_id' => $student->id])
            ->assertConflict()->assertJsonPath('error_code', 'group_not_open');
        $this->postJson("/api/groups/{$open->id}/enrollments", ['student_id' => Student::factory()->withStatus('inactive')->create()->id])
            ->assertConflict()->assertJsonPath('error_code', 'student_not_active');
        $this->postJson("/api/groups/{$open->id}/enrollments", ['student_id' => $student->id])
            ->assertConflict()->assertJsonPath('error_code', 'already_enrolled');
    }

    public function test_withdrawing_then_reenrolling_and_invalid_transitions(): void
    {
        [, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher);
        $student = Student::factory()->create();
        $enrollment = $this->enroll($student, $group);
        $this->actingAs($this->admin(), 'web');

        $this->patchJson("/api/enrollments/{$enrollment->id}", ['status' => 'withdrawn', 'withdrawn_at' => now()->toDateString()])
            ->assertOk()->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.withdrawn_at', now()->toDateString());
        $this->patchJson("/api/enrollments/{$enrollment->id}", ['status' => 'completed'])
            ->assertConflict()->assertJsonPath('error_code', 'enrollment_transition_invalid');
        $this->patchJson("/api/enrollments/{$enrollment->id}", ['notes' => 'Moved to the morning group'])
            ->assertOk()->assertJsonPath('data.notes', 'Moved to the morning group');
        $this->patchJson("/api/enrollments/{$enrollment->id}", ['withdrawn_at' => '2026-01-01'])->assertUnprocessable();

        $this->postJson("/api/groups/{$group->id}/enrollments", ['student_id' => $student->id])->assertCreated();
        $this->assertSame(2, Enrollment::query()->where('student_id', $student->id)->count());
    }

    public function test_teachers_read_their_own_roster_but_cannot_enroll(): void
    {
        [$user, $teacher] = $this->teacherAccount();
        [, $other] = $this->teacherAccount();
        $own = $this->groupOf($teacher);
        $foreign = $this->groupOf($other);
        $enrollment = $this->enroll(Student::factory()->create(), $own);

        $this->actingAs($user, 'web')->getJson("/api/groups/{$own->id}/enrollments")->assertOk()->assertJsonPath('data.0.id', $enrollment->id);
        $this->getJson("/api/groups/{$foreign->id}/enrollments")->assertNotFound();
        $this->postJson("/api/groups/{$own->id}/enrollments", ['student_id' => Student::factory()->create()->id])->assertForbidden();
        $this->patchJson("/api/enrollments/{$enrollment->id}", ['status' => 'withdrawn'])->assertForbidden();
    }

    public function test_students_cannot_read_rosters(): void
    {
        [$user, $student] = $this->studentAccount();
        [, $teacher] = $this->teacherAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($student, $group);

        $this->actingAs($user, 'web')->getJson("/api/groups/{$group->id}/enrollments")->assertForbidden();
    }
}
