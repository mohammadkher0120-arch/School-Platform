<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class YearEndPromotionTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_a_batch_promotes_retains_and_graduates_in_one_transaction(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.promote'), 'web');

        $response = $this->postJson($this->path($w), [
            'target_year_id' => (string) $w['targetYear'],
            'decisions' => [
                ['enrollment_id' => (string) $w['enrollments'][0], 'outcome' => 'promoted', 'class_section_id' => (string) $w['nextSection']],
                ['enrollment_id' => (string) $w['enrollments'][1], 'outcome' => 'retained', 'class_section_id' => (string) $w['sameGradeSection']],
                ['enrollment_id' => (string) $w['enrollments'][2], 'outcome' => 'graduated'],
            ],
        ])->assertCreated()->assertJsonPath('data.promoted', 1)->assertJsonPath('data.retained', 1)->assertJsonPath('data.graduated', 1);
        $this->assertCount(2, $response->json('data.created_enrollment_ids'));

        $yearEnd = (string) DB::table('academic_years')->where('id', $w['year'])->value('end_date');
        $this->assertDatabaseHas('student_enrollments', ['id' => $w['enrollments'][0], 'status' => 'promoted', 'end_date' => $yearEnd]);
        $this->assertDatabaseHas('student_enrollments', ['id' => $w['enrollments'][1], 'status' => 'retained']);
        $this->assertDatabaseHas('student_enrollments', ['id' => $w['enrollments'][2], 'status' => 'graduated']);
        $this->assertSame('graduated', DB::table('students')->where('id', $w['students'][2])->value('status'));
        $this->assertSame('active', DB::table('students')->where('id', $w['students'][0])->value('status'));

        $targetStart = (string) DB::table('academic_years')->where('id', $w['targetYear'])->value('start_date');
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $w['students'][0], 'academic_year_id' => $w['targetYear'], 'class_section_id' => $w['nextSection'],
            'grade_level_id' => $w['nextGrade'], 'enrollment_type' => 'regular', 'status' => 'active', 'enrollment_date' => $targetStart, 'end_date' => null,
        ]);
        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $w['students'][1], 'academic_year_id' => $w['targetYear'], 'class_section_id' => $w['sameGradeSection'],
            'enrollment_type' => 'repeater', 'status' => 'active',
        ]);
        $this->assertDatabaseMissing('student_enrollments', ['student_id' => $w['students'][2], 'academic_year_id' => $w['targetYear']]);
    }

    public function test_one_invalid_decision_changes_nothing(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.promote'), 'web');
        $before = [DB::table('student_enrollments')->count(), DB::table('students')->where('status', 'active')->count()];

        // The second decision keeps a retained student in a different grade, so the whole batch is refused.
        $this->postJson($this->path($w), [
            'target_year_id' => (string) $w['targetYear'],
            'decisions' => [
                ['enrollment_id' => (string) $w['enrollments'][0], 'outcome' => 'promoted', 'class_section_id' => (string) $w['nextSection']],
                ['enrollment_id' => (string) $w['enrollments'][1], 'outcome' => 'retained', 'class_section_id' => (string) $w['nextSection']],
            ],
        ])->assertConflict()->assertExactJson(['message' => "Enrollment {$w['enrollments'][1]}: a retained student must stay in the same grade."]);

        $this->assertSame($before, [DB::table('student_enrollments')->count(), DB::table('students')->where('status', 'active')->count()]);
        $this->assertSame(3, DB::table('student_enrollments')->where('status', 'active')->count());
    }

    public function test_year_and_enrollment_safeguards(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.promote'), 'web');
        $promote = fn (array $overrides = [], ?array $body = null) => $this->postJson($overrides['path'] ?? $this->path($w), $body ?? [
            'target_year_id' => (string) ($overrides['target'] ?? $w['targetYear']),
            'decisions' => [['enrollment_id' => (string) $w['enrollments'][0], 'outcome' => 'promoted', 'class_section_id' => (string) $w['nextSection']]],
        ]);

        $promote(['target' => $w['year']])->assertUnprocessable()->assertJsonValidationErrors('target_year_id');
        $promote(['target' => 9999999])->assertNotFound();
        $promote(['path' => '/api/academic/years/9999999/enrollments/promotions'])->assertNotFound();

        // The target year must come after the source year.
        $earlier = DB::table('academic_years')->insertGetId(['name' => 'earlier', 'start_date' => '2020-09-01', 'end_date' => '2021-06-30']);
        $promote(['target' => $earlier])->assertConflict()->assertExactJson(['message' => 'The target academic year must start after the source academic year.']);

        DB::table('academic_years')->where('id', $w['targetYear'])->update(['is_locked' => true]);
        $promote()->assertConflict()->assertExactJson(['message' => 'The target academic year is locked.']);
        DB::table('academic_years')->where('id', $w['targetYear'])->update(['is_locked' => false]);

        DB::table('student_enrollments')->where('id', $w['enrollments'][0])->update(['status' => 'suspended']);
        $promote()->assertConflict()->assertExactJson(['message' => "Enrollment {$w['enrollments'][0]} is not active and cannot be promoted."]);
        DB::table('student_enrollments')->where('id', $w['enrollments'][0])->update(['status' => 'active']);

        DB::table('students')->where('id', $w['students'][0])->update(['status' => 'suspended']);
        $promote()->assertConflict()->assertExactJson(['message' => "Enrollment {$w['enrollments'][0]} belongs to a student who is not active."]);
        DB::table('students')->where('id', $w['students'][0])->update(['status' => 'active']);

        $this->createEnrollment($w['students'][0], $w['targetYear'], $w['nextGrade'], $w['nextSection']);
        $promote()->assertConflict()->assertExactJson(['message' => "Enrollment {$w['enrollments'][0]}: the student already has an enrollment in the target academic year."]);
        $this->assertSame('active', DB::table('student_enrollments')->where('id', $w['enrollments'][0])->value('status'));
    }

    public function test_target_section_rules(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.promote'), 'web');
        $one = fn (string $section, string $outcome = 'promoted') => $this->postJson($this->path($w), [
            'target_year_id' => (string) $w['targetYear'],
            'decisions' => [['enrollment_id' => (string) $w['enrollments'][0], 'outcome' => $outcome, 'class_section_id' => $section]],
        ]);
        $label = "Enrollment {$w['enrollments'][0]}";

        $one((string) $w['sameGradeSection'])->assertConflict()->assertExactJson(['message' => "$label: a promoted student must move to a different grade."]);
        // A section of the source year is not a valid target.
        $one((string) $w['sourceSection'])->assertUnprocessable()->assertJsonValidationErrors('decisions.0.class_section_id');

        DB::table('class_sections')->where('id', $w['nextSection'])->update(['capacity' => 1]);
        $this->createEnrollment($this->createStudent(), $w['targetYear'], $w['nextGrade'], $w['nextSection']);
        $one((string) $w['nextSection'])->assertConflict()->assertExactJson(['message' => "$label: the target class section has reached capacity."]);
        DB::table('class_sections')->where('id', $w['nextSection'])->update(['capacity' => 30, 'gender' => 'girls']);
        $one((string) $w['nextSection'])->assertConflict()->assertExactJson(['message' => "$label: the student is not eligible for the target class section."]);
        DB::table('class_sections')->where('id', $w['nextSection'])->update(['gender' => 'mixed', 'is_active' => false]);
        $one((string) $w['nextSection'])->assertConflict()->assertExactJson(['message' => "$label: the target class section or grade is inactive."]);
    }

    public function test_capacity_counts_the_decisions_of_the_same_batch(): void
    {
        $w = $this->world();
        DB::table('class_sections')->where('id', $w['nextSection'])->update(['capacity' => 1]);
        $this->actingAs($this->userWithPermissions('academic.enrollments.promote'), 'web');

        $this->postJson($this->path($w), [
            'target_year_id' => (string) $w['targetYear'],
            'decisions' => [
                ['enrollment_id' => (string) $w['enrollments'][0], 'outcome' => 'promoted', 'class_section_id' => (string) $w['nextSection']],
                ['enrollment_id' => (string) $w['enrollments'][1], 'outcome' => 'promoted', 'class_section_id' => (string) $w['nextSection']],
            ],
        ])->assertConflict();
        $this->assertSame(0, DB::table('student_enrollments')->where('academic_year_id', $w['targetYear'])->count());
    }

    public function test_payloads_are_validated_strictly(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.enrollments.promote'), 'web');
        $target = (string) $w['targetYear'];
        $first = (string) $w['enrollments'][0];
        $section = (string) $w['nextSection'];

        foreach ([
            ['target_year_id' => $target, 'decisions' => []],
            ['target_year_id' => $target],
            ['decisions' => [['enrollment_id' => $first, 'outcome' => 'graduated']]],
            ['target_year_id' => $target, 'decisions' => [['enrollment_id' => $first, 'outcome' => 'graduated', 'class_section_id' => $section]]],
            ['target_year_id' => $target, 'decisions' => [['enrollment_id' => $first, 'outcome' => 'promoted']]],
            ['target_year_id' => $target, 'decisions' => [['enrollment_id' => $first, 'outcome' => 'expelled']]],
            ['target_year_id' => $target, 'decisions' => [['enrollment_id' => $first, 'outcome' => 'graduated'], ['enrollment_id' => $first, 'outcome' => 'graduated']]],
            ['target_year_id' => $target, 'decisions' => [['enrollment_id' => $first, 'outcome' => 'graduated', 'extra' => 1]]],
            ['target_year_id' => 5, 'decisions' => [['enrollment_id' => $first, 'outcome' => 'graduated']]],
            ['target_year_id' => $target, 'decisions' => [['enrollment_id' => $first, 'outcome' => 'graduated']], 'force' => true],
        ] as $body) {
            $this->postJson($this->path($w), $body)->assertUnprocessable();
        }
        // An enrollment that is not part of the source year cannot be promoted from it.
        $foreign = $this->createEnrollment($this->createStudent(), $w['targetYear'], $w['nextGrade'], $w['nextSection']);
        $this->postJson($this->path($w), ['target_year_id' => $target, 'decisions' => [['enrollment_id' => (string) $foreign, 'outcome' => 'graduated']]])
            ->assertUnprocessable()->assertJsonValidationErrors('decisions.0.enrollment_id');
        $this->assertSame(0, DB::table('student_enrollments')->whereIn('status', ['promoted', 'retained', 'graduated'])->count());
    }

    public function test_promotion_requires_its_own_permission(): void
    {
        $w = $this->world();
        $body = ['target_year_id' => (string) $w['targetYear'], 'decisions' => [['enrollment_id' => (string) $w['enrollments'][0], 'outcome' => 'graduated']]];

        $this->actingAs($this->userWithPermissions('academic.enrollments.manage', 'academic.enrollments.view'), 'web');
        $this->postJson($this->path($w), $body)->assertForbidden();
        $this->assertSame('active', DB::table('student_enrollments')->where('id', $w['enrollments'][0])->value('status'));
    }

    /** @return array<string, mixed> */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $targetYear = $this->createAcademicYear();
        $stage = $this->createEducationalStage(['code' => 'primary']);
        $grade = $this->createGradeLevel($stage, ['level_order' => 1]);
        $nextGrade = $this->createGradeLevel($stage, ['level_order' => 2]);
        $sourceSection = $this->createClassSection($year, $grade);
        $students = [];
        $enrollments = [];
        foreach (range(1, 3) as $ignored) {
            $students[] = $student = $this->createStudent();
            $enrollments[] = $this->createEnrollment($student, $year, $grade, $sourceSection);
        }

        return [
            'year' => $year, 'targetYear' => $targetYear, 'grade' => $grade, 'nextGrade' => $nextGrade, 'sourceSection' => $sourceSection,
            'nextSection' => $this->createClassSection($targetYear, $nextGrade),
            'sameGradeSection' => $this->createClassSection($targetYear, $grade),
            'students' => $students, 'enrollments' => $enrollments,
        ];
    }

    private function path(array $world): string
    {
        return "/api/academic/years/{$world['year']}/enrollments/promotions";
    }
}
