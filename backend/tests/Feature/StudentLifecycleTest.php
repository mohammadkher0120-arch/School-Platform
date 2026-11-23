<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class StudentLifecycleTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const PATH = '/api/academic/students';

    public function test_students_can_be_searched_and_filtered(): void
    {
        $this->createStudent(null, ['student_number' => 'S-100', 'name_ar' => 'ليلى', 'name_en' => 'Layla Hassan', 'national_id' => 'N-1']);
        $this->createStudent(null, ['student_number' => 'S-200', 'name_ar' => 'عمر', 'name_en' => 'Omar 100%', 'status' => 'withdrawn', 'national_id' => 'N-2']);
        $this->createStudent(null, ['student_number' => 'S-300', 'name_ar' => 'سارة', 'name_en' => null, 'status' => 'graduated']);
        $this->actingAs($this->userWithPermissions('academic.students.view'), 'web');

        $numbers = fn (string $query): array => array_column($this->getJson(self::PATH.$query)->assertOk()->json('data'), 'student_number');

        $this->assertSame(['S-100'], $numbers('?q=layla'));
        $this->assertSame(['S-100'], $numbers('?q=HASSAN'));
        $this->assertSame(['S-200'], $numbers('?q=N-2'));
        $this->assertSame(['S-300'], $numbers('?q='.rawurlencode('سارة')));
        // Wildcard characters in the search term match literally.
        $this->assertSame(['S-200'], $numbers('?q='.rawurlencode('100%')));
        $this->assertSame([], $numbers('?q='.rawurlencode('1_0')), 'An underscore is not a single character wildcard');
        $this->assertSame(['S-200'], $numbers('?status=withdrawn'));
        $this->assertSame(['S-100', 'S-200', 'S-300'], $numbers(''));
        $this->assertSame(['S-300'], $numbers('?status=graduated&q=S-'));
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->userWithPermissions('academic.students.view'), 'web');

        foreach (['status=unknown', 'q=', 'q=%20%20', 'status=active&status=withdrawn', 'archived=maybe', 'sort=name', 'q='.str_repeat('a', 101)] as $query) {
            $this->getJson(self::PATH.'?'.$query)->assertUnprocessable();
        }
    }

    public function test_the_extended_profile_fields_are_writable_and_unique(): void
    {
        $this->actingAs($this->userWithPermissions('academic.students.manage'), 'web');
        $created = $this->postJson(self::PATH, [
            'student_number' => 'W-1', 'name_ar' => 'طالب', 'national_id' => ' 12345 ', 'birth_place' => 'Amman', 'nationality' => 'Jordanian',
        ])->assertCreated()->assertJsonPath('data.national_id', '12345')->assertJsonPath('data.nationality', 'Jordanian');
        $id = $created->json('data.id');

        $this->patchJson(self::PATH.'/'.$id, ['national_id' => null, 'birth_place' => 'Irbid'])->assertOk()
            ->assertJsonPath('data.national_id', null)->assertJsonPath('data.birth_place', 'Irbid');
        $this->postJson(self::PATH, ['student_number' => 'W-2', 'name_ar' => 'طالب', 'national_id' => '999'])->assertCreated();
        $this->postJson(self::PATH, ['student_number' => 'W-3', 'name_ar' => 'طالب', 'national_id' => '999'])
            ->assertConflict()->assertExactJson(['message' => 'A student with that identification already exists.']);
        $this->patchJson(self::PATH.'/'.$id, ['national_id' => ''])->assertUnprocessable();
    }

    public function test_status_changes_respect_open_enrollments(): void
    {
        [$year, $grade, $section] = $this->classroom();
        $student = $this->createStudent();
        $this->createEnrollment($student, $year, $grade, $section);
        $this->actingAs($this->userWithPermissions('academic.students.manage'), 'web');
        $path = self::PATH.'/'.$student;

        $this->patchJson($path, ['status' => 'withdrawn'])->assertConflict()
            ->assertExactJson(['message' => 'Withdraw or suspend the student enrollment before changing the student status.']);
        $this->patchJson($path, ['status' => 'bogus'])->assertUnprocessable();
        $this->assertSame('active', DB::table('students')->where('id', $student)->value('status'));

        DB::table('student_enrollments')->where('student_id', $student)->update(['status' => 'withdrawn', 'end_date' => '2026-10-01']);
        $this->patchJson($path, ['status' => 'withdrawn'])->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->patchJson($path, ['status' => 'active'])->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_students_are_archived_and_restored_without_losing_history(): void
    {
        [$year, $grade, $section] = $this->classroom();
        $student = $this->createStudent(null, ['student_number' => 'A-1']);
        $enrollment = $this->createEnrollment($student, $year, $grade, $section);
        $manager = $this->userWithPermissions('academic.students.manage', 'academic.students.view');
        $this->actingAs($manager, 'web');
        $path = self::PATH.'/'.$student;

        $this->deleteJson($path)->assertConflict()
            ->assertExactJson(['message' => 'The student has an open enrollment. Withdraw it before archiving the student.']);

        DB::table('student_enrollments')->where('id', $enrollment)->update(['status' => 'withdrawn', 'end_date' => '2026-10-01']);
        $this->deleteJson($path)->assertOk()->assertJsonPath('data.archived', true);
        $this->deleteJson($path)->assertConflict()->assertExactJson(['message' => 'The student is already archived.']);
        $this->getJson($path)->assertNotFound();
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::PATH.'?archived=only')->assertOk()->assertJsonPath('data.0.student_number', 'A-1');
        $this->getJson(self::PATH.'?archived=with')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('student_enrollments', ['id' => $enrollment]);

        $this->postJson($path.'/restore')->assertOk()->assertJsonPath('data.archived', false);
        $this->postJson($path.'/restore')->assertConflict()->assertExactJson(['message' => 'The student is not archived.']);
        $this->getJson($path)->assertOk();
        $this->deleteJson(self::PATH.'/9999999')->assertNotFound();
    }

    public function test_view_only_users_cannot_archive_or_restore(): void
    {
        $student = $this->createStudent();
        $this->actingAs($this->userWithPermissions('academic.students.view'), 'web');

        $this->deleteJson(self::PATH.'/'.$student)->assertForbidden();
        $this->postJson(self::PATH.'/'.$student.'/restore')->assertForbidden();
        $this->assertNull(DB::table('students')->where('id', $student)->value('deleted_at'));
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function classroom(): array
    {
        $year = $this->createAcademicYear();
        $grade = $this->createGradeLevel($this->createEducationalStage());

        return [$year, $grade, $this->createClassSection($year, $grade)];
    }
}
