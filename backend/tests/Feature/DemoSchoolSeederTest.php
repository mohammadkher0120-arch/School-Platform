<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DemoSchoolSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\PostgresSchemaInvariantTestCase;

class DemoSchoolSeederTest extends PostgresSchemaInvariantTestCase
{
    private const COUNTS = [
        'academic_years' => 1, 'academic_terms' => 2, 'educational_stages' => 2, 'grade_levels' => 4, 'class_sections' => 8, 'rooms' => 8, 'subjects' => 5,
        'curriculum_subjects' => 20, 'teachers' => 5, 'students' => 64, 'guardians' => 64, 'guardian_student' => 64, 'student_enrollments' => 64,
        'teacher_class_assignments' => 40, 'school_periods' => 6, 'weekly_timetable_entries' => 50, 'daily_attendance_records' => 80, 'assessments' => 2,
        'student_marks' => 16, 'grading_scale_bands' => 5, 'fee_categories' => 3, 'fee_structures' => 12, 'users' => 8,
    ];

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        foreach (['production', 'staging'] as $environment) {
            $this->app['env'] = $environment;
            try {
                $this->app->make(DemoSchoolSeeder::class)->run();
                $this->fail("The seeder ran in $environment.");
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('local and testing', $exception->getMessage());
            }
            $this->assertSame(0, DB::table('students')->count());
            $this->assertSame(0, DB::table('academic_years')->count());
        }
    }

    public function test_it_builds_a_complete_sample_school(): void
    {
        $this->seed(DemoSchoolSeeder::class);

        foreach (self::COUNTS as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), $table);
        }
        $this->assertSame('2026/2027', DB::table('academic_years')->where('is_current', true)->value('name'));
        $this->assertSame('JOD', DB::table('school_profile')->value('currency_code'));
        $this->assertSame(8, DB::table('student_enrollments')->where('status', 'active')->distinct()->count('student_id') / 8);
        $this->assertSame(DB::table('students')->count(), DB::table('student_enrollments')->distinct()->count('student_id'));
        $this->assertSame(5, DB::table('daily_attendance_records')->where('class_section_id', DB::table('class_sections')->where('section_code', 'A')->orderBy('id')->value('id'))->distinct()->count('attendance_date'));
        $this->assertGreaterThan(0, DB::table('daily_attendance_records')->where('status', 'absent')->count());
        $this->assertGreaterThan(0, DB::table('daily_attendance_records')->where('status', 'late')->count());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->seed(DemoSchoolSeeder::class);
        $before = collect(self::COUNTS)->map(fn (int $count, string $table): int => DB::table($table)->count())->all();
        $ids = DB::table('students')->orderBy('id')->pluck('id')->all();

        $this->seed(DemoSchoolSeeder::class);

        $this->assertSame($before, collect(self::COUNTS)->map(fn (int $count, string $table): int => DB::table($table)->count())->all());
        $this->assertSame($ids, DB::table('students')->orderBy('id')->pluck('id')->all());
    }

    public function test_it_keeps_an_existing_current_year_and_default_scale(): void
    {
        $existing = $this->createAcademicYear(['name' => '2099/2100', 'start_date' => '2099-09-01', 'end_date' => '2100-06-30', 'is_current' => true]);
        DB::table('grading_scales')->insert(['code' => 'OWN', 'name_ar' => 'سلم المدرسة', 'is_default' => true]);

        $this->seed(DemoSchoolSeeder::class);

        $this->assertSame([$existing], DB::table('academic_years')->where('is_current', true)->pluck('id')->all());
        $this->assertSame(['OWN'], DB::table('grading_scales')->where('is_default', true)->pluck('code')->all());
    }

    public function test_login_accounts_share_the_configured_password_or_an_unknown_one(): void
    {
        $this->seed(DemoSchoolSeeder::class);

        $users = User::query()->where('email', 'like', 'demo.%@school.test')->get();
        $this->assertCount(8, $users);
        $this->assertCount(1, $users->pluck('password')->unique());
        $this->assertTrue(str_starts_with($users[0]->password, '$2y$'));
        foreach (['password', 'demo-fixture-password'] as $guess) {
            $this->assertFalse(password_verify($guess, $users[0]->password));
        }
    }

    public function test_the_configured_password_is_used_for_new_accounts(): void
    {
        config(['school_demo.password' => 'demo-fixture-password']);

        $this->seed(DemoSchoolSeeder::class);

        $this->assertTrue(password_verify('demo-fixture-password', User::query()->where('email', 'demo.teacher1@school.test')->value('password')));
        $this->assertTrue(password_verify('demo-fixture-password', User::query()->where('email', 'demo.guardian3@school.test')->value('password')));
    }

    public function test_teachers_and_guardians_get_their_roles_when_the_roles_exist(): void
    {
        $teacher = Role::query()->forceCreate(['name' => 'teacher', 'display_name_ar' => 'معلم']);
        $guardian = Role::query()->forceCreate(['name' => 'guardian', 'display_name_ar' => 'ولي أمر']);

        $this->seed(DemoSchoolSeeder::class);

        $this->assertSame(5, $teacher->users()->count());
        $this->assertSame(3, $guardian->users()->count());
    }

    public function test_the_sample_timetable_has_no_teacher_in_two_places_and_covers_the_curriculum(): void
    {
        $this->seed(DemoSchoolSeeder::class);

        $perSection = DB::table('weekly_timetable_entries')->selectRaw('class_section_id, count(*) as lessons')->groupBy('class_section_id')->pluck('lessons')->all();
        $this->assertSame([25, 25], array_map('intval', $perSection));
        $clashes = DB::table('weekly_timetable_entries')->selectRaw('teacher_id, weekday, school_period_id, count(*) as n')->groupBy('teacher_id', 'weekday', 'school_period_id')->havingRaw('count(*) > 1')->count();
        $this->assertSame(0, $clashes);
    }
}
