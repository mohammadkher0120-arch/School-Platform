<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Tests\Support\PostgresSchemaInvariantTestCase;

class StudentMarkTest extends PostgresSchemaInvariantTestCase
{
    private const VIEW = 'academic.marks.view';

    private const MANAGE = 'academic.marks.manage';

    public function test_records_exact_decimal_scores_zero_and_absence_without_filling_unrecorded_marks(): void
    {
        $context = $this->context();
        $path = $this->path($context);
        $this->signIn();
        [$zero, $absent, $full, $unrecorded] = $this->enrollStudents($context, 4);
        $this->postJson($path, ['records' => [
            $this->grade($zero, '0'),
            ['student_id' => $absent, 'status' => 'absent', 'score' => null],
            $this->grade($full, '25.1234'),
        ]])->assertCreated()->assertJsonCount(3, 'data');

        $this->getJson($path)->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.score', '0.0000')->assertJsonPath('data.0.status', 'graded')
            ->assertJsonPath('data.1.status', 'absent')->assertJsonPath('data.1.score', null)
            ->assertJsonPath('data.2.score', '25.1234');
        $this->assertDatabaseMissing('student_marks', ['student_id' => $unrecorded]);
    }

    public function test_rejects_invalid_batches_and_duplicates_without_partial_records(): void
    {
        $context = $this->context();
        $path = $this->path($context);
        $this->signIn();
        [$student, $other] = $this->enrollStudents($context, 2);
        foreach (['25.1235', '1.23456', ' ', 1.25, null] as $score) {
            $this->postJson($path, ['records' => [$this->grade($student, '1'), $this->grade($other, $score)]])
                ->assertUnprocessable()->assertJsonValidationErrors('records.1.score');
        }
        $this->postJson($path, ['records' => [$this->grade($student, '1'), $this->grade($student, '2')]])->assertUnprocessable();
        $this->postJson($path, ['records' => [$this->grade($student, '1'), $this->grade($other, '1') + ['assessment_id' => 1]]])->assertUnprocessable();
        $this->postJson($path, ['records' => [$this->grade($student, '1'), ['student_id' => $other, 'status' => 'absent', 'score' => '0']]])
            ->assertUnprocessable()->assertJsonValidationErrors('records.1.score');
        $this->postJson($path, ['records' => [['student_id' => $student, 'status' => 'absent']]])
            ->assertUnprocessable()->assertJsonValidationErrors('records.0.score');
        $this->assertDatabaseCount('student_marks', 0);

        $id = $this->postJson($path, ['records' => [$this->grade($other, '1')]])->assertCreated()->json('data.0.id');
        $this->postJson($path, ['records' => [$this->grade($student, '2'), $this->grade($other, '3')]])->assertConflict();
        $mark = DB::table('student_marks')->where('id', $id);
        $this->assertForeignKeyViolation(fn () => $mark->update(['student_id' => $student]), 'fk_student_marks_enrollment');
        $this->assertForeignKeyViolation(fn () => $mark->update(['scheduled_date' => '2026-10-16']), 'fk_student_marks_assessment');
        $this->assertCheckViolation(fn () => $mark->update(['score' => '25.1235']), 'chk_student_marks_score');
        $this->assertDatabaseMissing('student_marks', ['student_id' => $student]);
        $this->assertDatabaseHas('student_marks', ['student_id' => $other, 'score' => '1.0000']);
    }

    public function test_transfer_date_preserves_earlier_marks_and_conflicting_transfers_roll_back(): void
    {
        $context = $this->context();
        $this->signIn(extra: ['academic.enrollments.manage']);
        $student = $this->createStudent();
        $source = $this->createEnrollment($student, $context['year'], $context['grade'], $context['section']);
        $destination = $this->createClassSection($context['year'], $context['grade']);
        $transfer = "/api/academic/years/{$context['year']}/enrollments/$source/transfer";
        $marks = ['records' => [$this->grade($student, '9')]];
        $this->postJson($this->path($context), $marks)->assertCreated();
        $before = DB::table('student_enrollments')->find($source);
        foreach (['2026-10-14', '2026-10-15'] as $date) {
            $this->postJson($transfer, ['to_class_section_id' => (string) $destination, 'transfer_date' => $date])
                ->assertConflict()->assertExactJson(['message' => 'The transfer conflicts with existing assessment marks.']);
        }
        $this->assertEquals($before, DB::table('student_enrollments')->find($source));
        $this->assertDatabaseCount('student_enrollments', 1);
        $this->assertDatabaseCount('student_section_transfers', 0);

        $target = $this->postJson($transfer, ['to_class_section_id' => (string) $destination, 'transfer_date' => '2026-10-16'])
            ->assertCreated()->json('data.to_enrollment_id');
        $destinationContext = array_replace($context, ['section' => $destination]);
        $this->postJson($this->path($destinationContext, $this->assessment($destinationContext, '2026-10-15')), $marks)->assertConflict();
        $this->postJson($this->path($context, $this->assessment($context, '2026-10-16')), $marks)->assertConflict();
        $this->postJson($this->path($destinationContext, $this->assessment($destinationContext, '2026-10-16')), $marks)
            ->assertCreated()->assertJsonPath('data.0.student_enrollment_id', (int) $target);
        $this->assertDatabaseHas('student_marks', ['assessment_id' => $context['assessment'], 'student_enrollment_id' => $source, 'score' => '9.0000']);
        $this->postJson($this->path($context, $this->assessment($context, '2026-10-14')), $marks)
            ->assertCreated()->assertJsonPath('data.0.student_enrollment_id', $source);
    }

    public function test_corrections_are_scoped_atomic_and_append_only(): void
    {
        $context = $this->context();
        $path = $this->path($context);
        $actor = $this->signIn();
        [$student] = $this->enrollStudents($context, 1);
        $id = $this->postJson($path, ['records' => [$this->grade($student, '5.2500')]])->assertCreated()->json('data.0.id');
        $record = "$path/$id";
        $change = ['status' => 'absent', 'score' => null];
        foreach ([' ', '.....'] as $reason) {
            $this->patchJson($record, $change + ['reason' => $reason])->assertUnprocessable()->assertJsonValidationErrors('reason');
        }
        $this->patchJson($record, $change)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patchJson($record, ['status' => 'graded', 'score' => '5.25', 'reason' => 'No change'])
            ->assertUnprocessable()->assertJsonValidationErrors('score');
        $this->assertDatabaseCount('student_mark_corrections', 0);
        $this->patchJson($record, $change + ['reason' => 'Corrected the attendance sheet.'])->assertOk()->assertJsonPath('data.score', null);

        $this->getJson("$record/corrections")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.previous_status', 'graded')->assertJsonPath('data.0.previous_score', '5.2500')
            ->assertJsonPath('data.0.new_status', 'absent')->assertJsonPath('data.0.new_score', null)
            ->assertJsonPath('data.0.corrected_by_user_id', $actor->id)
            ->assertJsonPath('data.0.reason', 'Corrected the attendance sheet.')
            ->assertJsonStructure(['data' => [['created_at']]]);
        $other = $this->path($context, $this->assessment($context, '2026-10-16'));
        $this->patchJson("$other/$id", $change + ['reason' => 'Wrong assessment'])->assertNotFound();
        $this->getJson("$other/$id/corrections")->assertNotFound();

        $audit = DB::table('student_mark_corrections')->where('student_mark_id', $id);
        $this->assertTriggerViolation(fn () => $audit->update(['reason' => 'Changed audit']));
        $this->assertTriggerViolation(fn () => $audit->delete());
        $this->assertTriggerViolation(fn () => DB::statement('TRUNCATE public.student_mark_corrections'));
        $this->assertDatabaseHas('student_marks', ['id' => $id, 'status' => 'absent', 'score' => null]);
        $this->assertDatabaseCount('student_mark_corrections', 1);
    }

    public function test_existing_marks_freeze_assessment_date_and_maximum_and_locked_periods_block_writes(): void
    {
        $context = $this->context();
        $path = $this->path($context);
        $this->signIn(extra: ['academic.assessments.manage']);
        [$student, $other] = $this->enrollStudents($context, 2);
        $id = $this->postJson($path, ['records' => [$this->grade($student, '1')]])->assertCreated()->json('data.0.id');
        $parent = substr($path, 0, -strlen('/marks'));
        $this->patchJson($parent, ['scheduled_date' => '2026-10-16'])->assertConflict();
        $this->patchJson($parent, ['maximum_score' => '26.1234'])->assertConflict();
        $this->patchJson($parent, ['title' => 'Updated title'])->assertOk();

        foreach (['academic_years' => 'year', 'academic_terms' => 'term'] as $table => $key) {
            $period = DB::table($table)->where('id', $context[$key]);
            $period->update(['is_locked' => true]);
            $this->postJson($path, ['records' => [$this->grade($other, '2')]])->assertConflict();
            $this->patchJson("$path/$id", ['status' => 'absent', 'score' => null, 'reason' => 'Locked period'])->assertConflict();
            $this->getJson($path)->assertOk()->assertJsonCount(1, 'data');
            $period->update(['is_locked' => false]);
        }
        $this->assertDatabaseCount('student_mark_corrections', 0);
    }

    public function test_marks_and_correction_history_require_permissions_and_writes_require_csrf(): void
    {
        $path = $this->path($this->context());
        $batch = ['records' => [$this->grade(1, '1')]];
        $correction = ['status' => 'absent', 'score' => null, 'reason' => 'Updated record'];
        $this->get($path)->assertUnauthorized();
        $this->getJson("$path/1/corrections")->assertUnauthorized();
        $this->postJson($path, $batch)->assertUnauthorized();
        $this->signIn('teacher', manage: false);
        $this->postJson($path, $batch)->assertForbidden();
        $this->patchJson("$path/1", $correction)->assertForbidden();
        $this->signIn('observer', view: false, manage: false);
        $this->getJson("$path/1/corrections")->assertForbidden();

        $this->signIn();
        $this->app->instance(
            PreventRequestForgery::class,
            new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
            {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            },
        );
        $this->postJson($path, $batch)->assertStatus(419);
        $this->patchJson("$path/1", $correction)->assertStatus(419);
    }

    private function context(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $context = compact('year', 'term', 'grade', 'section', 'subject');

        return $context + ['assessment' => $this->assessment($context, '2026-10-15')];
    }

    private function assessment(array $context, string $date): int
    {
        return DB::table('assessments')->insertGetId([
            'academic_year_id' => $context['year'], 'academic_term_id' => $context['term'],
            'class_section_id' => $context['section'], 'grade_level_id' => $context['grade'], 'subject_id' => $context['subject'],
            'term_start_date' => '2026-09-01', 'term_end_date' => '2027-01-15',
            'title' => 'Assessment fixture', 'scheduled_date' => $date, 'maximum_score' => '25.1234',
        ]);
    }

    private function path(array $context, ?int $assessment = null): string
    {
        $assessment ??= $context['assessment'];

        return "/api/academic/years/{$context['year']}/terms/{$context['term']}/sections/{$context['section']}/assessments/$assessment/marks";
    }

    private function enrollStudents(array $context, int $count): array
    {
        $ids = [];
        for ($index = 0; $index < $count; $index++) {
            $student = $this->createStudent();
            $this->createEnrollment($student, $context['year'], $context['grade'], $context['section']);
            $ids[] = $student;
        }

        return $ids;
    }

    private function grade(int $student, mixed $score): array
    {
        return ['student_id' => $student, 'status' => 'graded', 'score' => $score];
    }

    private function signIn(string $roleName = 'school_admin', bool $view = true, bool $manage = true, array $extra = []): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => $roleName, 'display_name_ar' => 'دور اختبار', 'is_system' => $roleName === 'school_admin']);
        $user->roles()->attach($role);
        $permissions = [...($view ? [self::VIEW] : []), ...($manage ? [self::MANAGE] : []), ...$extra];
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->where('name', $name)->first()
                ?? Permission::query()->forceCreate(['name' => $name, 'group' => 'academic', 'display_name_ar' => 'صلاحية اختبار']));
        }
        $this->actingAs($user, 'web');

        return $user;
    }
}
