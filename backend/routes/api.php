<?php

declare(strict_types=1);

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\ExamAttemptController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\HomeworkController;
use App\Http\Controllers\HomeworkSubmissionController;
use App\Http\Controllers\InstituteProfileController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\QuestionBankController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\StudentAccountController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TimetableController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\BoundLockWaits;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Announcement;
use App\Models\BankQuestion;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\Exam;
use App\Models\Group;
use App\Models\HomeworkAssignment;
use App\Models\InstituteProfile;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
| Every route here is prefixed with /api and runs in the web middleware group: the SPA authenticates with the session
| cookie and sends the XSRF-TOKEN cookie back in the X-XSRF-TOKEN header on every write.
|
| Authorization is declared per route with ->can(), which runs the model's policy before the request body is
| validated. A missing permission answers 403; a record outside the caller's scope answers 404.
*/

// Path identifiers are positive integers that fit a bigint. Anything else is a 404 before the database is asked.
Route::patterns(array_fill_keys([
    'course', 'group', 'teacher', 'student', 'enrollment', 'user', 'material', 'assignment', 'submission', 'session',
    'record', 'exam', 'mark', 'conversation', 'message', 'invoice', 'payment', 'notification', 'attempt', 'attachment', 'question', 'announcement',
], '[1-9][0-9]{0,17}'));

Route::prefix('auth')->group(function (): void {
    // Called once before the first write. The response carries the XSRF-TOKEN cookie.
    Route::get('csrf-cookie', fn () => response()->noContent())->middleware('throttle:api');
    Route::post('login', [AuthenticationController::class, 'login']);
    Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:password-reset');
    Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:password-reset');
    Route::post('logout', [AuthenticationController::class, 'logout'])->middleware('auth:web');
});

Route::middleware(['auth:web', EnsureUserIsActive::class, 'throttle:api', BoundLockWaits::class])->group(function (): void {
    Route::get('auth/me', [AuthenticationController::class, 'me']);
    Route::patch('auth/password', [PasswordController::class, 'change'])->middleware('throttle:password-change');

    Route::get('dashboard', [DashboardController::class, 'show']);

    // Courses and groups
    Route::get('courses', [CourseController::class, 'index'])->can('viewAny', Course::class);
    Route::post('courses', [CourseController::class, 'store'])->can('create', Course::class);
    Route::get('courses/{course}', [CourseController::class, 'show'])->can('view', 'course');
    Route::patch('courses/{course}', [CourseController::class, 'update'])->can('update', 'course');
    Route::delete('courses/{course}', [CourseController::class, 'destroy'])->can('delete', 'course');

    Route::get('groups', [GroupController::class, 'index'])->can('viewAny', Group::class);
    Route::post('groups', [GroupController::class, 'store'])->can('create', Group::class);
    Route::get('groups/{group}', [GroupController::class, 'show'])->can('view', 'group');
    Route::patch('groups/{group}', [GroupController::class, 'update'])->can('update', 'group');
    Route::delete('groups/{group}', [GroupController::class, 'destroy'])->can('delete', 'group');

    // People and enrollments
    Route::get('teachers', [TeacherController::class, 'index'])->can('viewAny', Teacher::class);
    Route::post('teachers', [TeacherController::class, 'store'])->can('create', Teacher::class);
    Route::get('teachers/{teacher}', [TeacherController::class, 'show'])->can('view', 'teacher');
    Route::patch('teachers/{teacher}', [TeacherController::class, 'update'])->can('update', 'teacher');

    Route::get('students', [StudentController::class, 'index'])->can('viewAny', Student::class);
    Route::post('students', [StudentController::class, 'store'])->can('create', Student::class);
    Route::get('students/{student}', [StudentController::class, 'show'])->can('view', 'student');
    Route::patch('students/{student}', [StudentController::class, 'update'])->can('update', 'student');
    Route::post('students/{student}/archive', [StudentController::class, 'archive'])->can('archive', 'student');

    Route::get('groups/{group}/enrollments', [EnrollmentController::class, 'index'])->can('viewEnrollments', 'group');
    Route::post('groups/{group}/enrollments', [EnrollmentController::class, 'store'])->can('enroll', 'group');
    Route::patch('enrollments/{enrollment}', [EnrollmentController::class, 'update'])->can('update', 'enrollment');

    // Lecture materials
    Route::get('groups/{group}/materials', [MaterialController::class, 'index'])->can('viewMaterials', 'group');
    Route::post('groups/{group}/materials', [MaterialController::class, 'store'])->can('manageMaterials', 'group');
    Route::patch('materials/{material}', [MaterialController::class, 'update'])->can('update', 'material');
    Route::delete('materials/{material}', [MaterialController::class, 'destroy'])->can('delete', 'material');
    Route::get('materials/{material}/download', [MaterialController::class, 'download'])->can('download', 'material');

    // Homework
    Route::get('groups/{group}/homework', [HomeworkController::class, 'index'])->can('viewHomework', 'group');
    Route::post('groups/{group}/homework', [HomeworkController::class, 'store'])->can('manageHomework', 'group');
    Route::get('homework/{assignment}', [HomeworkController::class, 'show'])->can('view', 'assignment');
    Route::patch('homework/{assignment}', [HomeworkController::class, 'update'])->can('update', 'assignment');
    Route::delete('homework/{assignment}', [HomeworkController::class, 'destroy'])->can('delete', 'assignment');
    Route::post('homework/{assignment}/attachments', [HomeworkController::class, 'addAttachments'])->can('manage', 'assignment');
    Route::post('homework/{assignment}/publish', [HomeworkController::class, 'publish'])->can('manage', 'assignment');
    Route::get('homework/{assignment}/submissions', [HomeworkController::class, 'submissions'])->can('viewSubmissions', 'assignment');
    Route::get('homework/{assignment}/submission', [HomeworkSubmissionController::class, 'show'])->can('viewOwnSubmission', 'assignment');
    Route::put('homework/{assignment}/submission', [HomeworkSubmissionController::class, 'upsert'])->can('submit', 'assignment');
    Route::post('submissions/{submission}/grade', [HomeworkSubmissionController::class, 'grade'])->can('grade', 'submission');
    Route::get('me/homework', [HomeworkController::class, 'mine'])->can('viewOwnList', HomeworkAssignment::class);
    Route::get('teacher/homework/pending', [HomeworkController::class, 'gradingQueue'])->can('viewGradingQueue', HomeworkAssignment::class);

    // Sessions and attendance
    Route::get('groups/{group}/sessions', [AttendanceController::class, 'sessions'])->can('viewSessions', 'group');
    Route::post('groups/{group}/sessions', [AttendanceController::class, 'storeSession'])->can('manageAttendance', 'group');
    Route::get('sessions/{session}', [AttendanceController::class, 'show'])->can('view', 'session');
    Route::post('sessions/{session}/attendance', [AttendanceController::class, 'record'])->can('record', 'session');
    Route::patch('attendance/{record}', [AttendanceController::class, 'correct'])->can('update', 'record');
    Route::get('attendance/{record}/corrections', [AttendanceController::class, 'corrections'])->can('viewCorrections', 'record');

    // Exams and marks
    Route::get('groups/{group}/exams', [ExamController::class, 'index'])->can('viewExams', 'group');
    Route::post('groups/{group}/exams', [ExamController::class, 'store'])->can('manageExams', 'group');
    Route::get('exams/{exam}', [ExamController::class, 'show'])->can('view', 'exam');
    Route::patch('exams/{exam}', [ExamController::class, 'update'])->can('update', 'exam');
    Route::delete('exams/{exam}', [ExamController::class, 'destroy'])->can('delete', 'exam');
    Route::get('exams/{exam}/marks', [ExamController::class, 'marks'])->can('view', 'exam');
    Route::post('exams/{exam}/marks', [ExamController::class, 'recordMarks'])->can('recordMarks', 'exam');
    Route::patch('marks/{mark}', [ExamController::class, 'correct'])->can('update', 'mark');
    Route::get('marks/{mark}/corrections', [ExamController::class, 'corrections'])->can('viewCorrections', 'mark');
    Route::post('exams/{exam}/publish', [ExamController::class, 'publish'])->can('manage', 'exam');
    Route::post('exams/{exam}/attachments', [ExamController::class, 'addAttachments'])->can('manage', 'exam');
    Route::get('me/exams', [ExamController::class, 'mine'])->can('viewOwnList', Exam::class);

    // Online exams: questions, attempts and grading
    Route::get('exams/{exam}/questions', [ExamController::class, 'questions'])->can('manage', 'exam');
    Route::put('exams/{exam}/questions', [ExamController::class, 'replaceQuestions'])->can('manage', 'exam');
    Route::get('exams/{exam}/attempts', [ExamController::class, 'attempts'])->can('manage', 'exam');
    Route::post('exams/{exam}/attempt', [ExamAttemptController::class, 'start'])->can('take', 'exam');
    Route::get('exams/{exam}/attempt', [ExamAttemptController::class, 'own'])->can('viewOwnAttempt', 'exam');
    Route::get('attempts/{attempt}', [ExamAttemptController::class, 'show'])->can('view', 'attempt');
    Route::put('attempts/{attempt}/answers', [ExamAttemptController::class, 'saveAnswers'])->can('answer', 'attempt');
    Route::post('attempts/{attempt}/files', [ExamAttemptController::class, 'addFiles'])->can('answer', 'attempt');
    Route::post('attempts/{attempt}/submit', [ExamAttemptController::class, 'submit'])->can('answer', 'attempt');
    Route::post('attempts/{attempt}/grade', [ExamAttemptController::class, 'grade'])->can('grade', 'attempt');
    Route::get('teacher/exams/pending', [ExamAttemptController::class, 'gradingQueue'])->can('viewGradingQueue', Exam::class);

    // The question bank of each course
    Route::get('question-bank', [QuestionBankController::class, 'index'])->can('viewAny', BankQuestion::class);
    Route::post('question-bank', [QuestionBankController::class, 'store'])->can('create', BankQuestion::class);
    Route::put('question-bank/{question}', [QuestionBankController::class, 'update'])->can('update', 'question');
    Route::delete('question-bank/{question}', [QuestionBankController::class, 'destroy'])->can('delete', 'question');

    // Announcements to the institute or to a group
    Route::get('announcements', [AnnouncementController::class, 'index'])->can('viewAny', Announcement::class);
    Route::post('announcements', [AnnouncementController::class, 'store'])->can('create', Announcement::class);
    Route::patch('announcements/{announcement}', [AnnouncementController::class, 'update'])->can('update', 'announcement');
    Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->can('delete', 'announcement');

    // The week of the account's groups
    Route::get('timetable', [TimetableController::class, 'week'])->can('viewAny', Group::class);

    // Reports: transcripts, group spreadsheets and completion certificates
    Route::get('students/{student}/transcript', [ReportController::class, 'transcript'])->can('view', 'student');
    Route::get('groups/{group}/reports/attendance', [ReportController::class, 'attendance'])->can('viewReports', 'group');
    Route::get('groups/{group}/reports/grades', [ReportController::class, 'grades'])->can('viewReports', 'group');
    Route::get('enrollments/{enrollment}/certificate', [ReportController::class, 'certificate'])->can('viewCertificate', 'enrollment');

    // Files of homework, submissions, exam papers and exam attempts
    Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])->can('download', 'attachment');
    Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->can('delete', 'attachment');

    // Chat
    Route::get('conversations', [ConversationController::class, 'index'])->can('viewAny', Conversation::class);
    Route::get('conversations/contacts', [ConversationController::class, 'contacts'])->can('createDirect', Conversation::class);
    Route::post('conversations/direct', [ConversationController::class, 'openDirect'])->can('createDirect', Conversation::class);
    Route::get('conversations/{conversation}/messages', [ConversationController::class, 'messages'])->can('view', 'conversation');
    Route::post('conversations/{conversation}/messages', [ConversationController::class, 'send'])->can('view', 'conversation')->middleware('throttle:chat');
    Route::post('conversations/{conversation}/read', [ConversationController::class, 'read'])->can('view', 'conversation');
    Route::delete('messages/{message}', [ConversationController::class, 'destroyMessage'])->can('delete', 'message');

    // Finance
    Route::get('invoices', [InvoiceController::class, 'index'])->can('viewAny', Invoice::class);
    Route::post('invoices', [InvoiceController::class, 'store'])->can('create', Invoice::class);
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->can('view', 'invoice');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->can('void', 'invoice');
    Route::get('payments', [PaymentController::class, 'index'])->can('viewAny', Payment::class);
    Route::post('payments', [PaymentController::class, 'store'])->can('create', Payment::class);
    Route::post('payments/{payment}/allocate', [PaymentController::class, 'allocate'])->can('update', 'payment');
    Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])->can('update', 'payment');
    Route::get('students/{student}/statement', [StudentAccountController::class, 'statement'])->can('viewStatement', 'student');
    Route::get('me/finance', [StudentAccountController::class, 'mine'])->can('viewOwnAccount', Invoice::class);

    // Notifications
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->can('update', 'notification');

    // Institute settings and administration
    Route::get('settings/profile', [InstituteProfileController::class, 'show']);
    Route::get('settings/profile/logo', [InstituteProfileController::class, 'logo']);
    Route::put('settings/profile', [InstituteProfileController::class, 'update'])->can('update', InstituteProfile::class);
    Route::post('settings/profile/logo', [InstituteProfileController::class, 'uploadLogo'])->can('update', InstituteProfile::class);

    Route::get('admin/users', [UserController::class, 'index'])->can('viewAny', User::class);
    Route::post('admin/users', [UserController::class, 'store'])->can('create', User::class);
    Route::patch('admin/users/{user}', [UserController::class, 'update'])->can('update', 'user');
    Route::get('admin/roles', [RoleController::class, 'index'])->can('viewAny', User::class);
});
