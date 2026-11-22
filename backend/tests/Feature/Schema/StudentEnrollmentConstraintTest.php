<?php

namespace Tests\Feature\Schema;

use Illuminate\Support\Facades\DB;
use Tests\Support\PostgresSchemaInvariantTestCase;

class StudentEnrollmentConstraintTest extends PostgresSchemaInvariantTestCase
{
    /**
     * Confirms that the partial unique index permits only ONE active enrollment per student per academic year.
     */
    public function test_allows_only_one_active_enrollment_per_student_per_academic_year(): void
    {
        $studentId = $this->createStudent();
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId1 = $this->createClassSection($yearId, $gradeId);
        $sectionId2 = $this->createClassSection($yearId, $gradeId);

        // 1. Initial active enrollment in section 1
        $this->createEnrollment($studentId, $yearId, $gradeId, $sectionId1, [
            'status' => 'active',
        ]);

        // 2. Attempt second active enrollment in section 2 in the same year -> must violate idx_student_enrollments_single_active
        $this->assertUniqueViolation(function () use ($studentId, $yearId, $gradeId, $sectionId2) {
            $this->createEnrollment($studentId, $yearId, $gradeId, $sectionId2, [
                'status' => 'active',
            ]);
        }, 'idx_student_enrollments_single_active');
    }

    /**
     * Confirms that multiple historical or archived enrollments can coexist within the same academic year.
     */
    public function test_allows_multiple_historical_enrollments_in_same_year(): void
    {
        $studentId = $this->createStudent();
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId1 = $this->createClassSection($yearId, $gradeId);
        $sectionId2 = $this->createClassSection($yearId, $gradeId);

        // Enrollment 1: transferred out
        $enr1 = $this->createEnrollment($studentId, $yearId, $gradeId, $sectionId1, [
            'status' => 'transferred',
            'enrollment_date' => '2026-09-01',
            'end_date' => '2026-11-01',
        ]);

        // Enrollment 2: withdrawn
        $enr2 = $this->createEnrollment($studentId, $yearId, $gradeId, $sectionId2, [
            'status' => 'withdrawn',
            'enrollment_date' => '2026-11-02',
            'end_date' => '2026-12-01',
        ]);

        // Enrollment 3: currently active re-enrollment
        $enr3 = $this->createEnrollment($studentId, $yearId, $gradeId, $sectionId2, [
            'status' => 'active',
            'enrollment_date' => '2026-12-02',
            'end_date' => null,
        ]);

        $this->assertGreaterThan(0, $enr1);
        $this->assertGreaterThan(0, $enr2);
        $this->assertGreaterThan(0, $enr3);

        $totalEnrollments = DB::table('student_enrollments')
            ->where('student_id', $studentId)
            ->where('academic_year_id', $yearId)
            ->count();

        $this->assertSame(3, $totalEnrollments);
    }

    /**
     * Confirms that a student can have active enrollments across different academic years.
     */
    public function test_allows_active_enrollments_in_distinct_academic_years(): void
    {
        $studentId = $this->createStudent();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);

        $yearId1 = $this->createAcademicYear();
        $sectionId1 = $this->createClassSection($yearId1, $gradeId);

        $yearId2 = $this->createAcademicYear();
        $sectionId2 = $this->createClassSection($yearId2, $gradeId);

        $enr1 = $this->createEnrollment($studentId, $yearId1, $gradeId, $sectionId1, ['status' => 'active']);
        $enr2 = $this->createEnrollment($studentId, $yearId2, $gradeId, $sectionId2, ['status' => 'active']);

        $this->assertGreaterThan(0, $enr1);
        $this->assertGreaterThan(0, $enr2);
    }

    /**
     * Confirms that composite foreign key fk_se_section_year_grade rejects mismatched academic_year_id.
     */
    public function test_composite_foreign_key_rejects_mismatched_academic_year(): void
    {
        $studentId = $this->createStudent();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);

        $actualYearId = $this->createAcademicYear();
        $sectionId = $this->createClassSection($actualYearId, $gradeId);

        $otherYearId = $this->createAcademicYear();

        // Attempt enrollment referencing sectionId with otherYearId -> must violate fk_se_section_year_grade
        $this->assertForeignKeyViolation(function () use ($studentId, $otherYearId, $gradeId, $sectionId) {
            $this->createEnrollment($studentId, $otherYearId, $gradeId, $sectionId);
        }, 'fk_se_section_year_grade');
    }

    /**
     * Confirms that composite foreign key fk_se_section_year_grade rejects mismatched grade_level_id.
     */
    public function test_composite_foreign_key_rejects_mismatched_grade_level(): void
    {
        $studentId = $this->createStudent();
        $stageId = $this->createEducationalStage();
        $actualGradeId = $this->createGradeLevel($stageId);
        $otherGradeId = $this->createGradeLevel($stageId, ['level_order' => 2]);

        $yearId = $this->createAcademicYear();
        $sectionId = $this->createClassSection($yearId, $actualGradeId);

        // Attempt enrollment referencing sectionId with otherGradeId -> must violate fk_se_section_year_grade
        $this->assertForeignKeyViolation(function () use ($studentId, $yearId, $otherGradeId, $sectionId) {
            $this->createEnrollment($studentId, $yearId, $otherGradeId, $sectionId);
        }, 'fk_se_section_year_grade');
    }

    /**
     * Confirms that check constraint chk_se_dates rejects end_date preceding enrollment_date.
     */
    public function test_date_check_constraint_rejects_end_date_before_enrollment_date(): void
    {
        $studentId = $this->createStudent();
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);

        $this->assertCheckViolation(function () use ($studentId, $yearId, $gradeId, $sectionId) {
            $this->createEnrollment($studentId, $yearId, $gradeId, $sectionId, [
                'enrollment_date' => '2026-09-01',
                'end_date' => '2026-08-31',
            ]);
        }, 'chk_se_dates');
    }

    /**
     * Confirms that check constraint chk_se_status rejects unapproved status strings.
     */
    public function test_check_constraint_rejects_invalid_enrollment_status(): void
    {
        $studentId = $this->createStudent();
        $yearId = $this->createAcademicYear();
        $stageId = $this->createEducationalStage();
        $gradeId = $this->createGradeLevel($stageId);
        $sectionId = $this->createClassSection($yearId, $gradeId);

        $this->assertCheckViolation(function () use ($studentId, $yearId, $gradeId, $sectionId) {
            $this->createEnrollment($studentId, $yearId, $gradeId, $sectionId, [
                'status' => 'non_existent_status',
            ]);
        }, 'chk_se_status');
    }
}
