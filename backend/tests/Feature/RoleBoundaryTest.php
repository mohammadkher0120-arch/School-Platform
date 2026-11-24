<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AbsenceAlert;
use Database\Seeders\DefaultRolesSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PostgresSchemaInvariantTestCase;

/**
 * The six roles of a school against the routes of every module, using the permission catalog and role templates the
 * product ships. A role passes a probe when its answer is anything but 403, so an unknown id or an invalid payload still
 * proves the gate opened. Object-level tests then use real records to show that a permitted role cannot reach
 * another section's, student's or guardian's data.
 */
class RoleBoundaryTest extends PostgresSchemaInvariantTestCase
{
    private const ROLES = ['admin', 'teacher', 'registrar', 'accountant', 'guardian', 'student'];

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, int> */
    private array $w = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->installRoles();
        $this->buildWorld();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: list<string>}>
     */
    public static function probes(): array
    {
        $term = '/api/academic/years/{year}/terms/{term}';
        $a = "$term/sections/{sectionA}";

        return [
            'users list' => ['GET', '/api/admin/users', [], ['admin']],
            'roles list' => ['GET', '/api/admin/roles', [], ['admin']],
            'role assignment' => ['PUT', '/api/admin/users/{teacherUser}/roles', ['roles' => []], ['admin']],
            'user creation' => ['POST', '/api/admin/users', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'a-long-fixture-password-1'], ['admin']],
            'audit log' => ['GET', '/api/admin/audit-logs', [], ['admin']],
            'school settings' => ['GET', '/api/school/settings', [], ['admin']],
            'school profile update' => ['PUT', '/api/school/profile', ['name' => 'x'], ['admin']],
            'students list' => ['GET', '/api/academic/students', [], ['admin', 'registrar', 'accountant']],
            'student creation' => ['POST', '/api/academic/students', ['name_ar' => 'x'], ['admin', 'registrar']],
            'guardians list' => ['GET', '/api/academic/guardians', [], ['admin', 'registrar', 'accountant']],
            'teachers list' => ['GET', '/api/academic/teachers', [], ['admin']],
            'enrollments list' => ['GET', '/api/academic/years/{year}/enrollments', [], ['admin', 'registrar', 'accountant']],
            'sections list' => ['GET', '/api/academic/years/{year}/sections', [], ['admin', 'teacher', 'registrar', 'accountant']],
            'section creation' => ['POST', '/api/academic/years/{year}/sections', ['section_code' => 'Z'], ['admin']],
            'year lock' => ['PUT', '/api/academic/years/{year}/lock', ['is_locked' => false], ['admin']],
            'timetable of a section' => ['GET', "$a/timetable", [], ['admin', 'teacher']],
            'lesson attendance view' => ['GET', "$a/attendance/2026-09-08", [], ['admin', 'teacher', 'registrar']],
            'lesson attendance write' => ['POST', "$a/attendance/2026-09-08/lessons/{lessonA}", ['records' => []], ['admin', 'teacher']],
            'daily attendance view' => ['GET', "$a/daily-attendance/2026-09-08", [], ['admin', 'teacher']],
            'daily attendance write' => ['POST', "$a/daily-attendance/2026-09-08", ['records' => []], ['admin', 'teacher']],
            'section attendance summary' => ['GET', '/api/academic/years/{year}/sections/{sectionA}/attendance-summary?from=2026-09-01&to=2026-09-30', [], ['admin', 'teacher', 'registrar']],
            'student attendance summary' => ['GET', '/api/academic/students/{studentA}/attendance-summary?from=2026-09-01&to=2026-09-30', [], ['admin', 'registrar']],
            'staff attendance' => ['GET', '/api/academic/staff-attendance/2026-09-08', [], ['admin']],
            'assessments list' => ['GET', "$a/assessments", [], ['admin', 'teacher']],
            'assessment creation' => ['POST', "$a/assessments", ['title' => 'x', 'scheduled_date' => '2026-09-10', 'maximum_score' => '10', 'subject_id' => '{subjectA}'], ['admin', 'teacher']],
            'grading scales' => ['GET', '/api/academic/grading-scales', [], ['admin']],
            'results publish' => ['POST', "$a/results/publish", [], ['admin']],
            'results view' => ['GET', "$a/results", [], ['admin', 'registrar']],
            'final results view' => ['GET', '/api/academic/years/{year}/sections/{sectionA}/final-results', [], ['admin', 'registrar']],
            'report card pdf' => ['GET', "$term/students/{studentA}/report-card", [], ['admin', 'registrar']],
            'fee categories' => ['GET', '/api/finance/fee-categories', [], ['admin', 'accountant']],
            'fee category creation' => ['POST', '/api/finance/fee-categories', ['code' => 'X', 'name_ar' => 'x'], ['admin', 'accountant']],
            'discounts' => ['GET', '/api/finance/discounts', [], ['admin', 'accountant']],
            'invoices list' => ['GET', '/api/finance/invoices', [], ['admin', 'accountant']],
            'invoice generation' => ['POST', '/api/finance/years/{year}/invoices/generate', ['student_id' => 1, 'due_date' => '2027-01-01'], ['admin', 'accountant']],
            'payments list' => ['GET', '/api/finance/payments', [], ['admin', 'accountant']],
            'payment recording' => ['POST', '/api/finance/payments', ['student_id' => 1, 'amount' => '1', 'method' => 'cash'], ['admin', 'accountant']],
            'student balance' => ['GET', '/api/finance/students/{studentA}/balance', [], ['admin', 'accountant']],
            'student statement' => ['GET', '/api/finance/students/{studentA}/statement', [], ['admin', 'accountant']],
            'announcement management list' => ['GET', '/api/communications/announcements', [], ['admin']],
            'announcement creation' => ['POST', '/api/communications/announcements', ['title' => 'x', 'body' => 'y', 'audience' => 'school'], ['admin']],
            'announcement removal' => ['DELETE', '/api/communications/announcements/{announcement}', [], ['admin']],
            'academic export' => ['GET', '/api/reports/enrollments', [], ['admin', 'registrar']],
            'roster export' => ['GET', '/api/reports/sections/{sectionA}/roster', [], ['admin', 'registrar']],
            'attendance export' => ['GET', '/api/reports/attendance?from=2026-09-01&to=2026-09-30', [], ['admin', 'registrar']],
            'result export' => ['GET', '/api/reports/results?result_publication_id=1', [], ['admin', 'registrar']],
            'finance export' => ['GET', '/api/reports/invoices', [], ['admin', 'accountant']],
            'balances export' => ['GET', '/api/reports/balances', [], ['admin', 'accountant']],
            'dashboard' => ['GET', '/api/dashboard', [], self::ROLES],
            'own notifications' => ['GET', '/api/notifications', [], self::ROLES],
            'announcement feed' => ['GET', '/api/announcements', [], self::ROLES],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $allowed
     */
    #[DataProvider('probes')]
    public function test_each_role_reaches_exactly_the_routes_its_template_grants(string $method, string $uri, array $payload, array $allowed): void
    {
        $uri = $this->expand($uri);
        $payload = $this->expandPayload($payload);
        foreach (self::ROLES as $role) {
            $this->actingAs($this->users[$role], 'web');
            $status = $this->json($method, $uri, $payload)->getStatusCode();
            if (in_array($role, $allowed, true)) {
                $this->assertNotSame(403, $status, "$role must reach $method $uri");
                $this->assertNotSame(401, $status, "$role must be signed in for $method $uri");
            } else {
                $this->assertSame(403, $status, "$role must not reach $method $uri");
            }
        }
    }

    public function test_guests_reach_nothing(): void
    {
        $open = [];
        foreach (self::probes() as $name => [$method, $uri, $payload]) {
            if ($this->json($method, $this->expand($uri), $this->expandPayload($payload))->getStatusCode() !== 401) {
                $open[] = $name;
            }
        }
        $this->assertSame([], $open, 'These routes answer a guest with something other than 401.');
    }

    public function test_a_teacher_works_only_in_the_sections_they_teach(): void
    {
        $a = "/api/academic/years/{$this->w['year']}/terms/{$this->w['term']}/sections/{$this->w['sectionA']}";
        $b = "/api/academic/years/{$this->w['year']}/terms/{$this->w['term']}/sections/{$this->w['sectionB']}";
        $this->actingAs($this->users['teacher'], 'web');

        $this->postJson("$a/attendance/2026-09-08/lessons/{$this->w['lessonA']}", ['records' => [['student_id' => $this->w['studentA'], 'status' => 'present']]])->assertCreated();
        $this->postJson("$b/attendance/2026-09-08/lessons/{$this->w['lessonB']}", ['records' => [['student_id' => $this->w['studentB'], 'status' => 'present']]])->assertForbidden();
        // The other teacher's lesson is not theirs, even under their own section.
        $this->postJson("$a/attendance/2026-09-08/lessons/{$this->w['lessonB']}", ['records' => [['student_id' => $this->w['studentA'], 'status' => 'present']]])->assertForbidden();
        $this->getJson("$b/attendance/2026-09-08")->assertForbidden();
        $this->getJson("$b/timetable")->assertForbidden();
        $this->getJson("$b/daily-attendance/2026-09-08")->assertForbidden();
        $this->postJson("$b/daily-attendance/2026-09-08", ['records' => [['student_id' => $this->w['studentB'], 'status' => 'absent']]])->assertForbidden();
        $this->getJson("/api/academic/years/{$this->w['year']}/sections/{$this->w['sectionB']}/attendance-summary?from=2026-09-01&to=2026-09-30")->assertForbidden();
        $this->getJson("$b/assessments")->assertForbidden();
        $this->postJson("$b/assessments", ['title' => 'x', 'scheduled_date' => '2026-09-10', 'maximum_score' => '10', 'subject_id' => $this->w['subjectB']])->assertForbidden();
        $this->assertSame(0, DB::table('attendance_sessions')->where('class_section_id', $this->w['sectionB'])->count());
    }

    public function test_a_teacher_cannot_reach_another_teachers_assessments_or_marks_by_guessing_ids(): void
    {
        $a = "/api/academic/years/{$this->w['year']}/terms/{$this->w['term']}/sections/{$this->w['sectionA']}";
        $b = "/api/academic/years/{$this->w['year']}/terms/{$this->w['term']}/sections/{$this->w['sectionB']}";
        $this->actingAs($this->users['teacher'], 'web');
        $assessment = $this->postJson("$a/assessments", ['title' => 'اختبار', 'scheduled_date' => '2026-09-10', 'maximum_score' => '10', 'subject_id' => $this->w['subjectA']])->assertCreated()->json('data.id');
        $mark = $this->postJson("$a/assessments/$assessment/marks", ['records' => [['student_id' => $this->w['studentA'], 'status' => 'graded', 'score' => '7']]])->assertCreated()->json('data.0.id');

        $this->actingAs($this->users['teacherB'], 'web');
        $this->getJson("$a/assessments/$assessment")->assertForbidden();
        $this->getJson("$a/assessments/$assessment/marks")->assertForbidden();
        $this->patchJson("$a/assessments/$assessment/marks/$mark", ['status' => 'graded', 'score' => '10', 'reason' => 'Raised without right'])->assertForbidden();
        $this->deleteJson("$a/assessments/$assessment")->assertForbidden();
        // Their own section path with the other section's identifiers finds nothing.
        foreach ([
            $this->getJson("$b/assessments/$assessment"), $this->getJson("$b/assessments/$assessment/marks"),
            $this->patchJson("$b/assessments/$assessment/marks/$mark", ['status' => 'graded', 'score' => '10', 'reason' => 'Raised without right']),
            $this->deleteJson("$b/assessments/$assessment"),
        ] as $response) {
            $this->assertContains($response->getStatusCode(), [403, 404]);
        }

        $this->assertSame('7.0000', DB::table('student_marks')->where('id', $mark)->value('score'));
        $this->assertSame(1, DB::table('assessments')->where('id', $assessment)->count());
    }

    public function test_the_registrar_reads_attendance_but_cannot_change_it_or_marks(): void
    {
        $a = "/api/academic/years/{$this->w['year']}/terms/{$this->w['term']}/sections/{$this->w['sectionA']}";
        $this->actingAs($this->users['registrar'], 'web');

        $this->getJson("$a/attendance/2026-09-08")->assertOk();
        $this->postJson("$a/attendance/2026-09-08/lessons/{$this->w['lessonA']}", ['records' => []])->assertForbidden();
        $this->postJson("$a/daily-attendance/2026-09-08", ['records' => []])->assertForbidden();
        $this->getJson("$a/assessments")->assertForbidden();
        $this->postJson("$a/results/publish", [])->assertForbidden();
    }

    public function test_guardians_and_students_see_no_one_elses_records_through_staff_routes(): void
    {
        foreach (['guardian', 'student'] as $role) {
            $this->actingAs($this->users[$role], 'web');
            foreach ([
                "/api/academic/students/{$this->w['studentA']}", "/api/academic/students/{$this->w['studentB']}", "/api/academic/guardians/{$this->w['guardianBId']}",
                "/api/academic/students/{$this->w['studentB']}/attendance-summary?from=2026-09-01&to=2026-09-30", "/api/finance/students/{$this->w['studentB']}/balance",
                "/api/finance/invoices/{$this->w['invoiceB']}", "/api/finance/payments/{$this->w['paymentB']}", '/api/finance/invoices', '/api/finance/payments',
                "/api/academic/years/{$this->w['year']}/terms/{$this->w['term']}/students/{$this->w['studentB']}/report-card", "/api/reports/sections/{$this->w['sectionB']}/roster",
            ] as $uri) {
                $this->getJson($uri)->assertForbidden();
            }
        }
    }

    public function test_the_accountant_cannot_apply_a_payment_to_another_students_invoice(): void
    {
        $this->actingAs($this->users['accountant'], 'web');

        $this->postJson("/api/finance/payments/{$this->w['paymentA']}/allocations", ['allocations' => [['invoice_id' => $this->w['invoiceB'], 'amount' => '1.00']]])->assertUnprocessable();
        $this->assertSame(0, DB::table('payment_allocations')->where('invoice_id', $this->w['invoiceB'])->count());
        $this->postJson('/api/finance/payments', ['student_id' => $this->w['studentA'], 'amount' => '5.00', 'method' => 'cash', 'allocations' => [['invoice_id' => $this->w['invoiceB'], 'amount' => '5.00']]])->assertUnprocessable();
        $this->assertSame(0, DB::table('payment_allocations')->where('invoice_id', $this->w['invoiceB'])->count());
    }

    public function test_the_accountant_has_no_academic_write_access(): void
    {
        $a = "/api/academic/years/{$this->w['year']}/terms/{$this->w['term']}/sections/{$this->w['sectionA']}";
        $this->actingAs($this->users['accountant'], 'web');

        $this->postJson('/api/academic/students', ['name_ar' => 'x'])->assertForbidden();
        $this->patchJson("/api/academic/students/{$this->w['studentA']}", ['name_ar' => 'x'])->assertForbidden();
        $this->deleteJson("/api/academic/students/{$this->w['studentA']}")->assertForbidden();
        $this->getJson("$a/attendance/2026-09-08")->assertForbidden();
        $this->getJson("$a/assessments")->assertForbidden();
    }

    public function test_announcements_reach_only_their_audience_and_cannot_be_opened_by_id(): void
    {
        $this->actingAs($this->users['admin'], 'web');
        $mine = $this->postJson('/api/communications/announcements', ['title' => 'للشعبة أ', 'body' => 'نص', 'audience' => 'class_section', 'class_section_id' => $this->w['sectionA']])->assertCreated()->json('data.id');
        $guardians = $this->postJson('/api/communications/announcements', ['title' => 'لأولياء الأمور', 'body' => 'نص', 'audience' => 'guardians'])->assertCreated()->json('data.id');

        $expect = [
            'guardian' => [$mine, $guardians], 'student' => [$mine], 'teacher' => [$mine], 'teacherB' => [], 'registrar' => [], 'accountant' => [], 'guardianB' => [$guardians],
        ];
        foreach ($expect as $role => $visible) {
            $this->actingAs($this->users[$role], 'web');
            $ids = array_values(array_diff(array_column($this->getJson('/api/announcements')->assertOk()->json('data'), 'id'), [(string) $this->w['announcement']]));
            $this->assertEqualsCanonicalizing($visible, $ids, $role);
            foreach ([$mine, $guardians] as $id) {
                if (in_array($id, $visible, true)) {
                    $this->getJson("/api/announcements/$id")->assertOk();
                    $this->postJson("/api/announcements/$id/read")->assertOk();
                } else {
                    $this->getJson("/api/announcements/$id")->assertNotFound();
                    $this->postJson("/api/announcements/$id/read")->assertNotFound();
                }
            }
        }
        $this->assertSame(['guardian' => 2, 'student' => 1, 'teacher' => 1, 'guardianB' => 1], [
            'guardian' => DB::table('announcement_reads')->where('user_id', $this->users['guardian']->id)->count(),
            'student' => DB::table('announcement_reads')->where('user_id', $this->users['student']->id)->count(),
            'teacher' => DB::table('announcement_reads')->where('user_id', $this->users['teacher']->id)->count(),
            'guardianB' => DB::table('announcement_reads')->where('user_id', $this->users['guardianB']->id)->count(),
        ]);
    }

    public function test_no_one_reads_or_marks_another_users_notifications(): void
    {
        $this->users['guardian']->notify(new AbsenceAlert($this->w['studentA'], 'أ', '2026-09-01'));
        $foreign = DB::table('notifications')->value('id');

        foreach (['guardianB', 'student', 'teacher', 'registrar', 'accountant', 'admin'] as $role) {
            $this->actingAs($this->users[$role], 'web');
            $this->assertSame([], $this->getJson('/api/notifications')->assertOk()->json('data'), $role);
            $this->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread', 0);
            $this->postJson("/api/notifications/$foreign/read")->assertNotFound();
            $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 0);
        }
        $this->assertNull(DB::table('notifications')->where('id', $foreign)->value('read_at'));
        $this->actingAs($this->users['guardian'], 'web');
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_dashboard_shows_each_role_only_what_its_permissions_open(): void
    {
        $sections = [];
        foreach (self::ROLES as $role) {
            $this->actingAs($this->users[$role], 'web');
            $sections[$role] = array_keys($this->getJson('/api/dashboard')->assertOk()->json('data.sections'));
            sort($sections[$role]);
        }

        $this->assertSame(['attendance', 'enrollment', 'finance', 'me', 'people', 'results'], $sections['admin']);
        $this->assertSame(['enrollment', 'me', 'people', 'results'], array_values(array_diff($sections['registrar'], ['attendance'])));
        $this->assertContains('finance', $sections['accountant']);
        $this->assertNotContains('finance', $sections['registrar']);
        $this->assertNotContains('people', $sections['teacher']);
        $this->assertSame(['me'], $sections['guardian']);
        $this->assertSame(['me'], $sections['student']);
    }

    public function test_exports_never_leave_the_roles_that_hold_them(): void
    {
        $this->actingAs($this->users['registrar'], 'web');
        $this->get('/api/reports/enrollments')->assertOk();
        $this->get('/api/reports/balances')->assertForbidden();
        $this->actingAs($this->users['accountant'], 'web');
        $this->get('/api/reports/balances')->assertOk();
        $this->get('/api/reports/enrollments')->assertForbidden();
        foreach (['teacher', 'guardian', 'student'] as $role) {
            $this->actingAs($this->users[$role], 'web');
            $this->get('/api/reports/enrollments')->assertForbidden();
            $this->get('/api/reports/invoices')->assertForbidden();
        }
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'report.exported')->count());
    }

    /**
     * The catalog the product ships, the default role templates, and an administrator who holds every permission.
     */
    private function installRoles(): void
    {
        $catalogs = [config('school_rbac')] + array_map(fn (array $catalog): array => $catalog, (array) config('school_rbac_upgrades'));
        foreach ($catalogs as $catalog) {
            foreach ($catalog['permissions'] as $name => $labels) {
                Permission::query()->forceCreate(['name' => $name, 'group' => $catalog['group'], 'display_name_ar' => $labels['display_name_ar'], 'display_name_en' => $labels['display_name_en']]);
            }
        }
        $this->seed(DefaultRolesSeeder::class);
        $admin = Role::query()->forceCreate(['name' => Role::ADMINISTRATOR, 'display_name_ar' => 'مدير المدرسة', 'is_system' => true]);
        $admin->permissions()->sync(Permission::query()->pluck('id'));

        $roles = ['admin' => $admin, 'teacher' => 'teacher', 'teacherB' => 'teacher', 'registrar' => 'registrar', 'accountant' => 'accountant', 'guardian' => 'guardian', 'guardianB' => 'guardian', 'student' => 'student'];
        foreach ($roles as $key => $role) {
            $user = User::factory()->create();
            $user->roles()->attach($role instanceof Role ? $role : Role::query()->where('name', $role)->sole());
            $this->users[$key] = $user;
        }
    }

    private function buildWorld(): void
    {
        DB::table('school_profile')->updateOrInsert(['id' => 1], ['name' => 'Test School', 'currency_code' => 'USD']);
        $year = $this->createAcademicYear(['is_current' => true]);
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $sectionA = $this->createClassSection($year, $grade);
        $sectionB = $this->createClassSection($year, $grade);
        $subjectA = $this->createSubject();
        $subjectB = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subjectA);
        $this->createCurriculumSubject($year, $grade, $subjectB);
        $teacherA = $this->createTeacher($this->users['teacher']->id);
        $teacherB = $this->createTeacher($this->users['teacherB']->id);
        $assignmentA = $this->createTeacherAssignment($year, $grade, $sectionA, $subjectA, $teacherA);
        $assignmentB = $this->createTeacherAssignment($year, $grade, $sectionB, $subjectB, $teacherB);
        $period = $this->createSchoolPeriod($year, $term);
        $lessonA = $this->createTimetableLesson($term, $assignmentA, $period, 2);
        $lessonB = $this->createTimetableLesson($term, $assignmentB, $period, 2);

        $studentA = $this->createStudent($this->users['student']->id);
        $studentB = $this->createStudent();
        $this->createEnrollment($studentA, $year, $grade, $sectionA);
        $this->createEnrollment($studentB, $year, $grade, $sectionB);
        $guardianA = $this->createGuardian($this->users['guardian']->id);
        $guardianB = $this->createGuardian($this->users['guardianB']->id);
        DB::table('guardian_student')->insert([
            ['guardian_id' => $guardianA, 'student_id' => $studentA, 'relationship_type' => 'father', 'is_active' => true],
            ['guardian_id' => $guardianB, 'student_id' => $studentB, 'relationship_type' => 'mother', 'is_active' => true],
        ]);

        $category = DB::table('fee_categories')->insertGetId(['code' => 'TUI'.random_int(1, 99999), 'name_ar' => 'رسوم']);
        DB::table('fee_structures')->insert(['academic_year_id' => $year, 'grade_level_id' => $grade, 'fee_category_id' => $category, 'amount' => '100.00']);
        $this->actingAs($this->users['accountant'], 'web');
        $invoices = [];
        $payments = [];
        foreach (['A' => $studentA, 'B' => $studentB] as $key => $student) {
            $invoices[$key] = (int) $this->postJson("/api/finance/years/$year/invoices/generate", ['student_id' => $student, 'due_date' => '2027-06-01'])->assertCreated()->json('data.invoice_ids.0');
            $payments[$key] = (int) $this->postJson('/api/finance/payments', ['student_id' => $student, 'amount' => '30.00', 'method' => 'cash', 'allocations' => []])->assertCreated()->json('data.id');
        }

        // The setup signed in as the accountant. Every test starts as a guest again.
        $this->app['auth']->forgetGuards();

        $this->w = [
            'year' => $year, 'term' => $term, 'grade' => $grade, 'sectionA' => $sectionA, 'sectionB' => $sectionB, 'subjectA' => $subjectA, 'subjectB' => $subjectB,
            'lessonA' => $lessonA, 'lessonB' => $lessonB, 'studentA' => $studentA, 'studentB' => $studentB, 'guardianAId' => $guardianA, 'guardianBId' => $guardianB,
            'invoiceA' => $invoices['A'], 'invoiceB' => $invoices['B'], 'paymentA' => $payments['A'], 'paymentB' => $payments['B'],
        ];
        $this->w['announcement'] = (int) DB::table('announcements')->insertGetId([
            'title' => 'x', 'body' => 'y', 'audience' => 'school', 'created_by_user_id' => $this->users['admin']->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function expandPayload(array $payload): array
    {
        return array_map(fn (mixed $value): mixed => is_string($value) && preg_match('/\A\{(\w+)\}\z/', $value, $match) === 1 ? $this->w[$match[1]] : $value, $payload);
    }

    private function expand(string $uri): string
    {
        $values = $this->w + ['teacherUser' => $this->users['teacher']->id];

        return preg_replace_callback('/\{(\w+)\}/', fn (array $match): string => (string) $values[$match[1]], $uri);
    }
}
