<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\NotificationType;
use App\Jobs\DeliverNotifications;
use App\Models\Announcement;
use App\Models\Attachment;
use App\Models\AttendanceRecord;
use App\Models\BankQuestion;
use App\Models\Conversation;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamMark;
use App\Models\GroupMaterial;
use App\Models\GroupSession;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Message;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithInstitute;
use Tests\TestCase;

/**
 * Every protected route, probed by six callers against records of one group (group A):
 *
 * - guest: no session                                  - admin: the institute administrator
 * - teacher_in: teaches group A                        - teacher_out: teaches another group only
 * - student_in: actively enrolled in group A           - student_out: enrolled in another group only
 *
 * "ok" means the caller got past authorization without a server error (any status below 500 except 401, 403 and 404;
 * a 409 or 422 for an incomplete payload is fine). A number is the exact status expected. Each probe runs in its own savepoint, so a successful write
 * never changes what the next probe sees. A route missing from the matrix fails the suite.
 */
final class RoleBoundaryTest extends TestCase
{
    use DatabaseTransactions, InteractsWithInstitute;

    private const PUBLIC_ROUTES = ['GET api/auth/csrf-cookie', 'POST api/auth/login', 'POST api/auth/forgot-password', 'POST api/auth/reset-password'];

    /** @var array<string, User> */
    private array $callers = [];

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->put('boundary/answer.pdf', 'x');

        [$teacherIn, $teacherA] = $this->teacherAccount();
        [$teacherOut, $teacherB] = $this->teacherAccount();
        [$studentIn, $studentA] = $this->studentAccount();
        [$studentOut, $studentB] = $this->studentAccount();
        $admin = $this->admin();
        $groupA = $this->groupOf($teacherA);
        $groupB = $this->groupOf($teacherB);
        $enrollment = $this->enroll($studentA, $groupA);
        $this->enroll($studentB, $groupB);

        $homework = HomeworkAssignment::factory()->create(['group_id' => $groupA->id, 'created_by' => $teacherIn->id]);
        $submission = HomeworkSubmission::factory()->create(['assignment_id' => $homework->id, 'student_id' => $studentA->id]);
        $session = GroupSession::factory()->create(['group_id' => $groupA->id, 'created_by' => $teacherIn->id]);
        $record = AttendanceRecord::query()->create(['session_id' => $session->id, 'student_id' => $studentA->id, 'status' => 'present']);
        $exam = Exam::factory()->create(['group_id' => $groupA->id, 'created_by' => $teacherIn->id]);
        $mark = ExamMark::query()->create(['exam_id' => $exam->id, 'student_id' => $studentA->id, 'score' => '10.00']);
        $onlineExam = Exam::factory()->online()->create(['group_id' => $groupA->id, 'created_by' => $teacherIn->id]);
        $attempt = ExamAttempt::query()->create(['exam_id' => $onlineExam->id, 'student_id' => $studentA->id, 'started_at' => now(), 'deadline_at' => now()->addMinutes(30)]);
        $announcement = Announcement::query()->forceCreate(['group_id' => $groupA->id, 'title' => 'T', 'body' => 'B', 'created_by' => $teacherIn->id]);
        $bankQuestion = BankQuestion::query()->forceCreate(['course_id' => $groupA->course_id, 'created_by' => $teacherIn->id, 'kind' => 'text', 'body' => 'Q', 'points' => '1.00', 'options' => []]);
        $file = Attachment::query()->create(['submission_id' => $submission->id, 'path' => 'boundary/answer.pdf', 'original_name' => 'answer.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1]);
        $room = Conversation::query()->create(['type' => 'group', 'group_id' => $groupA->id]);
        $room->participants()->createMany([['user_id' => $teacherIn->id], ['user_id' => $studentIn->id]]);
        $message = Message::query()->create(['conversation_id' => $room->id, 'sender_id' => $studentIn->id, 'body' => 'Hello']);
        $invoice = DB::transaction(function () use ($studentA, $admin): Invoice {
            $invoice = Invoice::query()->create(['student_id' => $studentA->id, 'total_amount' => '100.00', 'created_by' => $admin->id]);
            InvoiceLine::query()->create(['invoice_id' => $invoice->id, 'description' => 'Course', 'amount' => '100.00']);

            return $invoice;
        });
        $payment = Payment::query()->create(['student_id' => $studentA->id, 'amount' => '40.00', 'method' => 'cash', 'received_by' => $admin->id]);
        (new DeliverNotifications(NotificationType::InvoiceIssued, 'boundary', 'T', 'B', [], studentIds: [$studentA->id]))->handle();

        $this->callers = ['admin' => $admin, 'teacher_in' => $teacherIn, 'teacher_out' => $teacherOut, 'student_in' => $studentIn, 'student_out' => $studentOut];
        $this->ids = [
            'course' => $groupA->course_id, 'group' => $groupA->id, 'teacher' => $teacherA->id, 'student' => $studentA->id,
            'enrollment' => $enrollment->id, 'material' => GroupMaterial::factory()->create(['group_id' => $groupA->id, 'uploaded_by' => $teacherIn->id])->id,
            'assignment' => $homework->id, 'submission' => $submission->id, 'session' => $session->id, 'record' => $record->id,
            'exam' => $exam->id, 'mark' => $mark->id, 'conversation' => $room->id, 'message' => $message->id, 'invoice' => $invoice->id,
            'payment' => $payment->id, 'notification' => (int) UserNotification::query()->where('user_id', $studentIn->id)->value('id'),
            'user' => $teacherIn->id, 'attempt' => $attempt->id, 'attachment' => $file->id, 'question' => $bankQuestion->id, 'announcement' => $announcement->id,
        ];
    }

    /**
     * @return array<string, array<string, int|string>>
     */
    private static function matrix(): array
    {
        $everyone = ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 'ok', 'student_in' => 'ok', 'student_out' => 'ok'];
        $adminOnly = ['admin' => 'ok', 'teacher_in' => 403, 'teacher_out' => 403, 'student_in' => 403, 'student_out' => 403];
        $member = ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 404, 'student_in' => 'ok', 'student_out' => 404];
        $runner = ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 404, 'student_in' => 403, 'student_out' => 403];
        $ownStudent = ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 404, 'student_in' => 'ok', 'student_out' => 404];
        $studentOnly = ['admin' => 403, 'teacher_in' => 403, 'teacher_out' => 403, 'student_in' => 'ok', 'student_out' => 'ok'];
        $ownFinance = ['admin' => 'ok', 'teacher_in' => 403, 'teacher_out' => 403, 'student_in' => 'ok', 'student_out' => 404];
        // The student's own work: only they change it; whoever runs the group may read but not change it.
        $ownWork = ['admin' => 403, 'teacher_in' => 403, 'teacher_out' => 404, 'student_in' => 'ok', 'student_out' => 404];
        $takesExam = ['admin' => 403, 'teacher_in' => 403, 'teacher_out' => 403, 'student_in' => 'ok', 'student_out' => 404];
        $gradingQueue = ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 'ok', 'student_in' => 403, 'student_out' => 403];

        return [
            'GET api/auth/me' => $everyone,
            'PATCH api/auth/password' => $everyone,
            'POST api/auth/logout' => $everyone,
            'GET api/dashboard' => $everyone,
            'GET api/timetable' => $everyone,
            'GET api/announcements' => $everyone,
            'POST api/announcements' => ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 'ok', 'student_in' => 403, 'student_out' => 403],
            'PATCH api/announcements/{announcement}' => ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 404, 'student_in' => 403, 'student_out' => 404],
            'DELETE api/announcements/{announcement}' => ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 404, 'student_in' => 403, 'student_out' => 404],

            'GET api/courses' => $everyone,
            'POST api/courses' => $adminOnly,
            'GET api/courses/{course}' => $everyone,
            'PATCH api/courses/{course}' => $adminOnly,
            'DELETE api/courses/{course}' => $adminOnly,
            'GET api/groups' => $everyone,
            'POST api/groups' => $adminOnly,
            'GET api/groups/{group}' => $member,
            'PATCH api/groups/{group}' => $adminOnly,
            'DELETE api/groups/{group}' => $adminOnly,

            'GET api/teachers' => $adminOnly,
            'POST api/teachers' => $adminOnly,
            'GET api/teachers/{teacher}' => $adminOnly,
            'PATCH api/teachers/{teacher}' => $adminOnly,
            'GET api/students' => ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 'ok', 'student_in' => 403, 'student_out' => 403],
            'POST api/students' => $adminOnly,
            'GET api/students/{student}' => ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 404, 'student_in' => 'ok', 'student_out' => 403],
            'PATCH api/students/{student}' => $adminOnly,
            'POST api/students/{student}/archive' => $adminOnly,
            'GET api/groups/{group}/enrollments' => $runner,
            'POST api/groups/{group}/enrollments' => $adminOnly,
            'PATCH api/enrollments/{enrollment}' => $adminOnly,
            'GET api/students/{student}/transcript' => ['admin' => 'ok', 'teacher_in' => 'ok', 'teacher_out' => 404, 'student_in' => 'ok', 'student_out' => 403],
            'GET api/groups/{group}/reports/attendance' => $runner,
            'GET api/groups/{group}/reports/grades' => $runner,
            'GET api/enrollments/{enrollment}/certificate' => $ownStudent,

            'GET api/groups/{group}/materials' => $member,
            'POST api/groups/{group}/materials' => $runner,
            'PATCH api/materials/{material}' => $runner,
            'DELETE api/materials/{material}' => $runner,
            'GET api/materials/{material}/download' => $member,

            'GET api/groups/{group}/homework' => $member,
            'POST api/groups/{group}/homework' => $runner,
            'GET api/homework/{assignment}' => $member,
            'PATCH api/homework/{assignment}' => $runner,
            'DELETE api/homework/{assignment}' => $runner,
            'POST api/homework/{assignment}/attachments' => $runner,
            'POST api/homework/{assignment}/publish' => $runner,
            'GET api/homework/{assignment}/submissions' => $runner,
            'GET api/homework/{assignment}/submission' => ['admin' => 403, 'teacher_in' => 403, 'teacher_out' => 403, 'student_in' => 'ok', 'student_out' => 404],
            'PUT api/homework/{assignment}/submission' => ['admin' => 403, 'teacher_in' => 403, 'teacher_out' => 403, 'student_in' => 'ok', 'student_out' => 404],
            'POST api/submissions/{submission}/grade' => $runner,
            'GET api/me/homework' => $studentOnly,
            'GET api/teacher/homework/pending' => $gradingQueue,
            'GET api/attachments/{attachment}/download' => $ownStudent,
            'DELETE api/attachments/{attachment}' => $ownWork,

            'GET api/groups/{group}/sessions' => $member,
            'POST api/groups/{group}/sessions' => $runner,
            'GET api/sessions/{session}' => $member,
            'POST api/sessions/{session}/attendance' => $runner,
            'PATCH api/attendance/{record}' => $runner,
            'GET api/attendance/{record}/corrections' => $ownStudent,

            'GET api/groups/{group}/exams' => $member,
            'POST api/groups/{group}/exams' => $runner,
            'GET api/exams/{exam}' => $member,
            'PATCH api/exams/{exam}' => $runner,
            'DELETE api/exams/{exam}' => $runner,
            'GET api/exams/{exam}/marks' => $member,
            'POST api/exams/{exam}/marks' => $runner,
            'PATCH api/marks/{mark}' => $runner,
            'GET api/marks/{mark}/corrections' => $ownStudent,
            'POST api/exams/{exam}/publish' => $runner,
            'POST api/exams/{exam}/attachments' => $runner,
            'GET api/me/exams' => $studentOnly,
            'GET api/exams/{exam}/questions' => $runner,
            'PUT api/exams/{exam}/questions' => $runner,
            'GET api/exams/{exam}/attempts' => $runner,
            'POST api/exams/{exam}/attempt' => $takesExam,
            'GET api/exams/{exam}/attempt' => $takesExam,
            'GET api/attempts/{attempt}' => $ownStudent,
            'PUT api/attempts/{attempt}/answers' => $ownWork,
            'POST api/attempts/{attempt}/files' => $ownWork,
            'POST api/attempts/{attempt}/submit' => $ownWork,
            'POST api/attempts/{attempt}/grade' => $runner,
            'GET api/teacher/exams/pending' => $gradingQueue,
            'GET api/question-bank' => $gradingQueue,
            'POST api/question-bank' => $gradingQueue,
            'PUT api/question-bank/{question}' => $runner,
            'DELETE api/question-bank/{question}' => $runner,

            'GET api/conversations' => $everyone,
            'GET api/conversations/contacts' => $everyone,
            'POST api/conversations/direct' => $everyone,
            'GET api/conversations/{conversation}/messages' => $member,
            'POST api/conversations/{conversation}/messages' => $member,
            'POST api/conversations/{conversation}/read' => $member,
            'DELETE api/messages/{message}' => $member,

            'GET api/invoices' => $adminOnly,
            'POST api/invoices' => $adminOnly,
            'GET api/invoices/{invoice}' => $ownFinance,
            'POST api/invoices/{invoice}/void' => $adminOnly,
            'GET api/payments' => $adminOnly,
            'POST api/payments' => $adminOnly,
            'POST api/payments/{payment}/allocate' => $adminOnly,
            'POST api/payments/{payment}/refund' => $adminOnly,
            'GET api/students/{student}/statement' => $ownFinance,
            'GET api/me/finance' => $studentOnly,

            'GET api/notifications' => $everyone,
            'POST api/notifications/read-all' => $everyone,
            'POST api/notifications/{notification}/read' => ['admin' => 404, 'teacher_in' => 404, 'teacher_out' => 404, 'student_in' => 'ok', 'student_out' => 404],

            'GET api/settings/profile' => $everyone,
            'GET api/settings/profile/logo' => $everyone,
            'PUT api/settings/profile' => $adminOnly,
            'POST api/settings/profile/logo' => $adminOnly,
            'GET api/admin/users' => $adminOnly,
            'POST api/admin/users' => $adminOnly,
            'PATCH api/admin/users/{user}' => $adminOnly,
            'GET api/admin/roles' => $adminOnly,
        ];
    }

    public function test_every_api_route_is_in_the_matrix(): void
    {
        $routes = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))
            ->flatMap(fn (Route $route): array => array_map(fn (string $method): string => $method.' '.$route->uri(), array_diff($route->methods(), ['HEAD'])))
            ->diff(self::PUBLIC_ROUTES)
            ->sort()->values()->all();
        $matrix = array_keys(self::matrix());
        sort($matrix);

        $this->assertSame($routes, $matrix);
    }

    public function test_every_protected_route_requires_a_session(): void
    {
        foreach (array_keys(self::matrix()) as $route) {
            $this->assertSame(401, $this->probe(null, $route), "Guest on {$route}");
        }
    }

    public function test_each_caller_reaches_exactly_what_their_role_and_scope_allow(): void
    {
        $failures = [];
        foreach (self::matrix() as $route => $expectations) {
            foreach ($expectations as $caller => $expected) {
                $status = $this->probe($this->callers[$caller], $route);
                $passed = $expected === 'ok' ? ! in_array($status, [401, 403, 404], true) && $status < 500 : $status === $expected;
                if (! $passed) {
                    $failures[] = "{$caller} on {$route}: expected {$expected}, got {$status}";
                }
            }
        }

        $this->assertSame([], $failures);
    }

    private function probe(?User $caller, string $route): int
    {
        [$method, $uri] = explode(' ', $route, 2);
        $uri = '/'.preg_replace_callback('/\{(\w+)\}/', fn (array $match): string => (string) $this->ids[$match[1]], $uri);

        DB::beginTransaction();
        try {
            $this->app['auth']->forgetGuards();
            if ($caller !== null) {
                $this->actingAs($caller, 'web');
            }

            return $this->json($method, $uri, [])->getStatusCode();
        } finally {
            DB::rollBack();
        }
    }
}
