<?php

namespace Tests\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;
use Throwable;

abstract class PostgresSchemaInvariantTestCase extends TestCase
{
    private int $createdAcademicYears = 0;

    /**
     * Set up each test within an isolated transaction.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Enforce fail-closed testing database safety guard
        DatabaseSafetyGuard::check($this->app);

        // Begin transaction to ensure total test isolation
        DB::beginTransaction();
    }

    /**
     * Roll back the transaction after each test, guaranteeing zero committed state.
     */
    protected function tearDown(): void
    {
        try {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        } catch (Throwable $e) {
            // Silently swallow rollback errors if connection already closed or reset
        }

        parent::tearDown();
    }

    /**
     * Executes the given callback within an isolated PostgreSQL SAVEPOINT,
     * asserting that it fails with the expected PostgreSQL SQLSTATE.
     *
     * In PostgreSQL, when an error occurs inside a transaction block, the transaction
     * enters an aborted state. Executing ROLLBACK TO SAVEPOINT recovers from the error
     * and restores the transaction to a healthy state for any subsequent operations.
     */
    protected function assertThrowsSqlState(
        callable $callback,
        string $expectedSqlState,
        ?string $expectedMessageSubstring = null,
        ?string $constraintName = null
    ): void {
        $savepointName = 'sp_'.bin2hex(random_bytes(8));
        DB::statement("SAVEPOINT {$savepointName}");

        try {
            $callback();
            DB::statement("RELEASE SAVEPOINT {$savepointName}");
            $this->fail("Expected database exception with SQLSTATE [{$expectedSqlState}], but no exception was thrown.");
        } catch (AssertionFailedError $e) {
            // Re-throw PHPUnit assertion failures directly
            throw $e;
        } catch (Throwable $e) {
            // Roll back to savepoint to clear the PostgreSQL aborted transaction state
            try {
                DB::statement("ROLLBACK TO SAVEPOINT {$savepointName}");
                DB::statement("RELEASE SAVEPOINT {$savepointName}");
            } catch (Throwable $rollbackError) {
                $this->fail("Failed to rollback/release savepoint [{$savepointName}]: ".$rollbackError->getMessage());
            }

            // Extract SQLSTATE code
            $actualSqlState = null;
            if ($e instanceof QueryException && isset($e->errorInfo[0])) {
                $actualSqlState = (string) $e->errorInfo[0];
            } elseif ($e instanceof \PDOException && isset($e->errorInfo[0])) {
                $actualSqlState = (string) $e->errorInfo[0];
            } else {
                $actualSqlState = (string) $e->getCode();
            }

            $this->assertSame(
                $expectedSqlState,
                $actualSqlState,
                sprintf(
                    'Expected SQLSTATE [%s] but received [%s]. Full exception message: %s',
                    $expectedSqlState,
                    $actualSqlState,
                    $e->getMessage()
                )
            );

            if ($expectedMessageSubstring !== null) {
                $this->assertStringContainsString(
                    $expectedMessageSubstring,
                    $e->getMessage(),
                    sprintf('Exception message does not contain expected substring [%s].', $expectedMessageSubstring)
                );
            }

            if ($constraintName !== null) {
                $this->assertStringContainsString(
                    $constraintName,
                    $e->getMessage(),
                    sprintf('Exception message does not contain expected constraint name [%s].', $constraintName)
                );
            }
        }
    }

    /**
     * Assert unique constraint or unique index violation (SQLSTATE 23505).
     */
    protected function assertUniqueViolation(callable $callback, ?string $constraintOrIndexName = null): void
    {
        $this->assertThrowsSqlState($callback, '23505', null, $constraintOrIndexName);
    }

    /**
     * Assert check constraint violation (SQLSTATE 23514).
     */
    protected function assertCheckViolation(callable $callback, ?string $constraintName = null): void
    {
        $this->assertThrowsSqlState($callback, '23514', null, $constraintName);
    }

    /**
     * Assert foreign key constraint violation (SQLSTATE 23503).
     */
    protected function assertForeignKeyViolation(callable $callback, ?string $constraintName = null): void
    {
        $this->assertThrowsSqlState($callback, '23503', null, $constraintName);
    }

    /**
     * Assert trigger-enforced violation (SQLSTATE 23000 by default).
     */
    protected function assertTriggerViolation(
        callable $callback,
        string $expectedSqlState = '23000',
        ?string $expectedMessageSubstring = null
    ): void {
        $this->assertThrowsSqlState($callback, $expectedSqlState, $expectedMessageSubstring, null);
    }

    // --------------------------------------------------------------------------
    // Fixture Helpers: Derived strictly from actual migration columns & constraints
    // --------------------------------------------------------------------------

    protected function createAcademicYear(array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        // The first year of a test keeps the base dates. Later years shift by whole years so calendars never overlap.
        $shift = $this->createdAcademicYears++;

        return (int) DB::table('academic_years')->insertGetId(array_merge([
            'name' => 'AY-'.$uniqueSuffix,
            'start_date' => (2026 + $shift).'-09-01',
            'end_date' => (2027 + $shift).'-06-30',
            'is_current' => false,
            'is_locked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createAcademicTerm(int $academicYearId, array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        // Default terms are laid out by order inside the year so that terms of one year never overlap.
        $order = (int) ($overrides['term_order'] ?? 1);
        $yearStart = CarbonImmutable::parse((string) DB::table('academic_years')->where('id', $academicYearId)->value('start_date'));
        $start = $order === 1 ? $yearStart : $yearStart->addDays(137 + ($order - 2) * 30);
        $end = $order === 1 ? $yearStart->addDays(136) : $start->addDays(29);

        return (int) DB::table('academic_terms')->insertGetId(array_merge([
            'academic_year_id' => $academicYearId,
            'name_ar' => 'الفصل '.$uniqueSuffix,
            'name_en' => 'Term '.$uniqueSuffix,
            'term_order' => 1,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'is_current' => false,
            'is_locked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createEducationalStage(array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        return (int) DB::table('educational_stages')->insertGetId(array_merge([
            'code' => 'STAGE_'.$uniqueSuffix,
            'name_ar' => 'المرحلة '.$uniqueSuffix,
            'display_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createGradeLevel(int $stageId, array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        return (int) DB::table('grade_levels')->insertGetId(array_merge([
            'educational_stage_id' => $stageId,
            'code' => 'GRADE_'.$uniqueSuffix,
            'name_ar' => 'الصف '.$uniqueSuffix,
            'level_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createClassSection(int $academicYearId, int $gradeLevelId, array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        return (int) DB::table('class_sections')->insertGetId(array_merge([
            'academic_year_id' => $academicYearId,
            'grade_level_id' => $gradeLevelId,
            'section_code' => 'SEC_'.$uniqueSuffix,
            'name_ar' => 'الشعبة '.$uniqueSuffix,
            'capacity' => 30,
            'gender' => 'mixed',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createSubject(array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        return (int) DB::table('subjects')->insertGetId(array_merge([
            'code' => 'SUB_'.$uniqueSuffix,
            'name_ar' => 'مادة '.$uniqueSuffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createCurriculumSubject(int $academicYearId, int $gradeLevelId, int $subjectId, array $overrides = []): int
    {
        return (int) DB::table('curriculum_subjects')->insertGetId(array_merge([
            'academic_year_id' => $academicYearId,
            'grade_level_id' => $gradeLevelId,
            'subject_id' => $subjectId,
            'weekly_periods' => 5,
            'is_elective' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createUser(array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        return (int) DB::table('users')->insertGetId(array_merge([
            'name' => 'User '.$uniqueSuffix,
            'email' => 'user_'.$uniqueSuffix.'@school.test',
            'password' => bcrypt('password123'),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createTeacher(?int $userId = null, array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        return (int) DB::table('teachers')->insertGetId(array_merge([
            'user_id' => $userId,
            'employee_number' => 'EMP_'.$uniqueSuffix,
            'name_ar' => 'معلم '.$uniqueSuffix,
            'national_id' => 'NAT_'.$uniqueSuffix,
            'gender' => 'male',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createStudent(?int $userId = null, array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        return (int) DB::table('students')->insertGetId(array_merge([
            'user_id' => $userId,
            'student_number' => 'STU_'.$uniqueSuffix,
            'name_ar' => 'طالب '.$uniqueSuffix,
            'national_id' => 'NAT_'.$uniqueSuffix,
            'gender' => 'male',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createGuardian(?int $userId = null, array $overrides = []): int
    {
        $uniqueSuffix = bin2hex(random_bytes(4));

        return (int) DB::table('guardians')->insertGetId(array_merge([
            'user_id' => $userId,
            'name_ar' => 'ولي أمر '.$uniqueSuffix,
            'national_id' => 'NAT_'.$uniqueSuffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createEnrollment(int $studentId, int $academicYearId, int $gradeLevelId, int $classSectionId, array $overrides = []): int
    {
        return (int) DB::table('student_enrollments')->insertGetId(array_merge([
            'student_id' => $studentId,
            'academic_year_id' => $academicYearId,
            'grade_level_id' => $gradeLevelId,
            'class_section_id' => $classSectionId,
            'enrollment_date' => '2026-09-01',
            'end_date' => null,
            'enrollment_type' => 'regular',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function createTeacherAssignment(int $yearId, int $gradeId, int $sectionId, int $subjectId, int $teacherId, array $overrides = []): int
    {
        $start = (string) DB::table('academic_years')->where('id', $yearId)->value('start_date');

        return (int) DB::table('teacher_class_assignments')->insertGetId(array_merge([
            'academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'class_section_id' => $sectionId,
            'subject_id' => $subjectId, 'teacher_id' => $teacherId, 'start_date' => $start,
        ], $overrides));
    }

    protected function createSchoolPeriod(int $yearId, int $termId, int $number = 1, string $start = '08:00', string $end = '09:00'): int
    {
        return (int) DB::table('school_periods')->insertGetId([
            'academic_year_id' => $yearId, 'academic_term_id' => $termId, 'period_number' => $number,
            'start_time' => $start, 'end_time' => $end,
        ]);
    }

    protected function createTimetableLesson(int $termId, int $assignmentId, int $periodId, int $weekday = 2, array $overrides = []): int
    {
        $term = DB::table('academic_terms')->find($termId);
        $assignment = DB::table('teacher_class_assignments')->find($assignmentId);
        $period = DB::table('school_periods')->find($periodId);

        return (int) DB::table('weekly_timetable_entries')->insertGetId(array_merge([
            'academic_year_id' => $term->academic_year_id, 'academic_term_id' => $termId, 'class_section_id' => $assignment->class_section_id,
            'teacher_class_assignment_id' => $assignmentId, 'teacher_id' => $assignment->teacher_id, 'subject_id' => $assignment->subject_id,
            'school_period_id' => $periodId, 'weekday' => $weekday, 'start_time' => $period->start_time, 'end_time' => $period->end_time,
            'term_start_date' => $term->start_date, 'term_end_date' => $term->end_date,
        ], $overrides));
    }
}
