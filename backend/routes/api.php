<?php

declare(strict_types=1);

use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnrollmentController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\InstituteProfileController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\BoundLockWaits;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Course;
use App\Models\Group;
use App\Models\InstituteProfile;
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
Route::patterns(array_fill_keys(['course', 'group', 'teacher', 'student', 'enrollment', 'user'], '[1-9][0-9]{0,17}'));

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

    // Institute settings and administration
    Route::get('settings/profile', [InstituteProfileController::class, 'show']);
    Route::put('settings/profile', [InstituteProfileController::class, 'update'])->can('update', InstituteProfile::class);
    Route::post('settings/profile/logo', [InstituteProfileController::class, 'uploadLogo'])->can('update', InstituteProfile::class);

    Route::get('admin/users', [UserController::class, 'index'])->can('viewAny', User::class);
    Route::post('admin/users', [UserController::class, 'store'])->can('create', User::class);
    Route::patch('admin/users/{user}', [UserController::class, 'update'])->can('update', 'user');
    Route::get('admin/roles', [RoleController::class, 'index'])->can('viewAny', User::class);
});
