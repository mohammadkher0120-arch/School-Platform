<?php

declare(strict_types=1);

namespace Tests\Feature\People;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

final class StudentTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    public function test_the_administrator_creates_a_student_with_a_login(): void
    {
        $email = 'ahmad.'.random_int(1000, 9999).'@institute.test';

        $id = $this->actingAs($this->admin(), 'web')->postJson('/api/students', [
            'student_number' => 'ST-'.random_int(10000, 99999), 'full_name' => 'Ahmad Ali', 'guardian_name' => 'Ali',
            'guardian_phone' => '0790000000', 'account' => ['email' => $email, 'password' => 'student-password-1'],
        ])->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.email', $email)->json('data.id');

        $this->assertTrue(User::query()->where('email', $email)->firstOrFail()->hasRole('student'));
        $this->assertNotNull(Student::query()->findOrFail($id)->user_id);
    }

    public function test_a_duplicate_student_number_is_a_conflict(): void
    {
        $existing = Student::factory()->create();

        $this->actingAs($this->admin(), 'web')->postJson('/api/students', ['student_number' => $existing->student_number, 'full_name' => 'X'])
            ->assertConflict()->assertJsonPath('error_code', 'student_number_taken');
    }

    public function test_a_teacher_reads_only_the_students_of_their_own_groups(): void
    {
        [$user, $teacher] = $this->teacherAccount();
        [, $otherTeacher] = $this->teacherAccount();
        [, $mine] = $this->studentAccount();
        [, $theirs] = $this->studentAccount();
        [, $withdrawn] = $this->studentAccount();
        $group = $this->groupOf($teacher);
        $this->enroll($mine, $group);
        $this->enroll($withdrawn, $group, 'withdrawn');
        $this->enroll($theirs, $this->groupOf($otherTeacher));

        $ids = array_column($this->actingAs($user, 'web')->getJson('/api/students')->assertOk()->json('data'), 'id');
        $this->assertSame([$mine->id], $ids);

        $this->getJson("/api/students/{$mine->id}")->assertOk();
        $this->getJson("/api/students/{$theirs->id}")->assertNotFound();
        $this->getJson("/api/students/{$withdrawn->id}")->assertNotFound();
        $this->patchJson("/api/students/{$mine->id}", ['full_name' => 'X'])->assertForbidden();
    }

    public function test_a_student_reads_their_own_record_and_no_other(): void
    {
        [$user, $student] = $this->studentAccount();
        $other = Student::factory()->create();

        $this->actingAs($user, 'web')->getJson("/api/students/{$student->id}")->assertOk()->assertJsonPath('data.id', $student->id);
        $this->getJson("/api/students/{$other->id}")->assertForbidden();
        $this->getJson('/api/students')->assertForbidden();
    }

    public function test_archiving_requires_no_active_enrollment(): void
    {
        [, $teacher] = $this->teacherAccount();
        $student = Student::factory()->create();
        $enrollment = $this->enroll($student, $this->groupOf($teacher));
        $this->actingAs($this->admin(), 'web');

        $this->postJson("/api/students/{$student->id}/archive")->assertConflict()->assertJsonPath('error_code', 'student_has_active_enrollments');
        $enrollment->forceFill(['status' => 'completed'])->save();
        $this->postJson("/api/students/{$student->id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->patchJson("/api/students/{$student->id}", ['status' => 'archived'])->assertUnprocessable();
        $this->patchJson("/api/students/{$student->id}", ['status' => 'active', 'phone' => null])->assertOk()->assertJsonPath('data.phone', null);
    }
}
