<?php

namespace Tests\Feature;

use App\Notifications\AbsenceAlert;
use App\Services\Finance\StudentAccount;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class ReportsTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const ACADEMIC = 'reports.academic.export';

    private const FINANCE = 'reports.finance.export';

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function test_exports_need_the_matching_export_permission(): void
    {
        $academic = ['/api/reports/enrollments', '/api/reports/sections/1/roster', '/api/reports/attendance', '/api/reports/results'];
        $finance = ['/api/reports/invoices', '/api/reports/payments', '/api/reports/balances'];
        foreach ([...$academic, ...$finance] as $path) {
            $this->getJson($path)->assertUnauthorized();
        }

        $this->actingAs($this->userWithPermissions(self::ACADEMIC), 'web');
        foreach ($finance as $path) {
            $this->getJson($path)->assertForbidden();
        }
        $this->actingAs($this->userWithPermissions(self::FINANCE), 'web');
        foreach ($academic as $path) {
            $this->getJson($path)->assertForbidden();
        }
        $this->actingAs($this->userWithPermissions('academic.students.view', 'finance.accounts.view'), 'web');
        foreach ([...$academic, ...$finance] as $path) {
            $this->getJson($path)->assertForbidden();
        }
    }

    public function test_the_enrollment_export_is_a_filtered_csv_download(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions(self::ACADEMIC), 'web');

        $response = $this->get('/api/reports/enrollments')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/attachment; filename=enrollments-\d{4}-\d{2}-\d{2}\.csv/', $response->headers->get('Content-Disposition'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $rows = $this->csv($content);
        $this->assertSame(['Academic year', 'Grade', 'Section', 'Student number', 'Name (ar)', 'Name (en)', 'Gender', 'Status', 'Enrollment type', 'Enrolled on', 'Ended on'], $rows[0]);
        $this->assertCount(6, $rows);
        $this->assertSame(['أحمد', 'سارة', 'ياسر'], array_slice(array_column(array_slice($rows, 1), 4), 0, 3));
        $this->assertSame('عام الاختبار', $rows[1][0]);

        $this->assertCount(4, $this->csv($this->get("/api/reports/enrollments?class_section_id={$w['section']}")->streamedContent()));
        $this->assertCount(3, $this->csv($this->get("/api/reports/enrollments?class_section_id={$w['otherSection']}")->streamedContent()));
        $this->assertCount(3, $this->csv($this->get('/api/reports/enrollments?status=withdrawn')->streamedContent()));
        $this->assertCount(2, $this->csv($this->get("/api/reports/enrollments?academic_year_id={$w['otherYear']}")->streamedContent()));
        $this->assertCount(6, $this->csv($this->get("/api/reports/enrollments?grade_level_id={$w['grade']}")->streamedContent()));
    }

    public function test_the_export_formats_and_filters_are_validated(): void
    {
        $this->world();
        $this->actingAs($this->userWithPermissions(self::ACADEMIC), 'web');

        foreach (['format=pdf', 'status=gone', 'unknown=1', 'academic_year_id=abc', 'format=csv&format=xlsx'] as $query) {
            $this->getJson("/api/reports/enrollments?$query")->assertUnprocessable();
        }
        DB::table('academic_years')->update(['is_current' => false]);
        $this->getJson('/api/reports/enrollments')->assertUnprocessable()->assertJsonValidationErrors('academic_year_id');
    }

    public function test_xlsx_carries_the_same_rows_as_csv(): void
    {
        $this->world();
        $this->actingAs($this->userWithPermissions(self::ACADEMIC), 'web');

        $csv = $this->get('/api/reports/enrollments?format=csv');
        $xlsx = $this->get('/api/reports/enrollments?format=xlsx')->assertOk();

        $this->assertSame(self::XLSX, $xlsx->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/filename=enrollments-\d{4}-\d{2}-\d{2}\.xlsx/', $xlsx->headers->get('Content-Disposition'));
        $this->assertSame($this->csv($csv->streamedContent()), $this->xlsx($xlsx->streamedContent()));
    }

    public function test_cells_that_could_run_as_formulas_are_neutralised(): void
    {
        $w = $this->world();
        DB::table('students')->where('id', $w['first'])->update(['name_ar' => '=HYPERLINK("http://example.test","x")', 'name_en' => '@SUM(1)']);
        $this->actingAs($this->userWithPermissions(self::ACADEMIC), 'web');

        foreach ([$this->csv($this->get('/api/reports/enrollments')->streamedContent()), $this->xlsx($this->get('/api/reports/enrollments?format=xlsx')->streamedContent())] as $rows) {
            $names = array_column(array_slice($rows, 1), 4);
            $this->assertContains("'=HYPERLINK(\"http://example.test\",\"x\")", $names);
            $this->assertContains("'@SUM(1)", array_column(array_slice($rows, 1), 5));
        }
    }

    public function test_the_roster_lists_the_active_students_with_their_primary_guardian(): void
    {
        $w = $this->world();
        $guardian = $this->createGuardian(null, ['name_ar' => 'ولي أحمد', 'primary_phone' => '0790000001']);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian, 'student_id' => $w['first'], 'relationship_type' => 'father', 'is_primary_contact' => true, 'is_active' => true]);
        $secondary = $this->createGuardian(null, ['name_ar' => 'جدة أحمد', 'primary_phone' => '0790000002']);
        DB::table('guardian_student')->insert(['guardian_id' => $secondary, 'student_id' => $w['first'], 'relationship_type' => 'grandmother', 'is_primary_contact' => false, 'is_active' => true]);
        DB::table('students')->where('id', $w['third'])->update(['deleted_at' => now()]);
        $this->actingAs($this->userWithPermissions(self::ACADEMIC), 'web');

        $rows = $this->csv($this->get("/api/reports/sections/{$w['section']}/roster")->assertOk()->streamedContent());

        $this->assertSame(['Student number', 'Name (ar)', 'Name (en)', 'Gender', 'Birth date', 'Guardian', 'Guardian phone'], $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame(['أحمد', 'ولي أحمد', '0790000001'], [$rows[1][1], $rows[1][5], $rows[1][6]]);
        $this->assertSame(['سارة', '', ''], [$rows[2][1], $rows[2][5], $rows[2][6]]);
        $this->getJson('/api/reports/sections/999999999/roster')->assertNotFound();
    }

    public function test_the_attendance_export_totals_each_student_from_either_source(): void
    {
        $w = $this->world();
        foreach ([['2026-09-08', 'present'], ['2026-09-09', 'absent'], ['2026-09-10', 'late'], ['2026-09-11', 'present']] as [$date, $status]) {
            $this->daily($w, $w['first'], $date, $status);
        }
        $this->daily($w, $w['second'], '2026-09-08', 'excused');
        $this->daily($w, $w['second'], '2026-10-20', 'present');
        $this->actingAs($this->userWithPermissions(self::ACADEMIC), 'web');

        $rows = $this->csv($this->get('/api/reports/attendance?from=2026-09-01&to=2026-09-30')->assertOk()->streamedContent());
        $this->assertSame(['Student number', 'Name (ar)', 'Present', 'Absent', 'Late', 'Excused', 'Total', 'Attendance rate %'], $rows[0]);
        $this->assertSame(['أحمد', '2', '1', '1', '0', '4', '75.00'], [$rows[1][1], ...array_slice($rows[1], 2)]);
        $this->assertSame(['سارة', '0', '0', '0', '1', '1', '0.00'], [$rows[2][1], ...array_slice($rows[2], 2)]);
        $this->assertCount(3, $rows);

        $this->assertCount(1, $this->csv($this->get("/api/reports/attendance?from=2026-09-01&to=2026-09-30&class_section_id={$w['otherSection']}")->streamedContent()));
        $this->assertCount(3, $this->csv($this->get("/api/reports/attendance?from=2026-09-01&to=2026-09-30&class_section_id={$w['section']}")->streamedContent()));
        $lesson = $this->csv($this->get('/api/reports/attendance?from=2026-09-01&to=2026-09-30&source=lesson')->streamedContent());
        $this->assertCount(1, $lesson);

        foreach (['', 'from=2026-09-01', 'to=2026-09-30', 'from=2026-09-30&to=2026-09-01', 'from=2025-01-01&to=2026-09-30', 'from=2026-09-01&to=2026-09-30&source=weekly'] as $query) {
            $this->getJson("/api/reports/attendance?$query")->assertUnprocessable();
        }
    }

    public function test_the_result_export_has_a_column_per_subject_and_only_published_results(): void
    {
        $w = $this->world();
        $math = $this->createSubject(['name_ar' => 'رياضيات']);
        $arabic = $this->createSubject(['name_ar' => 'عربي']);
        $scale = DB::table('grading_scales')->insertGetId(['code' => 'R'.random_int(1, 99999), 'name_ar' => 'سلم']);
        $publication = (int) DB::table('result_publications')->insertGetId([
            'academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'class_section_id' => $w['section'], 'kind' => 'term', 'version' => 1, 'status' => 'published',
            'grading_scale_id' => $scale, 'scale_snapshot' => json_encode(['id' => $scale]), 'pass_percentage' => '50.00', 'students_count' => 2, 'published_by_user_id' => $this->createUser(),
        ]);
        foreach ([[$w['second'], '90.00', 'A', 1, ['85.50', '94.50']], [$w['first'], '40.00', 'F', 2, ['30.00', '50.00']]] as [$student, $average, $letter, $rank, [$mathScore, $arabicScore]]) {
            DB::table('result_student_totals')->insert([
                'result_publication_id' => $publication, 'student_id' => $student, 'student_enrollment_id' => DB::table('student_enrollments')->where('student_id', $student)->value('id'),
                'average_percentage' => $average, 'letter' => $letter, 'passed' => $rank === 1, 'rank' => $rank, 'subjects_count' => 2,
            ]);
            foreach ([[$math, $mathScore], [$arabic, $arabicScore]] as [$subject, $score]) {
                DB::table('result_subject_scores')->insert(['result_publication_id' => $publication, 'student_id' => $student, 'subject_id' => $subject, 'percentage' => $score, 'letter' => $letter, 'passed' => $rank === 1, 'breakdown' => '{}']);
            }
        }
        $this->actingAs($this->userWithPermissions(self::ACADEMIC), 'web');

        $rows = $this->csv($this->get("/api/reports/results?result_publication_id=$publication")->assertOk()->streamedContent());

        $this->assertSame(['Rank', 'Student number', 'Name (ar)', 'Average %', 'Grade', 'Passed', 'رياضيات', 'عربي'], $rows[0]);
        $this->assertSame(['1', 'سارة', '90.0000', 'A', 'yes', '85.5000', '94.5000'], [$rows[1][0], ...array_slice($rows[1], 2)]);
        $this->assertSame(['2', 'أحمد', '40.0000', 'F', 'no', '30.0000', '50.0000'], [$rows[2][0], ...array_slice($rows[2], 2)]);

        $this->getJson('/api/reports/results')->assertUnprocessable();
        $this->getJson('/api/reports/results?result_publication_id=999999999')->assertNotFound();
        DB::table('result_publications')->where('id', $publication)->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by_user_id' => $this->createUser(), 'revoke_reason' => 'x']);
        $this->getJson("/api/reports/results?result_publication_id=$publication")->assertNotFound();
    }

    public function test_the_finance_exports_match_the_ledger(): void
    {
        $f = $this->financeWorld();
        $this->actingAs($this->userWithPermissions(self::FINANCE, 'finance.invoices.manage', 'finance.payments.manage', 'finance.refunds.manage'), 'web');
        $path = "/api/finance/years/{$f['year']}/invoices/generate";
        $this->postJson($path, ['student_id' => $f['first'], 'fee_period' => 'term-1', 'due_date' => '2027-01-15'])->assertCreated();
        $this->postJson($path, ['student_id' => $f['first'], 'fee_period' => 'term-2', 'due_date' => '2027-03-15'])->assertCreated();
        $this->postJson($path, ['student_id' => $f['second'], 'fee_period' => 'term-1', 'due_date' => '2027-01-15'])->assertCreated();
        $payment = $this->postJson('/api/finance/payments', ['student_id' => $f['first'], 'amount' => '1500.00', 'method' => 'cash', 'paid_on' => '2026-10-05', 'payer_name' => '=cmd|x'])
            ->assertCreated()->json('data.id');
        $overpayment = $this->postJson('/api/finance/payments', ['student_id' => $f['second'], 'amount' => '3000.00', 'method' => 'card', 'paid_on' => '2026-11-01'])->assertCreated()->json('data.id');
        $this->postJson("/api/finance/payments/$overpayment/refunds", ['amount' => '100.00', 'reason' => 'Overpayment returned'])->assertCreated();

        $invoices = $this->csv($this->get('/api/reports/invoices')->assertOk()->streamedContent());
        $this->assertCount(4, $invoices);
        $this->assertSame(['Invoice', 'Student number', 'Name (ar)', 'Academic year', 'Period', 'Status', 'Currency', 'Subtotal', 'Discount', 'Total', 'Paid', 'Due', 'Issued on', 'Due on'], $invoices[0]);
        $this->assertSame(['1150.50', '1150.50', '0.00'], [$invoices[1][9], $invoices[1][10], $invoices[1][11]]);
        $this->assertSame(['1150.50', '349.50', '801.00'], [$invoices[2][9], $invoices[2][10], $invoices[2][11]]);
        $this->assertCount(3, $this->csv($this->get('/api/reports/invoices?payment_status=paid')->streamedContent()));
        $this->assertCount(2, $this->csv($this->get('/api/reports/invoices?payment_status=partial')->streamedContent()));
        $this->assertCount(1, $this->csv($this->get('/api/reports/invoices?payment_status=unpaid')->streamedContent()));
        $this->assertCount(3, $this->csv($this->get("/api/reports/invoices?student_id={$f['first']}")->streamedContent()));

        $payments = $this->csv($this->get('/api/reports/payments')->assertOk()->streamedContent());
        $this->assertCount(3, $payments);
        $this->assertSame(['1500.00', '1500.00', '0.00'], [$payments[1][4], $payments[1][9], $payments[1][10]]);
        $this->assertSame(['3000.00', '1150.50', '100.00'], [$payments[2][4], $payments[2][9], $payments[2][10]]);
        $this->assertSame("'=cmd|x", $payments[1][8]);
        $this->assertCount(2, $this->csv($this->get('/api/reports/payments?from=2026-10-20')->streamedContent()));
        $this->assertCount(2, $this->csv($this->get('/api/reports/payments?method=card')->streamedContent()));
        $this->assertCount(2, $this->csv($this->get('/api/reports/payments?to=2026-10-31')->streamedContent()));

        $balances = $this->csv($this->get('/api/reports/balances')->assertOk()->streamedContent());
        $this->assertCount(3, $balances);
        foreach ([$f['first'] => 1, $f['second'] => 2] as $student => $row) {
            $account = app(StudentAccount::class)->balance($student);
            $this->assertSame([$account['balance'], $account['outstanding'], $account['unapplied_credit']], array_slice($balances[$row], 3), "student $student");
        }
        $this->assertSame('أحمد', $balances[1][1]);
        $this->assertCount(2, $this->csv($this->get('/api/reports/balances?position=owing')->streamedContent()));
        $this->assertCount(2, $this->csv($this->get('/api/reports/balances?position=credit')->streamedContent()));
        $this->assertSame('xlsx', pathinfo($this->get('/api/reports/balances?format=xlsx')->headers->get('Content-Disposition'), PATHINFO_EXTENSION));
    }

    public function test_every_export_is_recorded_in_the_audit_log(): void
    {
        $w = $this->world();
        $user = $this->userWithPermissions(self::ACADEMIC);
        $this->actingAs($user, 'web');

        $this->get("/api/reports/enrollments?class_section_id={$w['section']}&format=xlsx")->streamedContent();

        $entry = DB::table('audit_logs')->where('action', 'report.exported')->sole();
        $this->assertSame('enrollments', $entry->auditable_id);
        $this->assertSame($user->id, (int) $entry->actor_user_id);
        $this->assertSame('GET api/reports/enrollments', $entry->request);
        $this->assertSame(['format' => 'xlsx', 'filters' => ['class_section_id' => (string) $w['section']]], json_decode($entry->new_values, true));
    }

    public function test_the_dashboard_shows_each_user_only_the_sections_they_may_read(): void
    {
        $w = $this->world();
        $this->daily($w, $w['first'], now()->toDateString(), 'present');
        $this->daily($w, $w['second'], now()->toDateString(), 'absent');
        $this->getJson('/api/dashboard')->assertUnauthorized();

        $plain = $this->userWithPermissions();
        $this->actingAs($plain, 'web');
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.academic_year.name', 'عام الاختبار')
            ->assertJsonPath('data.sections.me', ['unread_notifications' => 0, 'unread_announcements' => 0])->assertJsonCount(1, 'data.sections');

        $this->actingAs($this->userWithPermissions('academic.students.view', 'academic.teachers.view', 'academic.staff.view', 'academic.enrollments.view', 'academic.daily_attendance.view', 'academic.results.view'), 'web');
        $response = $this->getJson('/api/dashboard')->assertOk();
        $this->assertSame(['students_active' => 5, 'teachers_active' => 1, 'staff_active' => 0], $response->json('data.sections.people'));
        $this->assertSame(['active_enrollments' => 3, 'active_sections' => 2], $response->json('data.sections.enrollment'));
        $this->assertSame([now()->toDateString(), 'daily', 1, 1, 0, 0, 2, '50.00'], array_values($response->json('data.sections.attendance')));
        $this->assertSame(['active_sections' => 2, 'sections_with_term_results' => 0, 'sections_with_final_results' => 0, 'term_publications' => 0, 'final_publications' => 0], $response->json('data.sections.results'));
        $response->assertJsonMissingPath('data.sections.finance');
    }

    public function test_the_dashboard_finance_section_reports_collections_and_receivables(): void
    {
        $f = $this->financeWorld();
        $this->actingAs($this->userWithPermissions('finance.accounts.view', 'finance.invoices.manage', 'finance.payments.manage'), 'web');
        $this->postJson("/api/finance/years/{$f['year']}/invoices/generate", ['student_id' => $f['first'], 'fee_period' => 'term-1', 'issue_date' => '2020-01-01', 'due_date' => '2020-02-01'])->assertCreated();
        $this->postJson("/api/finance/years/{$f['year']}/invoices/generate", ['student_id' => $f['second'], 'fee_period' => 'term-1', 'due_date' => '2099-01-01'])->assertCreated();
        $this->postJson('/api/finance/payments', ['student_id' => $f['first'], 'amount' => '1000.00', 'method' => 'cash'])->assertCreated();
        $this->postJson('/api/finance/payments', ['student_id' => $f['third'], 'amount' => '75.25', 'method' => 'cash'])->assertCreated();

        $finance = $this->getJson('/api/dashboard')->assertOk()->json('data.sections.finance');

        $this->assertSame([
            'currency_code' => 'USD', 'invoiced' => '2301.00', 'collected' => '1000.00', 'receivable' => '1301.00', 'overdue' => '150.50', 'unapplied_credit' => '75.25',
        ], $finance);
    }

    public function test_the_dashboard_counts_the_users_unread_notifications_and_announcements(): void
    {
        $user = $this->userWithPermissions();
        $author = $this->createUser();
        foreach (['one', 'two', 'three'] as $title) {
            DB::table('announcements')->insert(['title' => $title, 'body' => 'نص', 'audience' => 'school', 'created_by_user_id' => $author]);
        }
        DB::table('announcement_reads')->insert(['announcement_id' => DB::table('announcements')->where('title', 'one')->value('id'), 'user_id' => $user->id]);
        $user->notify(new AbsenceAlert(1, 'أ', '2026-09-01'));
        $user->notify(new AbsenceAlert(1, 'أ', '2026-09-02'));
        $this->actingAs($user, 'web');

        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.sections.me', ['unread_notifications' => 2, 'unread_announcements' => 2]);
        $this->getJson('/api/dashboard?x=1')->assertUnprocessable();
    }

    /**
     * @return list<list<string>>
     */
    private function csv(string $content): array
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, preg_replace('/\A\xEF\xBB\xBF/', '', $content));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = array_map(fn (?string $cell): string => (string) $cell, $row);
        }
        fclose($stream);

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function xlsx(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'rpt').'.xlsx';
        file_put_contents($path, $content);
        $reader = new XlsxReader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn (mixed $cell): string => (string) $cell, $row->toArray());
            }
        }
        $reader->close();
        unlink($path);

        return $rows;
    }

    private function daily(array $w, int $student, string $date, string $status): void
    {
        DB::table('daily_attendance_records')->insert([
            'academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'class_section_id' => $w['section'],
            'student_enrollment_id' => DB::table('student_enrollments')->where('student_id', $student)->where('academic_year_id', $w['year'])->value('id'),
            'student_id' => $student, 'attendance_date' => $date, 'status' => $status, 'recorded_by_user_id' => $this->createUser(),
        ]);
    }

    /**
     * A current year with two sections: three enrolled students in the first, two in the second (one repeated),
     * and a previous year holding one enrollment.
     *
     * @return array<string, int>
     */
    private function world(): array
    {
        $year = $this->createAcademicYear(['name' => 'عام الاختبار', 'is_current' => true]);
        $otherYear = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $stage = $this->createEducationalStage(['code' => 'primary']);
        $grade = $this->createGradeLevel($stage, ['code' => 'G1', 'level_order' => 1]);
        $section = $this->createClassSection($year, $grade, ['section_code' => 'A']);
        $otherSection = $this->createClassSection($year, $grade, ['section_code' => 'B']);
        $this->createTeacher();
        $first = $this->createStudent(null, ['name_ar' => 'أحمد', 'name_en' => 'Ahmad']);
        $second = $this->createStudent(null, ['name_ar' => 'سارة', 'name_en' => 'Sara', 'gender' => 'female']);
        $third = $this->createStudent(null, ['name_ar' => 'ياسر', 'name_en' => 'Yasser']);
        foreach ([$first, $second, $third] as $student) {
            $this->createEnrollment($student, $year, $grade, $section);
        }
        $this->createEnrollment($this->createStudent(), $year, $grade, $otherSection, ['status' => 'withdrawn', 'end_date' => '2026-10-01']);
        $this->createEnrollment($this->createStudent(), $year, $grade, $otherSection, ['status' => 'withdrawn', 'end_date' => '2026-10-01']);
        $this->createEnrollment($first, $otherYear, $grade, $this->createClassSection($otherYear, $grade));

        return compact('year', 'otherYear', 'term', 'grade', 'section', 'otherSection', 'first', 'second', 'third');
    }

    /** @return array<string, int> */
    private function financeWorld(): array
    {
        DB::table('school_profile')->updateOrInsert(['id' => 1], ['name' => 'Test School', 'currency_code' => 'USD']);
        $w = $this->world();
        foreach (['tuition' => '1000.00', 'books' => '150.50'] as $code => $amount) {
            $category = DB::table('fee_categories')->insertGetId(['code' => $code.random_int(1, 99999), 'name_ar' => $code]);
            DB::table('fee_structures')->insert(['academic_year_id' => $w['year'], 'grade_level_id' => $w['grade'], 'fee_category_id' => $category, 'amount' => $amount]);
        }

        return $w;
    }
}
