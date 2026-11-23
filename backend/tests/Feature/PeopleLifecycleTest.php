<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class PeopleLifecycleTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const TEACHERS = '/api/academic/teachers';

    private const GUARDIANS = '/api/academic/guardians';

    public function test_teachers_are_searched_and_filtered(): void
    {
        $this->createTeacher(null, ['employee_number' => 'T-1', 'name_ar' => 'خالد', 'name_en' => 'Khaled', 'is_active' => true]);
        $this->createTeacher(null, ['employee_number' => 'T-2', 'name_ar' => 'منى', 'name_en' => 'Mona', 'is_active' => false]);
        $this->actingAs($this->userWithPermissions('academic.teachers.view'), 'web');
        $numbers = fn (string $query): array => array_column($this->getJson(self::TEACHERS.$query)->assertOk()->json('data'), 'employee_number');

        $this->assertSame(['T-1', 'T-2'], $numbers(''));
        $this->assertSame(['T-2'], $numbers('?is_active=false'));
        $this->assertSame(['T-1'], $numbers('?q=khal'));
        $this->assertSame([], $numbers('?q=khal&is_active=false'));
        $this->getJson(self::TEACHERS.'?is_active=maybe')->assertUnprocessable();
    }

    public function test_a_teacher_with_current_assignments_cannot_be_deactivated(): void
    {
        $teacher = $this->createTeacher();
        [$year, $grade, $section, $subject] = $this->curriculum();
        $assignment = $this->createTeacherAssignment($year, $grade, $section, $subject, $teacher);
        $this->actingAs($this->userWithPermissions('academic.teachers.manage'), 'web');
        $path = self::TEACHERS.'/'.$teacher;

        $this->patchJson($path, ['is_active' => false])->assertConflict()
            ->assertExactJson(['message' => 'The teacher has active class assignments. End them before deactivating the teacher.']);
        $this->assertTrue((bool) DB::table('teachers')->where('id', $teacher)->value('is_active'));

        DB::table('teacher_class_assignments')->where('id', $assignment)->update(['is_active' => false]);
        $this->patchJson($path, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->patchJson($path, ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
        $this->patchJson($path, ['is_active' => 'no'])->assertUnprocessable();
    }

    public function test_an_ended_assignment_does_not_block_deactivation(): void
    {
        $teacher = $this->createTeacher();
        [$year, $grade, $section, $subject] = $this->curriculum();
        $start = (string) DB::table('academic_years')->where('id', $year)->value('start_date');
        $this->createTeacherAssignment($year, $grade, $section, $subject, $teacher, ['end_date' => $start]);
        $this->actingAs($this->userWithPermissions('academic.teachers.manage'), 'web');

        $this->patchJson(self::TEACHERS.'/'.$teacher, ['is_active' => false])->assertOk();
    }

    public function test_the_national_identity_can_be_corrected_but_stays_unique(): void
    {
        $first = $this->createTeacher(null, ['national_id' => 'ID-1']);
        $this->createTeacher(null, ['national_id' => 'ID-2']);
        $this->actingAs($this->userWithPermissions('academic.teachers.manage'), 'web');

        $this->patchJson(self::TEACHERS.'/'.$first, ['national_id' => 'ID-9'])->assertOk();
        $this->assertSame('ID-9', DB::table('teachers')->where('id', $first)->value('national_id'));
        $this->patchJson(self::TEACHERS.'/'.$first, ['national_id' => 'ID-2'])->assertConflict()
            ->assertExactJson(['message' => 'A teacher with one of those identifiers already exists.']);
    }

    public function test_teachers_and_guardians_link_to_portal_accounts(): void
    {
        $teacher = $this->createTeacher();
        $guardian = $this->createGuardian();
        $account = $this->createUser();
        $this->actingAs($this->userWithPermissions('academic.teachers.manage', 'academic.guardians.manage'), 'web');

        $this->putJson(self::TEACHERS.'/'.$teacher.'/user', ['user_id' => (string) $account])->assertOk()
            ->assertJsonPath('data.user_id', (string) $account);
        $this->assertSame($account, (int) DB::table('teachers')->where('id', $teacher)->value('user_id'));

        // One account belongs to at most one teacher and one guardian.
        $other = $this->createTeacher();
        $this->putJson(self::TEACHERS.'/'.$other.'/user', ['user_id' => (string) $account])->assertConflict()
            ->assertExactJson(['message' => 'That user account is already linked to a teacher.']);

        $this->putJson(self::GUARDIANS.'/'.$guardian.'/user', ['user_id' => (string) $account])->assertOk()
            ->assertJsonPath('data.user_id', (string) $account);
        $otherGuardian = $this->createGuardian();
        $this->putJson(self::GUARDIANS.'/'.$otherGuardian.'/user', ['user_id' => (string) $account])->assertConflict()
            ->assertExactJson(['message' => 'That user account is already linked to a guardian.']);

        $this->deleteJson(self::TEACHERS.'/'.$teacher.'/user')->assertOk()->assertJsonPath('data.user_id', null);
        $this->deleteJson(self::GUARDIANS.'/'.$guardian.'/user')->assertOk()->assertJsonPath('data.user_id', null);
        $this->assertNull(DB::table('teachers')->where('id', $teacher)->value('user_id'));
    }

    public function test_account_links_reject_unknown_disabled_and_malformed_users(): void
    {
        $teacher = $this->createTeacher();
        $disabled = $this->createUser(['is_active' => false]);
        $this->actingAs($this->userWithPermissions('academic.teachers.manage'), 'web');
        $path = self::TEACHERS.'/'.$teacher.'/user';

        $this->putJson($path, ['user_id' => (string) $disabled])->assertConflict()->assertExactJson(['message' => 'The user account is disabled.']);
        $this->putJson($path, ['user_id' => '99999999'])->assertNotFound();
        foreach ([['user_id' => 5], ['user_id' => 'abc'], ['user_id' => '0'], ['user_id' => '1', 'extra' => 1], []] as $body) {
            $this->putJson($path, $body)->assertUnprocessable();
        }
        $this->assertNull(DB::table('teachers')->where('id', $teacher)->value('user_id'));
    }

    public function test_account_links_require_the_manage_permission(): void
    {
        $teacher = $this->createTeacher();
        $guardian = $this->createGuardian();
        $account = $this->createUser();
        $this->actingAs($this->userWithPermissions('academic.teachers.view', 'academic.guardians.view'), 'web');

        $this->putJson(self::TEACHERS.'/'.$teacher.'/user', ['user_id' => (string) $account])->assertForbidden();
        $this->deleteJson(self::GUARDIANS.'/'.$guardian.'/user')->assertForbidden();
    }

    public function test_guardians_can_be_deactivated_searched_and_filtered(): void
    {
        $active = $this->createGuardian(null, ['name_ar' => 'سامر', 'primary_phone' => '0791111111']);
        $inactive = $this->createGuardian(null, ['name_ar' => 'هدى', 'email' => 'huda@example.test']);
        $this->actingAs($this->userWithPermissions('academic.guardians.view', 'academic.guardians.manage'), 'web');

        $this->patchJson(self::GUARDIANS.'/'.$inactive, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $ids = fn (string $query): array => array_column($this->getJson(self::GUARDIANS.$query)->assertOk()->json('data'), 'id');
        $this->assertSame([(string) $inactive], $ids('?is_active=false'));
        $this->assertSame([(string) $active], $ids('?q=0791111'));
        $this->assertSame([(string) $inactive], $ids('?q=HUDA@'));
        $this->patchJson(self::GUARDIANS.'/'.$inactive, ['is_active' => 'false'])->assertUnprocessable();
    }

    public function test_links_carry_custody_and_pickup_flags_and_a_constrained_relationship(): void
    {
        $guardian = $this->createGuardian();
        $student = $this->createStudent();
        $this->actingAs($this->userWithPermissions('academic.guardians.manage'), 'web');
        $path = self::GUARDIANS.'/'.$guardian.'/students';

        $this->postJson($path, ['student_id' => (string) $student, 'relationship_type' => 'cousin'])->assertUnprocessable()
            ->assertJsonValidationErrors('relationship_type');
        $this->postJson($path, ['student_id' => (string) $student, 'relationship_type' => 'uncle', 'has_custody' => 'yes'])->assertUnprocessable();
        $this->postJson($path, ['student_id' => (string) $student, 'relationship_type' => 'uncle', 'has_custody' => true, 'can_pickup' => true])
            ->assertCreated()->assertJsonPath('data.has_custody', true)->assertJsonPath('data.can_pickup', true);

        $this->assertCheckViolation(fn () => DB::table('guardian_student')->where('guardian_id', $guardian)->update(['relationship_type' => 'cousin']), 'chk_guardian_student_relationship');
    }

    public function test_a_link_can_be_updated_and_deactivated(): void
    {
        $guardian = $this->createGuardian();
        $other = $this->createGuardian();
        $student = $this->createStudent();
        DB::table('guardian_student')->insert(['guardian_id' => $guardian, 'student_id' => $student, 'relationship_type' => 'father', 'is_primary_contact' => true]);
        DB::table('guardian_student')->insert(['guardian_id' => $other, 'student_id' => $student, 'relationship_type' => 'mother']);
        $this->actingAs($this->userWithPermissions('academic.guardians.manage'), 'web');
        $first = self::GUARDIANS.'/'.$guardian.'/students/'.$student;
        $second = self::GUARDIANS.'/'.$other.'/students/'.$student;

        $this->patchJson($first, ['has_custody' => true, 'can_pickup' => true, 'relationship_type' => 'legal_guardian'])->assertOk()
            ->assertJsonPath('data.has_custody', true)->assertJsonPath('data.relationship_type', 'legal_guardian')
            ->assertJsonPath('data.is_primary_contact', true);

        // A second active primary contact is rejected until the first link is demoted or deactivated.
        $this->patchJson($second, ['is_primary_contact' => true])->assertConflict()
            ->assertExactJson(['message' => 'The student already has an active primary contact.']);
        $this->patchJson($first, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->patchJson($second, ['is_primary_contact' => true])->assertOk()->assertJsonPath('data.is_primary_contact', true);
        // Reactivating the first primary link now collides with the second.
        $this->patchJson($first, ['is_active' => true])->assertConflict();

        $this->patchJson($first, [])->assertUnprocessable();
        $this->patchJson($first, ['guardian_id' => '1'])->assertUnprocessable();
        $this->patchJson($first, ['relationship_type' => 'cousin'])->assertUnprocessable();
        $this->patchJson(self::GUARDIANS.'/'.$guardian.'/students/9999999', ['can_pickup' => true])->assertNotFound();
    }

    public function test_a_student_lists_the_guardians_linked_to_them(): void
    {
        $student = $this->createStudent();
        $one = $this->createGuardian(null, ['name_ar' => 'ولي أول', 'primary_phone' => '0790000001']);
        $deleted = $this->createGuardian(null, ['deleted_at' => now()]);
        DB::table('guardian_student')->insert(['guardian_id' => $one, 'student_id' => $student, 'relationship_type' => 'mother', 'can_pickup' => true]);
        DB::table('guardian_student')->insert(['guardian_id' => $deleted, 'student_id' => $student, 'relationship_type' => 'father']);
        $this->actingAs($this->userWithPermissions('academic.guardians.view'), 'web');

        $response = $this->getJson('/api/academic/students/'.$student.'/guardians')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.guardian_id', (string) $one)
            ->assertJsonPath('data.0.guardian.name_ar', 'ولي أول')->assertJsonPath('data.0.can_pickup', true)
            ->assertJsonPath('meta.next_after_id', null);
        $this->getJson('/api/academic/students/9999999/guardians')->assertNotFound();
        $this->getJson('/api/academic/students/'.$student.'/guardians?limit=5')->assertUnprocessable();

        $this->actingAs($this->userWithPermissions('academic.students.view'), 'web');
        $this->getJson('/api/academic/students/'.$student.'/guardians')->assertForbidden();
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} */
    private function curriculum(): array
    {
        $year = $this->createAcademicYear();
        $grade = $this->createGradeLevel($this->createEducationalStage());
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);

        return [$year, $grade, $section, $subject];
    }
}
