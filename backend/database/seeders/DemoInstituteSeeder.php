<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Weekday;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Role;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Chat\ChatService;
use App\Services\Courses\CourseService;
use App\Services\Enrollments\EnrollmentService;
use App\Services\Exams\ExamService;
use App\Services\Exams\OnlineExamService;
use App\Services\Finance\InvoiceService;
use App\Services\Finance\PaymentService;
use App\Services\Groups\GroupService;
use App\Services\Homework\HomeworkService;
use App\Services\Materials\MaterialService;
use App\Services\People\StudentService;
use App\Services\People\TeacherService;
use App\Services\Rbac\PermissionCatalog;
use App\Services\Settings\InstituteProfileService;
use App\Services\Users\UserAccountService;
use App\Support\InstituteClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A small, realistic institute for local development and demonstrations: three teachers, twelve students, four
 * courses and groups with materials, homework, attendance, marks, invoices, payments and chat.
 *
 * Everything is created through the application services, so the data obeys the same rules as real use. It refuses
 * to run outside the environments in config('institute.demo.environments') and does nothing when the demo
 * administrator already exists.
 */
final class DemoInstituteSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'admin@demo-institute.test';

    private const DOMAIN = '@demo-institute.test';

    public function __construct(
        private readonly PermissionCatalog $catalog,
        private readonly InstituteProfileService $profiles,
        private readonly UserAccountService $accounts,
        private readonly TeacherService $teachers,
        private readonly StudentService $students,
        private readonly CourseService $courses,
        private readonly GroupService $groups,
        private readonly EnrollmentService $enrollments,
        private readonly MaterialService $materials,
        private readonly HomeworkService $homework,
        private readonly AttendanceService $attendance,
        private readonly ExamService $exams,
        private readonly OnlineExamService $onlineExams,
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
        private readonly ChatService $chat,
    ) {}

    public function run(): void
    {
        $environments = (array) config('institute.demo.environments');
        if (! app()->environment($environments)) {
            throw new RuntimeException('DemoInstituteSeeder only runs in: '.implode(', ', $environments).'.');
        }
        $this->catalog->sync();
        if (User::query()->where('email', self::ADMIN_EMAIL)->exists()) {
            $this->command?->info('The demo institute is already seeded. Nothing was changed.');

            return;
        }

        $configured = config('institute.demo.password');
        $password = is_string($configured) && $configured !== '' ? $configured : Str::password(16, symbols: false);

        DB::transaction(fn () => $this->seed($password));

        if ($this->command !== null) {
            $this->command->info('Demo institute seeded. Every demo account uses the same password.');
            $this->command->line('  administrator: '.self::ADMIN_EMAIL);
            $this->command->line('  teachers:      mona'.self::DOMAIN.', khaled'.self::DOMAIN.', sara'.self::DOMAIN);
            $this->command->line('  students:      student1'.self::DOMAIN.' … student8'.self::DOMAIN);
            if ($configured === null || $configured === '') {
                $this->command->warn('  password:      '.$password.'  (generated now; set INSTITUTE_DEMO_PASSWORD to choose it)');
            }
        }
    }

    private function seed(string $password): void
    {
        $today = InstituteClock::today();
        $this->profiles->update([
            'name' => 'معهد الأفق للتدريب', 'phone' => '+962 6 555 0100', 'email' => 'info'.self::DOMAIN,
            'address' => 'عمّان، شارع الجامعة', 'currency_code' => 'JOD',
        ]);
        $admin = $this->accounts->create(['name' => 'هدى الإدارية', 'email' => self::ADMIN_EMAIL, 'password' => $password], [Role::ADMIN]);

        $mona = $this->teacher('منى سالم', 'mona', 'اللغة الإنجليزية', $password);
        $khaled = $this->teacher('خالد يوسف', 'khaled', 'البرمجة', $password);
        $sara = $this->teacher('سارة محمود', 'sara', 'الرياضيات', $password);

        $english = $this->courses->create(['code' => 'ENG-B1', 'name' => 'اللغة الإنجليزية B1', 'description' => 'محادثة وقواعد للمستوى المتوسط.', 'default_price' => '180.00', 'duration_hours' => 48]);
        $python = $this->courses->create(['code' => 'PY-101', 'name' => 'أساسيات بايثون', 'description' => 'البرمجة من الصفر حتى المشاريع الصغيرة.', 'default_price' => '250.00', 'duration_hours' => 40]);
        $algebra = $this->courses->create(['code' => 'MATH-ALG', 'name' => 'الجبر', 'description' => 'تحضير للامتحانات الجامعية.', 'default_price' => '150.00', 'duration_hours' => 30]);
        $design = $this->courses->create(['code' => 'DES-01', 'name' => 'التصميم الجرافيكي', 'description' => 'أساسيات التصميم والأدوات.', 'default_price' => '220.00', 'duration_hours' => 36]);

        $start = $today->subWeeks(3);
        $groups = [
            'english' => $this->group($english->id, $mona, 'إنجليزي B1 — مسائي', 10, $start, ['sun', 'tue', 'thu'], '17:00', '19:00', 'قاعة 1'),
            'python' => $this->group($python->id, $khaled, 'بايثون — صباحي', 8, $start, ['mon', 'wed'], '10:00', '12:00', 'مختبر 2'),
            'algebra' => $this->group($algebra->id, $sara, 'الجبر — السبت', 12, $start, ['sat'], '09:00', '11:00', 'قاعة 3'),
        ];
        $this->group($design->id, $khaled, 'تصميم — الدورة القادمة', 10, $today->addMonth(), ['sun', 'wed'], '18:00', '20:00', 'مختبر 1', 'planned');

        $names = ['أحمد علي', 'سارة خالد', 'ياسر محمد', 'لينا يوسف', 'عمر حسن', 'رنا إبراهيم', 'زيد سمير', 'هبة ناصر', 'كريم عادل', 'نور فؤاد', 'مالك جميل', 'دانة وليد'];
        $students = [];
        foreach ($names as $index => $name) {
            $number = $index + 1;
            $students[] = $this->students->create(
                ['student_number' => sprintf('ST-2026-%03d', $number), 'full_name' => $name, 'phone' => '+96279'.str_pad((string) $number, 7, '0', STR_PAD_LEFT), 'guardian_name' => 'وليّ أمر '.$name, 'guardian_phone' => '+96278'.str_pad((string) $number, 7, '0', STR_PAD_LEFT)],
                $number <= 8 ? ['email' => 'student'.$number.self::DOMAIN, 'password' => $password] : null,
            );
        }

        $roster = ['english' => [0, 1, 2, 3, 4, 8], 'python' => [0, 5, 6, 7, 9], 'algebra' => [1, 3, 10, 11]];
        $enrolled = [];
        foreach ($roster as $key => $indexes) {
            foreach ($indexes as $index) {
                $enrolled[$key][] = $this->enrollments->enroll($groups[$key], ['student_id' => $students[$index]->id, 'enrolled_at' => $start->toDateString()]);
            }
        }
        // One student left the algebra group after the first week.
        $enrolled['algebra'][3] = $this->enrollments->update($enrolled['algebra'][3], ['status' => 'withdrawn', 'withdrawn_at' => $start->addWeek()->toDateString()]);

        foreach ($groups as $key => $group) {
            $teacherUser = User::query()->findOrFail(Teacher::query()->whereKey($group->teacher_id)->value('user_id'));
            $this->learning($group, $teacherUser, $today);
        }
        $this->finance($admin, $enrolled, $today);
        $this->conversations($groups['english'], $mona, $students[0]);
    }

    private function teacher(string $name, string $login, string $specialization, string $password): Teacher
    {
        return $this->teachers->create(
            ['full_name' => $name, 'phone' => '+962 79 000 '.random_int(1000, 9999), 'specialization' => $specialization],
            ['email' => $login.self::DOMAIN, 'password' => $password],
        );
    }

    /**
     * @param  list<string>  $days
     */
    private function group(int $courseId, Teacher $teacher, string $name, int $capacity, CarbonImmutable $start, array $days, string $from, string $to, string $room, string $status = 'active'): Group
    {
        return $this->groups->create([
            'course_id' => $courseId, 'teacher_id' => $teacher->id, 'name' => $name, 'capacity' => $capacity,
            'start_date' => $start->toDateString(), 'end_date' => $start->addMonths(3)->toDateString(), 'schedule_days' => $days,
            'start_time' => $from, 'end_time' => $to, 'room_name' => $room, 'status' => $status,
        ]);
    }

    /**
     * Materials, homework, three past sessions with attendance and one marked exam for a running group.
     */
    private function learning(Group $group, User $teacher, CarbonImmutable $today): void
    {
        $this->materials->create($group, $teacher, ['type' => 'link', 'title' => 'تسجيل المحاضرة الأولى', 'external_url' => 'https://video.example.test/'.$group->id.'/1', 'sort_order' => 1], null);
        $this->materials->create($group, $teacher, ['type' => 'link', 'title' => 'ملخص الوحدة الأولى', 'external_url' => 'https://docs.example.test/'.$group->id.'/summary', 'sort_order' => 2], null);

        $active = $group->activeEnrollments()->with('student')->get();
        $first = $this->homework->create($group, $teacher, ['title' => 'تمارين الوحدة الأولى', 'description' => 'حلّ التمارين من 1 إلى 10 وأرفق الحل.', 'due_at' => $today->addDays(2)->setTime(23, 59)->toIso8601String(), 'max_score' => '10'], []);
        $this->homework->create($group, $teacher, ['title' => 'مشروع قصير', 'description' => 'جهّز عرضاً من خمس دقائق.', 'due_at' => $today->addWeek()->setTime(23, 59)->toIso8601String(), 'max_score' => '20', 'allow_late' => true], []);
        foreach ($active->take(3) as $position => $enrollment) {
            $submission = $this->homework->submit($first, $enrollment->student, 'حلّي للتمارين المطلوبة.', [], []);
            if ($position === 0) {
                $this->homework->grade($submission, $teacher, '9', 'عمل ممتاز، انتبه لترتيب الخطوات.');
            }
        }
        $this->homework->publish($first);

        $statuses = ['present', 'present', 'late', 'present', 'absent', 'excused'];
        foreach ($this->pastMeetingDays($group, $today, 3) as $day) {
            $session = $this->attendance->createSession($group, $teacher, ['session_date' => $day->toDateString(), 'topic' => 'جلسة '.$day->toDateString()]);
            $this->attendance->record($session, $active->values()->map(fn ($enrollment, int $i): array => [
                'student_id' => $enrollment->student_id, 'status' => $statuses[($i + $day->day) % count($statuses)],
            ])->all());
        }

        $exam = $this->exams->create($group, $teacher, ['title' => 'اختبار قصير 1', 'exam_date' => $today->subWeek()->toDateString(), 'max_score' => '20']);
        $this->exams->recordMarks($exam, $active->values()->map(fn ($enrollment, int $i): array => $i === 1
            ? ['student_id' => $enrollment->student_id, 'is_absent' => true]
            : ['student_id' => $enrollment->student_id, 'score' => (string) (12 + ($i * 3) % 9)])->all());
        $this->exams->publish($exam);

        // An online exam open for a week: choice questions are scored automatically, the written one by the teacher.
        $online = $this->exams->create($group, $teacher, [
            'mode' => 'online', 'title' => 'امتحان إلكتروني — الوحدة الأولى', 'max_score' => '10',
            'opens_at' => $today->subDay()->toIso8601String(), 'closes_at' => $today->addWeek()->toIso8601String(),
            'duration_minutes' => 60, 'instructions' => 'أجب عن جميع الأسئلة. يُسلَّم الامتحان تلقائياً عند انتهاء الوقت.',
        ]);
        $this->onlineExams->replaceQuestions($online, [
            ['kind' => 'single', 'body' => 'اختر الإجابة الصحيحة: 2 + 3 =', 'points' => '3', 'options' => [
                ['body' => '4'], ['body' => '5', 'is_correct' => true], ['body' => '6'],
            ]],
            ['kind' => 'multiple', 'body' => 'اختر كل الأعداد الزوجية:', 'points' => '3', 'options' => [
                ['body' => '2', 'is_correct' => true], ['body' => '3'], ['body' => '8', 'is_correct' => true], ['body' => '9'],
            ]],
            ['kind' => 'text', 'body' => 'اشرح بجملتين ما تعلّمته في الوحدة الأولى.', 'points' => '4'],
        ]);
    }

    /**
     * Invoices for every enrollment, full payments for some students, partial ones for others.
     *
     * @param  array<string, list<Enrollment>>  $enrolled
     */
    private function finance(User $admin, array $enrolled, CarbonImmutable $today): void
    {
        $paid = 0;
        foreach ($enrolled as $enrollments) {
            foreach ($enrollments as $enrollment) {
                if ($enrollment->status->value === 'withdrawn') {
                    continue;
                }
                $invoice = $this->invoices->create($admin, ['enrollment_id' => $enrollment->id, 'due_date' => $today->addDays(10 - $paid)->toDateString()]);
                $share = match ($paid++ % 3) {
                    0 => $invoice->total_amount,
                    1 => '50.00',
                    default => null,
                };
                if ($share !== null) {
                    $this->payments->record($admin, ['student_id' => $enrollment->student_id, 'amount' => $share, 'method' => $paid % 2 === 0 ? 'cash' : 'bank_transfer'], null, true);
                }
            }
        }
    }

    private function conversations(Group $group, Teacher $teacher, Student $student): void
    {
        $room = $this->chat->groupConversation($group->id);
        $teacherUser = User::query()->findOrFail($teacher->user_id);
        $studentUser = User::query()->findOrFail($student->user_id);
        $this->chat->send($room, $teacherUser, 'أهلاً بكم في مجموعة الإنجليزي. ستجدون تسجيل المحاضرة في قسم المحاضرات.');
        $this->chat->send($room, $studentUser, 'شكراً أستاذة، هل التمارين مطلوبة للجلسة القادمة؟');
        $this->chat->send($room, $teacherUser, 'نعم، موعد التسليم بعد يومين.');
        [$direct] = $this->chat->openDirect($teacherUser, $studentUser);
        $this->chat->send($direct, $teacherUser, 'أحمد، أداؤك في الاختبار ممتاز. استمر.');
    }

    /**
     * The last meeting days of the group before today, oldest first.
     *
     * @return list<CarbonImmutable>
     */
    private function pastMeetingDays(Group $group, CarbonImmutable $today, int $count): array
    {
        $days = [];
        for ($day = $today->subDay(); count($days) < $count && $day->greaterThanOrEqualTo($group->start_date); $day = $day->subDay()) {
            if (in_array(Weekday::fromDayOfWeek($day->dayOfWeek)->value, $group->schedule_days, true)) {
                $days[] = $day;
            }
        }

        return array_reverse($days);
    }
}
