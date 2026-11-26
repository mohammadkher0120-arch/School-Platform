<?php

declare(strict_types=1);

namespace Tests\Feature\Schema;

use App\Models\Course;
use App\Models\Group;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssertsSqlState;
use Tests\TestCase;

/**
 * The database enforces the core invariants by itself, whatever code writes to it.
 */
final class CoreSchemaTest extends TestCase
{
    use AssertsSqlState, DatabaseTransactions;

    public function test_emails_are_unique_regardless_of_case(): void
    {
        DB::table('users')->insert(['name' => 'A', 'email' => 'Case@Example.test', 'password' => 'x']);

        $this->assertSqlState('23505', fn () => DB::table('users')->insert(['name' => 'B', 'email' => 'case@example.TEST', 'password' => 'x']), 'uq_users_email_lower');
    }

    public function test_the_profile_is_a_single_row_with_an_iso_currency(): void
    {
        $this->assertSqlState('23514', fn () => DB::table('institute_profile')->insert(['id' => 2, 'name' => 'Second']), 'chk_institute_profile_singleton');
        $this->assertSqlState('23514', fn () => DB::table('institute_profile')->insert(['id' => 1, 'name' => 'X', 'currency_code' => 'us1']), 'chk_institute_profile_currency');
    }

    public function test_group_constraints_reject_inconsistent_schedules(): void
    {
        $group = Group::factory()->make()->getAttributes();
        $group['course_id'] = Course::factory()->create()->id;
        $group['teacher_id'] = Teacher::factory()->create()->id;

        $this->assertSqlState('23514', fn () => DB::table('groups')->insert(['schedule_days' => '["mon","funday"]'] + $group), 'chk_groups_schedule_days');
        $this->assertSqlState('23514', fn () => DB::table('groups')->insert(['schedule_days' => '[]'] + $group), 'chk_groups_schedule_days');
        $this->assertSqlState('23514', fn () => DB::table('groups')->insert(['end_time' => '16:00'] + $group), 'chk_groups_times');
        $this->assertSqlState('23514', fn () => DB::table('groups')->insert(['capacity' => 0] + $group), 'chk_groups_capacity');
    }

    public function test_a_student_has_at_most_one_active_enrollment_per_group(): void
    {
        $group = Group::factory()->create();
        $student = Student::factory()->create();
        $row = ['student_id' => $student->id, 'group_id' => $group->id, 'agreed_price' => 10];
        DB::table('enrollments')->insert($row + ['status' => 'withdrawn', 'withdrawn_at' => now()->toDateString()]);
        DB::table('enrollments')->insert($row);

        $this->assertSqlState('23505', fn () => DB::table('enrollments')->insert($row), 'uq_enrollments_active_student_group');
        $this->assertSqlState('23514', fn () => DB::table('enrollments')->insert($row + ['status' => 'withdrawn']), 'chk_enrollments_withdrawal');
        $this->assertSqlState('23514', fn () => DB::table('enrollments')->insert(['agreed_price' => -1] + $row), 'chk_enrollments_price');
    }

    public function test_referenced_rows_cannot_be_removed(): void
    {
        $group = Group::factory()->create();

        $this->assertSqlState('23001', fn () => DB::table('courses')->where('id', $group->course_id)->delete(), 'fk_groups_course');
    }
}
