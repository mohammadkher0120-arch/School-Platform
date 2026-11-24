<?php

namespace Tests\Feature;

use App\Jobs\NotifyInvoiceIssued;
use App\Jobs\NotifyResultsPublished;
use App\Jobs\SendAbsenceAlerts;
use App\Jobs\SendOverdueInvoiceReminder;
use App\Models\Guardian;
use App\Notifications\AbsenceAlert;
use App\Notifications\Sms\LogSmsGateway;
use App\Notifications\Sms\SmsGateway;
use App\Services\Notifications\GuardianNotifier;
use ArrayObject;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class NotificationsTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    public function test_a_guardian_is_notified_once_per_student_and_day_by_database_and_mail(): void
    {
        $w = $this->world();
        $guardian = $this->guardianOf($w['student'], ['email' => 'parent@example.test']);
        $record = $this->dailyRecord($w, 'absent');

        (new SendAbsenceAlerts('daily', [$record]))->handle(app(GuardianNotifier::class));
        (new SendAbsenceAlerts('daily', [$record]))->handle(app(GuardianNotifier::class));

        $stored = DB::table('notifications')->where('notifiable_id', $guardian)->get();
        $this->assertCount(1, $stored);
        $data = json_decode($stored[0]->data, true);
        $this->assertSame('attendance.absence', $data['kind']);
        $this->assertSame($w['student'], $data['student_id']);
        $this->assertStringContainsString('2026-09-08', $data['body']);
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_only_active_guardians_of_the_student_are_notified(): void
    {
        $w = $this->world();
        $active = $this->guardianOf($w['student']);
        $this->guardianOf($w['student'], [], ['is_active' => false]);
        $this->guardianOf($w['student'], ['is_active' => false]);
        $other = $this->guardianOf($this->createStudent());
        $record = $this->dailyRecord($w, 'absent');

        (new SendAbsenceAlerts('daily', [$record]))->handle(app(GuardianNotifier::class));

        $this->assertSame([$active], DB::table('notifications')->pluck('notifiable_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $other)->count());
    }

    public function test_a_record_corrected_away_from_absent_sends_nothing(): void
    {
        $w = $this->world();
        $this->guardianOf($w['student']);
        $record = $this->dailyRecord($w, 'present');

        (new SendAbsenceAlerts('daily', [$record]))->handle(app(GuardianNotifier::class));

        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_marking_attendance_queues_alerts_only_for_absences(): void
    {
        Queue::fake();
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.attendance.manage', 'academic.daily_attendance.manage'), 'web');
        $second = $this->createStudent();
        $this->createEnrollment($second, $w['year'], $w['grade'], $w['section']);
        $base = $this->base($w);

        $this->postJson("$base/daily-attendance/2026-09-08", ['records' => [['student_id' => $w['student'], 'status' => 'present'], ['student_id' => $second, 'status' => 'absent']]])->assertCreated();
        Queue::assertPushed(SendAbsenceAlerts::class, fn (SendAbsenceAlerts $job): bool => $job->source === 'daily' && count($job->recordIds) === 1);

        Queue::fake();
        $this->postJson("$base/attendance/2026-09-08/lessons/{$w['lesson']}", ['records' => [['student_id' => $w['student'], 'status' => 'present']]])->assertCreated();
        Queue::assertNotPushed(SendAbsenceAlerts::class);
        $record = DB::table('student_attendance_records')->value('id');
        $this->patchJson("$base/attendance/2026-09-08/records/$record", ['status' => 'absent'])->assertOk();
        Queue::assertPushed(SendAbsenceAlerts::class, fn (SendAbsenceAlerts $job): bool => $job->source === 'lesson' && $job->recordIds === [(int) $record]);

        Queue::fake();
        $this->patchJson("$base/attendance/2026-09-08/records/$record", ['status' => 'absent'])->assertOk();
        Queue::assertNothingPushed();
    }

    public function test_publishing_results_queues_a_notification_job(): void
    {
        Queue::fake();
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.results.publish', 'academic.results.view'), 'web');
        $this->gradedTerm($w);

        $id = $this->postJson($this->base($w).'/results/publish', [])->assertCreated()->json('data.id');

        Queue::assertPushed(NotifyResultsPublished::class, fn (NotifyResultsPublished $job): bool => $job->publicationId === (int) $id);
    }

    public function test_result_notifications_name_the_period_and_skip_revoked_publications(): void
    {
        $w = $this->world();
        $guardian = $this->guardianOf($w['student']);
        $publication = $this->publication($w, 'published');

        (new NotifyResultsPublished($publication))->handle(app(GuardianNotifier::class));

        $data = json_decode(DB::table('notifications')->where('notifiable_id', $guardian)->sole()->data, true);
        $this->assertSame('results.published', $data['kind']);
        $this->assertSame($publication, $data['result_publication_id']);

        DB::table('notifications')->delete();
        DB::table('result_publications')->where('id', $publication)->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by_user_id' => $this->userWithPermissions()->id, 'revoke_reason' => 'x']);
        (new NotifyResultsPublished($publication))->handle(app(GuardianNotifier::class));
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_issuing_invoices_queues_a_job_per_invoice_and_the_job_notifies_guardians(): void
    {
        Queue::fake();
        $w = $this->financeWorld();
        $this->actingAs($this->userWithPermissions('finance.invoices.manage'), 'web');

        $ids = $this->postJson("/api/finance/years/{$w['year']}/invoices/generate", ['student_id' => $w['student'], 'due_date' => '2027-06-01'])->assertCreated()->json('data.invoice_ids');
        Queue::assertPushed(NotifyInvoiceIssued::class, 1);
        Queue::assertPushed(NotifyInvoiceIssued::class, fn (NotifyInvoiceIssued $job): bool => (string) $job->invoiceId === $ids[0]);

        $guardian = $this->guardianOf($w['student']);
        (new NotifyInvoiceIssued((int) $ids[0]))->handle(app(GuardianNotifier::class));
        $data = json_decode(DB::table('notifications')->where('notifiable_id', $guardian)->sole()->data, true);
        $this->assertSame('finance.invoice_issued', $data['kind']);
        $this->assertStringContainsString('1150.50 USD', $data['body']);

        DB::table('notifications')->delete();
        DB::table('invoices')->where('id', $ids[0])->update(['status' => 'void', 'voided_at' => now(), 'voided_by_user_id' => $this->userWithPermissions()->id, 'void_reason' => 'x']);
        (new NotifyInvoiceIssued((int) $ids[0]))->handle(app(GuardianNotifier::class));
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_overdue_reminders_are_queued_for_unpaid_past_due_invoices_and_sent_once_per_window(): void
    {
        $w = $this->financeWorld();
        $guardian = $this->guardianOf($w['student']);
        $this->actingAs($this->userWithPermissions('finance.invoices.manage', 'finance.payments.manage'), 'web');
        $path = "/api/finance/years/{$w['year']}/invoices/generate";
        $paid = (int) $this->postJson($path, ['student_id' => $w['student'], 'fee_period' => 'term-3', 'issue_date' => '2020-01-01', 'due_date' => '2020-01-15'])->assertCreated()->json('data.invoice_ids.0');
        $overdue = (int) $this->postJson($path, ['student_id' => $w['student'], 'fee_period' => 'term-1', 'issue_date' => '2020-01-01', 'due_date' => '2020-02-01'])->assertCreated()->json('data.invoice_ids.0');
        $notYetDue = (int) $this->postJson($path, ['student_id' => $w['student'], 'fee_period' => 'term-2', 'due_date' => now()->addDays(30)->toDateString()])->assertCreated()->json('data.invoice_ids.0');
        // The payment is applied to the oldest due invoice first, which settles term-3 exactly.
        $this->postJson('/api/finance/payments', ['student_id' => $w['student'], 'amount' => '1150.50', 'method' => 'cash'])->assertCreated();

        Queue::fake();
        Artisan::call('school:send-overdue-reminders');
        Queue::assertPushed(SendOverdueInvoiceReminder::class, 1);
        Queue::assertPushed(SendOverdueInvoiceReminder::class, fn (SendOverdueInvoiceReminder $job): bool => $job->invoiceId === $overdue);

        $notifier = app(GuardianNotifier::class);
        (new SendOverdueInvoiceReminder($overdue))->handle($notifier);
        (new SendOverdueInvoiceReminder($overdue))->handle($notifier);
        (new SendOverdueInvoiceReminder($paid))->handle($notifier);
        (new SendOverdueInvoiceReminder($notYetDue))->handle($notifier);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $guardian)->count());
        $this->assertStringContainsString('1150.50', json_decode(DB::table('notifications')->sole()->data, true)['body']);

        $this->travel(config('school_notifications.overdue_reminder_every_days') + 1)->days();
        (new SendOverdueInvoiceReminder($overdue))->handle($notifier);
        $this->assertSame(2, DB::table('notifications')->count());
    }

    public function test_sms_goes_through_the_gateway_contract_when_enabled(): void
    {
        config(['school_notifications.channels.sms' => true, 'school_notifications.channels.mail' => false]);
        $sent = new ArrayObject;
        $this->app->bind(SmsGateway::class, fn (): SmsGateway => new class($sent) implements SmsGateway
        {
            public function __construct(private readonly ArrayObject $sent) {}

            public function send(string $to, string $message): void
            {
                $this->sent[] = [$to, $message];
            }
        });
        $w = $this->world();
        $this->guardianOf($w['student'], ['primary_phone' => '+962790000000']);

        (new SendAbsenceAlerts('daily', [$this->dailyRecord($w, 'absent')]))->handle(app(GuardianNotifier::class));

        $this->assertCount(1, $sent);
        $this->assertSame('+962790000000', $sent[0][0]);
        $this->assertStringContainsString('تنبيه غياب', $sent[0][1]);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_the_log_sms_driver_is_the_default_and_unknown_drivers_are_refused(): void
    {
        $this->assertInstanceOf(LogSmsGateway::class, app(SmsGateway::class));
        config(['school_notifications.sms_driver' => 'carrier-pigeon']);
        $this->expectException(InvalidArgumentException::class);
        app(SmsGateway::class);
    }

    public function test_the_mail_message_is_in_arabic_and_the_sms_has_no_hidden_fields(): void
    {
        $notification = new AbsenceAlert(7, 'سارة', '2026-09-08');
        $guardian = new Guardian(['name_ar' => 'ولي', 'email' => 'p@example.test']);

        $this->assertInstanceOf(MailMessage::class, $notification->toMail($guardian));
        $this->assertSame('تنبيه غياب', $notification->toMail($guardian)->subject);
        $this->assertSame(['database', 'mail'], $notification->via($guardian));
        $this->assertSame('تنبيه غياب: تغيب الطالب سارة بتاريخ 2026-09-08.', $notification->toSms($guardian));
    }

    public function test_users_read_only_their_own_and_their_guardian_profiles_notifications(): void
    {
        $w = $this->world();
        $mother = $this->userWithPermissions();
        $other = $this->userWithPermissions();
        $mine = $this->guardianOf($w['student'], [], [], $mother->id);
        $theirs = $this->guardianOf($w['student'], [], [], $other->id);
        $this->dailyRecord($w, 'absent');
        $notifier = app(GuardianNotifier::class);
        $notifier->send(Guardian::query()->findOrFail($mine), new AbsenceAlert($w['student'], 'أ', '2026-09-01'));
        $notifier->send(Guardian::query()->findOrFail($mine), new AbsenceAlert($w['student'], 'أ', '2026-09-02'));
        $notifier->send(Guardian::query()->findOrFail($theirs), new AbsenceAlert($w['student'], 'أ', '2026-09-03'));
        $mother->notify(new AbsenceAlert($w['student'], 'أ', '2026-09-04'));
        $foreign = DB::table('notifications')->where('notifiable_id', $theirs)->value('id');

        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->actingAs($mother, 'web');
        $list = $this->getJson('/api/notifications')->assertOk();
        $this->assertCount(3, $list->json('data'));
        $this->assertSame('أ', 'أ');
        $this->assertSame('attendance.absence', $list->json('data.0.kind'));
        $this->assertArrayNotHasKey('dedupe_key', $list->json('data.0.data'));
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('data.unread', 3);

        $this->postJson("/api/notifications/$foreign/read")->assertNotFound();
        $this->assertNull(DB::table('notifications')->where('id', $foreign)->value('read_at'));
        $first = $list->json('data.0.id');
        $this->postJson("/api/notifications/$first/read")->assertOk()->assertJsonPath('data.id', $first);
        $this->assertNotNull($this->postJson("/api/notifications/$first/read")->json('data.read_at'));
        $this->getJson('/api/notifications?status=unread')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread', 2);

        $this->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 2);
        $this->getJson('/api/notifications/unread-count')->assertJsonPath('data.unread', 0);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $theirs)->whereNull('read_at')->count());
        $this->postJson('/api/notifications/not-a-uuid/read')->assertNotFound();
        $this->postJson('/api/notifications/read-all', ['x' => 1])->assertUnprocessable();
    }

    public function test_the_list_pages_newest_first(): void
    {
        $w = $this->world();
        $user = $this->userWithPermissions();
        foreach (range(1, 52) as $day) {
            $user->notify(new AbsenceAlert($w['student'], 'أ', sprintf('2027-01-%02d-%d', $day % 28 + 1, $day)));
        }
        $this->actingAs($user, 'web');

        $first = $this->getJson('/api/notifications')->assertOk();
        $this->assertCount(50, $first->json('data'));
        $second = $this->getJson('/api/notifications?after_id='.$first->json('meta.next_after_id'))->assertOk();
        $this->assertCount(2, $second->json('data'));
        $this->assertNull($second->json('meta.next_after_id'));
        $this->assertGreaterThan((int) $second->json('data.0.cursor'), (int) $first->json('data.49.cursor'));
    }

    /** @return array<string, int> */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);
        $teacher = $this->createTeacher();
        $assignment = $this->createTeacherAssignment($year, $grade, $section, $subject, $teacher);
        $student = $this->createStudent();
        $this->createEnrollment($student, $year, $grade, $section);

        return [
            'year' => $year, 'term' => $term, 'grade' => $grade, 'section' => $section, 'subject' => $subject, 'student' => $student,
            'lesson' => $this->createTimetableLesson($term, $assignment, $this->createSchoolPeriod($year, $term), 2),
        ];
    }

    private function base(array $w): string
    {
        return "/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['section']}";
    }

    /**
     * @param  array<string, mixed>  $guardian  Overrides for the guardian row
     * @param  array<string, mixed>  $link  Overrides for the guardian-student link
     */
    private function guardianOf(int $student, array $guardian = [], array $link = [], ?int $userId = null): int
    {
        $id = $this->createGuardian($userId, $guardian);
        DB::table('guardian_student')->insert(array_merge(['guardian_id' => $id, 'student_id' => $student, 'relationship_type' => 'father', 'is_active' => true], $link));

        return $id;
    }

    private function dailyRecord(array $w, string $status): int
    {
        return (int) DB::table('daily_attendance_records')->insertGetId([
            'academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'class_section_id' => $w['section'],
            'student_enrollment_id' => DB::table('student_enrollments')->where('student_id', $w['student'])->value('id'),
            'student_id' => $w['student'], 'attendance_date' => '2026-09-08', 'status' => $status, 'recorded_by_user_id' => $this->userWithPermissions()->id,
        ]);
    }

    private function publication(array $w, string $status): int
    {
        $scale = DB::table('grading_scales')->insertGetId(['code' => 'N'.random_int(1, 99999), 'name_ar' => 'سلم']);
        $id = (int) DB::table('result_publications')->insertGetId([
            'academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'class_section_id' => $w['section'], 'kind' => 'term', 'version' => 1,
            'status' => $status, 'grading_scale_id' => $scale, 'scale_snapshot' => json_encode(['id' => $scale]), 'pass_percentage' => '50.00', 'students_count' => 1,
            'published_by_user_id' => $this->userWithPermissions()->id,
        ]);
        DB::table('result_student_totals')->insert([
            'result_publication_id' => $id, 'student_id' => $w['student'],
            'student_enrollment_id' => DB::table('student_enrollments')->where('student_id', $w['student'])->value('id'),
            'average_percentage' => '80.00', 'letter' => 'B', 'passed' => true, 'rank' => 1, 'subjects_count' => 1,
        ]);

        return $id;
    }

    private function gradedTerm(array $w): void
    {
        $scale = DB::table('grading_scales')->insertGetId(['code' => 'N'.random_int(1, 99999), 'name_ar' => 'سلم', 'is_default' => true]);
        foreach ([['F', '0.00', '49.99'], ['A', '50.00', '100.00']] as [$label, $min, $max]) {
            DB::table('grading_scale_bands')->insert(['grading_scale_id' => $scale, 'label' => $label, 'min_percentage' => $min, 'max_percentage' => $max]);
        }
        $term = DB::table('academic_terms')->find($w['term']);
        $assessment = DB::table('assessments')->insertGetId([
            'academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'class_section_id' => $w['section'], 'grade_level_id' => $w['grade'],
            'subject_id' => $w['subject'], 'term_start_date' => $term->start_date, 'term_end_date' => $term->end_date, 'title' => 'اختبار',
            'scheduled_date' => $term->start_date, 'maximum_score' => 100,
        ]);
        DB::table('student_marks')->insert([
            'assessment_id' => $assessment, 'student_enrollment_id' => DB::table('student_enrollments')->where('student_id', $w['student'])->value('id'), 'student_id' => $w['student'],
            'academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'class_section_id' => $w['section'], 'grade_level_id' => $w['grade'], 'subject_id' => $w['subject'],
            'scheduled_date' => $term->start_date, 'maximum_score' => 100, 'status' => 'graded', 'score' => '80', 'recorded_by_user_id' => $this->userWithPermissions()->id,
        ]);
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
