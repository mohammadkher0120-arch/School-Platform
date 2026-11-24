<?php

use App\Exceptions\DomainConflict;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\StudentEnrollmentController;
use App\Http\Controllers\StudentSectionTransferController;
use App\Http\Middleware\AuthorizeSectionAccess;
use App\Http\Middleware\BoundLockWaits;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RecordAuditContext;
use App\Support\ConstraintConflicts;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$isStudentProfileRequest = static fn (Request $request): bool => $request->is('api/academic/students', 'api/academic/students/*');
$isEnrollmentRequest = static fn (Request $request): bool => preg_match('#\Aapi/academic/years/[^/]+/enrollments(?:/[^/]+(?:/transfer)?)?\z#', $request->decodedPath()) === 1;
$isGuardianRequest = static fn (Request $request): bool => $request->is('api/academic/guardians', 'api/academic/guardians/*');
$isTeacherRequest = static fn (Request $request): bool => $request->is('api/academic/teachers', 'api/academic/teachers/*');
$isSubjectRequest = static fn (Request $request): bool => $request->is('api/academic/subjects', 'api/academic/subjects/*');
$isCurriculumRequest = static fn (Request $request): bool => preg_match('#\Aapi/academic/years/[^/]+/grades/[^/]+/curriculum-subjects(?:/[^/]+)?\z#', $request->decodedPath()) === 1;
$isTeacherAssignmentRequest = static fn (Request $request): bool => preg_match('#\Aapi/academic/years/[^/]+/sections/[^/]+/teacher-assignments(?:/[^/]+)?\z#', $request->decodedPath()) === 1;
$isTimetableRequest = static fn (Request $request): bool => preg_match('#\Aapi/academic/years/[^/]+/terms/[^/]+/(?:periods|sections/[^/]+/timetable)(?:/[^/]+)?\z#', $request->decodedPath()) === 1;
$isAttendanceRequest = static fn (Request $request): bool => preg_match('#\Aapi/academic/years/[^/]+/terms/[^/]+/sections/[^/]+/attendance/[^/]+(?:/(?:lessons|records)/[^/]+)?\z#', $request->decodedPath()) === 1;
$isAssessmentRequest = static fn (Request $request): bool => preg_match('#\Aapi/academic/years/[^/]+/terms/[^/]+/sections/[^/]+/assessments(?:/[^/]+(?:/marks(?:/[^/]+(?:/corrections)?)?)?)?\z#', $request->decodedPath()) === 1;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['auth:web', EnsureUserIsActive::class, 'throttle:api', BoundLockWaits::class, RecordAuditContext::class])->group(__DIR__.'/../routes/school.php');
        },
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // The platform has no HTML login page. Guests always receive a 401 response.
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias(['section.access' => AuthorizeSectionAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) use ($isStudentProfileRequest, $isEnrollmentRequest, $isGuardianRequest, $isTeacherRequest, $isSubjectRequest, $isCurriculumRequest, $isTeacherAssignmentRequest, $isTimetableRequest, $isAttendanceRequest, $isAssessmentRequest): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport(DomainConflict::class);

        // Registered first: domain conflicts and registered constraint violations answer on every route.
        $exceptions->render(function (Throwable $exception, Request $request): ?JsonResponse {
            if ($exception instanceof DomainConflict) {
                return response()->json(['message' => $exception->getMessage()], 409, ['Cache-Control' => 'no-store, private']);
            }
            $database = ConstraintConflicts::pdo($exception);
            if ($database === null) {
                return null;
            }
            $message = ConstraintConflicts::message($database);
            if ($message === null && ! in_array(ConstraintConflicts::state($database), ConstraintConflicts::CONTENTION_STATES, true)) {
                return null;
            }
            $controller = $request->route()?->getController();
            if ($message === null && ! ($controller !== null && in_array(RespondsWithJson::class, class_uses_recursive($controller), true)
                && $controller->handlesContentionGenerically())) {
                return null;
            }

            return response()->json(['message' => $message ?? 'The request conflicts with another change.'], 409, ['Cache-Control' => 'no-store, private']);
        });

        $exceptions->report(function (Throwable $exception) use ($isStudentProfileRequest, $isEnrollmentRequest, $isGuardianRequest, $isTeacherRequest, $isSubjectRequest, $isCurriculumRequest, $isTeacherAssignmentRequest, $isTimetableRequest, $isAttendanceRequest, $isAssessmentRequest): ?bool {
            $request = app()->bound('request') ? app('request') : null;
            if (! $request instanceof Request) {
                return null;
            }
            $enrollment = $isEnrollmentRequest($request);
            $guardian = $isGuardianRequest($request);
            $teacher = $isTeacherRequest($request);
            $subject = $isSubjectRequest($request);
            $curriculum = $isCurriculumRequest($request);
            $assignment = $isTeacherAssignmentRequest($request);
            $timetable = $isTimetableRequest($request);
            $attendance = $isAttendanceRequest($request);
            $assessment = $isAssessmentRequest($request);
            if (! $enrollment && ! $guardian && ! $teacher && ! $subject && ! $curriculum && ! $assignment && ! $timetable && ! $attendance && ! $assessment && ! $isStudentProfileRequest($request)) {
                return null;
            }

            // Exception messages and SQL bindings may include personal information.
            $context = ['exception_type' => $exception::class];
            if ($exception instanceof PDOException && isset($exception->errorInfo[0])) {
                $context['sqlstate'] = $exception->errorInfo[0];
            }
            logger()->error(match (true) {
                $assessment => 'Assessment request failed.',
                $attendance => 'Student attendance request failed.',
                $timetable => 'School timetable request failed.',
                $assignment => 'Teacher class assignment request failed.',
                $curriculum => 'Curriculum subject request failed.',
                $subject => 'Subject request failed.',
                $teacher => 'Teacher profile request failed.',
                $guardian => 'Guardian request failed.',
                $enrollment => 'Student enrollment request failed.',
                default => 'Student profile request failed.',
            }, $context);

            return false;
        });

        $exceptions->render(function (Throwable $exception, Request $request) use ($isStudentProfileRequest, $isEnrollmentRequest, $isGuardianRequest, $isTeacherRequest, $isSubjectRequest, $isCurriculumRequest, $isTeacherAssignmentRequest, $isTimetableRequest, $isAttendanceRequest, $isAssessmentRequest): ?JsonResponse {
            $enrollment = $isEnrollmentRequest($request);
            $guardian = $isGuardianRequest($request);
            $teacher = $isTeacherRequest($request);
            $subject = $isSubjectRequest($request);
            $curriculum = $isCurriculumRequest($request);
            $assignment = $isTeacherAssignmentRequest($request);
            $timetable = $isTimetableRequest($request);
            $attendance = $isAttendanceRequest($request);
            $assessment = $isAssessmentRequest($request);
            if ((! $enrollment && ! $guardian && ! $teacher && ! $subject && ! $curriculum && ! $assignment && ! $timetable && ! $attendance && ! $assessment && ! $isStudentProfileRequest($request))
                || $exception instanceof AuthenticationException || $exception instanceof ValidationException
                || (($enrollment || $guardian || $curriculum || $assignment || $timetable || $attendance || $assessment) && $exception instanceof HttpResponseException)) {
                return null;
            }

            $databaseError = $exception;
            if (! $isStudentProfileRequest($request) && $exception instanceof DeadlockException && $exception->getPrevious() instanceof PDOException) {
                $databaseError = $exception->getPrevious();
            }
            if ($databaseError instanceof PDOException) {
                $state = $databaseError->errorInfo[0] ?? (string) $databaseError->getCode();
                $isTransfer = $enrollment && $request->is('api/academic/years/*/enrollments/*/transfer');
                $diagnostic = $databaseError->errorInfo[2] ?? '';
                if ($isTransfer && $state === 'P2401') {
                    return response()->json(['message' => 'The transfer conflicts with existing attendance.'], 409);
                }
                if ($isTransfer && $state === 'P2601') {
                    return response()->json(['message' => 'The transfer conflicts with existing assessment marks.'], 409);
                }
                if ($assessment && (
                    ($state === '23001' && $request->route()?->getActionName() === AssessmentController::class.'@update')
                    || ($state === '23503' && str_contains($diagnostic, '"fk_student_marks_assessment"'))
                )) {
                    return response()->json(['message' => 'The assessment date and maximum score cannot change after marks are recorded.'], 409);
                }
                if ($assessment && $state === '23505' && str_contains($diagnostic, '"uq_student_marks_assessment_student"')) {
                    return response()->json(['message' => 'A mark is already recorded for this assessment and student.'], 409);
                }
                if ($attendance && $state === '23505'
                    && preg_match('/\A[^\r\n]*"(?:uq_attendance_session_lesson_date|uq_attendance_session_section_slot|uq_student_attendance_session_student)"[ \t]*(?:\r?\n|\z)/', $diagnostic) === 1) {
                    return response()->json(['message' => 'Attendance is already recorded for this student or lesson slot.'], 409);
                }
                if ($timetable) {
                    $message = match (true) {
                        $state === '23P01' && str_contains($diagnostic, '"ex_school_period_times"') => 'School periods cannot overlap.',
                        $state === '23P01' => 'The lesson overlaps another lesson for this section or teacher.',
                        $state === '23505' && str_contains($diagnostic, '"uq_school_period_number"') => 'That period number is already used in this term.',
                        $state === '23514' && str_contains($diagnostic, 'Teacher assignment does not cover the weekly lesson.') => 'The teacher assignment must cover every occurrence of this weekly lesson.',
                        $state === '23503' => 'The timetable resource is linked to a record that changed or is already in use.',
                        default => null,
                    };
                    if ($message !== null) {
                        return response()->json(['message' => $message], 409);
                    }
                }
                if ($assignment && $state === '23505'
                    && preg_match('/\A[^\r\n]*"uq_tca_prevent_exact_duplicate"[ \t]*(?:\r?\n|\z)/', $diagnostic) === 1) {
                    return response()->json(['message' => 'This teacher class assignment already exists.'], 409);
                }
                if ($curriculum && $state === '23505'
                    && preg_match('/\A[^\r\n]*"uq_curriculum_subjects_year_grade_subject"[ \t]*(?:\r?\n|\z)/', $diagnostic) === 1) {
                    return response()->json(['message' => 'The subject is already assigned to this grade and academic year.'], 409);
                }
                if ($curriculum && $state === '23503' && str_contains($diagnostic, '"fk_assessments_curriculum"')) {
                    return response()->json(['message' => 'A subject with assessments cannot be changed to elective.'], 409);
                }
                if ($subject && $state === '23505'
                    && preg_match('/\A[^\r\n]*"subjects_code_unique"[ \t]*(?:\r?\n|\z)/', $diagnostic) === 1) {
                    return response()->json(['message' => 'A subject with that code already exists.'], 409);
                }
                if ($teacher && $state === '23505'
                    && preg_match('/\A[^\r\n]*"teachers_(?:employee_number|national_id)_unique"[ \t]*(?:\r?\n|\z)/', $diagnostic) === 1) {
                    return response()->json(['message' => 'A teacher with one of those identifiers already exists.'], 409);
                }
                if ($guardian && $state === '23505'
                    && preg_match('/\A[^\r\n]*"(guardians_national_id_unique|uq_guardian_student_pair|idx_guardian_student_single_active_primary)"[ \t]*(?:\r?\n|\z)/', $diagnostic, $match) === 1) {
                    return response()->json(['message' => match ($match[1]) {
                        'guardians_national_id_unique' => 'A guardian with that identification already exists.',
                        'uq_guardian_student_pair' => GuardianController::DUPLICATE_LINK,
                        'idx_guardian_student_single_active_primary' => GuardianController::PRIMARY_CONFLICT,
                    }], 409);
                }
                if ($isTransfer && $state === '23505'
                    && preg_match('/\A[^\r\n]*"(?:idx_student_enrollments_single_active|uq_sst_from_enrollment|uq_sst_to_enrollment)"[ \t]*(?:\r?\n|\z)/', $diagnostic) === 1) {
                    return response()->json(['message' => StudentSectionTransferController::DUPLICATE_MESSAGE], 409);
                }
                $uniqueIndex = $enrollment ? 'idx_student_enrollments_single_active' : 'students_student_number_unique';
                if (($enrollment || $isStudentProfileRequest($request)) && $state === '23505' && preg_match('/\A[^\r\n]*"'.$uniqueIndex.'"[ \t]*(?:\r?\n|\z)/', $diagnostic) === 1) {
                    return response()->json(['message' => $enrollment
                        ? StudentEnrollmentController::DUPLICATE_MESSAGE
                        : 'A student with that number already exists.'], 409);
                }
                if ($state === '55P03' || (! $isStudentProfileRequest($request) && in_array($state, ['40001', '40P01'], true))) {
                    return response()->json(['message' => match (true) {
                        $assessment => 'The assessment conflicts with another change.',
                        $attendance => 'The attendance request conflicts with another change.',
                        $timetable => 'The timetable conflicts with another change.',
                        $assignment => 'The teacher class assignment conflicts with another change.',
                        $curriculum => 'The curriculum assignment conflicts with another change.',
                        $subject => 'The subject conflicts with another change.',
                        $teacher => 'The teacher profile conflicts with another change.',
                        $guardian => 'The guardian request conflicts with another change.',
                        $enrollment => 'The enrollment conflicts with another change.',
                        default => 'The student profile conflicts with another change.',
                    }], 409);
                }
            }

            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
            $unavailable = match (true) {
                $assessment => 'Assessments are temporarily unavailable.',
                $attendance => 'Attendance is temporarily unavailable.',
                $timetable => 'The timetable is temporarily unavailable.',
                $assignment => 'The teacher class assignments are temporarily unavailable.',
                $curriculum => 'The curriculum subjects are temporarily unavailable.',
                $subject => 'The subjects are temporarily unavailable.',
                $teacher => 'The teacher profiles are temporarily unavailable.',
                $guardian => 'The guardian records are temporarily unavailable.',
                $enrollment => 'The student enrollments are temporarily unavailable.',
                default => 'The student profiles are temporarily unavailable.',
            };
            $message = match ($status) {
                403 => 'This action is unauthorized.',
                404 => match (true) {
                    $assessment => 'The assessment resource was not found.',
                    $attendance => 'The attendance resource was not found.',
                    $timetable => 'The timetable resource was not found.',
                    $assignment => 'The teacher class assignment resource was not found.',
                    $curriculum => 'The curriculum resource was not found.',
                    $subject => 'The subject was not found.',
                    $teacher => 'The teacher profile was not found.',
                    $guardian => 'The guardian resource was not found.',
                    $enrollment => 'The enrollment resource was not found.',
                    default => 'The student profile was not found.',
                },
                415 => 'Content-Type must be application/json.',
                419 => 'CSRF token mismatch.',
                default => $status >= 500 ? $unavailable : (Response::$statusTexts[$status] ?? 'Request failed.'),
            };

            return response()->json(['message' => $message], $status, $headers);
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) use ($isStudentProfileRequest, $isEnrollmentRequest, $isGuardianRequest, $isTeacherRequest, $isSubjectRequest, $isCurriculumRequest, $isTeacherAssignmentRequest, $isTimetableRequest, $isAttendanceRequest, $isAssessmentRequest): Response {
            if ($isStudentProfileRequest($request) || $isEnrollmentRequest($request) || $isGuardianRequest($request) || $isTeacherRequest($request) || $isSubjectRequest($request) || $isCurriculumRequest($request) || $isTeacherAssignmentRequest($request) || $isTimetableRequest($request) || $isAttendanceRequest($request) || $isAssessmentRequest($request)) {
                $response->headers->set('Cache-Control', 'no-store, private');
            }

            return $response;
        });

        $exceptions->render(function (PDOException $exception, Request $request): ?JsonResponse {
            if ($request->is('api/admin/users', 'api/admin/users/*', 'api/admin/roles', 'api/admin/roles/*', 'api/auth/password')) {
                $state = (string) $exception->getCode();
                $detail = $exception->errorInfo[2] ?? '';

                return match (true) {
                    $state === '23505' && (str_contains($detail, '"uq_users_email_lower"') || str_contains($detail, '"users_email_unique"')) => response()->json(['message' => 'A user with that email already exists.'], 409),
                    $state === '23505' && str_contains($detail, '"roles_name_unique"') => response()->json(['message' => 'A role with that name already exists.'], 409),
                    $state === '23503' => response()->json(['message' => 'The record is still referenced elsewhere.'], 409),
                    in_array($state, ['55P03', '40001', '40P01'], true) => response()->json(['message' => 'The request conflicts with another change.'], 409),
                    default => response()->json(['message' => 'The administration service is temporarily unavailable.'], 500),
                };
            }

            if ($request->is('api/school/profile')) {
                return response()->json(['message' => 'The school profile is temporarily unavailable.'], 500);
            }

            if ($request->is('api/school/settings')) {
                return response()->json(['message' => 'The school settings are temporarily unavailable.'], 500);
            }

            if ($request->is('api/academic/years/*/terms', 'api/academic/years/*/terms/*')) {
                $state = (string) $exception->getCode();
                $detail = $exception->errorInfo[2] ?? '';

                return match (true) {
                    $state === '23503' && str_contains($detail, '"fk_timetable_term"') => response()->json(['message' => 'The academic term dates cannot change while scheduled lessons exist.'], 409),
                    $state === '23514' && str_contains($detail, '"chk_assessments_term_date"') => response()->json(['message' => 'The academic term dates would exclude an existing assessment.'], 409),
                    $state === '23505' && str_contains($detail, '"uq_academic_terms_year_order"') => response()->json(['message' => 'An academic term with that order already exists in this year.'], 409),
                    $state === '23P01' && str_contains($detail, '"ex_academic_terms_no_overlap"') => response()->json(['message' => 'The academic term dates overlap another term in this year.'], 409),
                    $state === '23505' && str_contains($detail, '"idx_academic_terms_single_current_per_year"'),
                    in_array($state, ['55P03', '40001', '40P01'], true) => response()->json(['message' => 'The academic term conflicts with another change.'], 409),
                    default => response()->json(['message' => 'The academic terms are temporarily unavailable.'], 500),
                };
            }

            if ($request->is('api/academic/years/*/sections', 'api/academic/years/*/sections/*')) {
                $state = (string) $exception->getCode();
                $detail = $exception->errorInfo[2] ?? '';

                return match (true) {
                    $state === '23505' && str_contains($detail, '"uq_class_sections_year_grade_code"') => response()->json(['message' => 'A class section with that code already exists for this year and grade.'], 409),
                    $state === '55P03' => response()->json(['message' => 'The class section conflicts with another change.'], 409),
                    default => response()->json(['message' => 'The class sections are temporarily unavailable.'], 500),
                };
            }

            if ($request->is('api/academic/years', 'api/academic/years/*')) {
                $state = (string) $exception->getCode();
                $detail = $exception->errorInfo[2] ?? '';

                return match (true) {
                    $state === '23505' && str_contains($detail, '"academic_years_name_unique"') => response()->json(['message' => 'An academic year with that name already exists.'], 409),
                    $state === '23P01' && str_contains($detail, '"ex_academic_years_no_overlap"') => response()->json(['message' => 'The academic year dates overlap another academic year.'], 409),
                    $state === '23505' && str_contains($detail, '"idx_academic_years_single_current"'),
                    in_array($state, ['55P03', '40001', '40P01'], true) => response()->json(['message' => 'The academic year conflicts with another change.'], 409),
                    default => response()->json(['message' => 'The academic years are temporarily unavailable.'], 500),
                };
            }

            if ($request->is('api/academic/stages/*/grades', 'api/academic/stages/*/grades/*')) {
                $state = (string) $exception->getCode();
                $detail = $exception->errorInfo[2] ?? '';

                return match (true) {
                    $state === '23505' && str_contains($detail, '"uq_grade_levels_stage_code"') => response()->json(['message' => 'A grade level with that code already exists in this educational stage.'], 409),
                    $state === '23505' && str_contains($detail, '"uq_grade_levels_stage_order"') => response()->json(['message' => 'A grade level with that order already exists in this educational stage.'], 409),
                    in_array($state, ['55P03', '40001', '40P01'], true) => response()->json(['message' => 'The grade level conflicts with another change.'], 409),
                    default => response()->json(['message' => 'The grade levels are temporarily unavailable.'], 500),
                };
            }

            if ($request->is('api/academic/stages', 'api/academic/stages/*')) {
                $state = (string) $exception->getCode();
                $detail = $exception->errorInfo[2] ?? '';

                return match (true) {
                    $state === '23505' && str_contains($detail, '"educational_stages_code_unique"') => response()->json(['message' => 'An educational stage with that code already exists.'], 409),
                    in_array($state, ['55P03', '40001', '40P01'], true) => response()->json(['message' => 'The educational stage conflicts with another change.'], 409),
                    default => response()->json(['message' => 'The educational stages are temporarily unavailable.'], 500),
                };
            }

            return null;
        });

        // The last resort for every API route: a failure nobody above described still answers {"message": ...}.
        // Validation and authentication keep Laravel's own bodies, which already use the same envelope.
        $exceptions->render(function (Throwable $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') || $exception instanceof ValidationException || $exception instanceof AuthenticationException) {
                return null;
            }
            $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
            // abort($status, $message) in application code is deliberate and keeps its message. The texts Laravel writes
            // itself (unknown route, missing model, wrong method) name internals, so those are replaced by the status text.
            $own = $exception instanceof HttpExceptionInterface && $exception->getMessage() !== ''
                && preg_match('/\A(?:The route |No query results |The [A-Z]+ method is not supported)/', $exception->getMessage()) !== 1
                ? $exception->getMessage() : null;
            $message = $own ?? match (true) {
                $status === 403 => 'This action is unauthorized.',
                $status === 419 => 'CSRF token mismatch.',
                $status >= 500 => 'The service is temporarily unavailable.',
                default => Response::$statusTexts[$status] ?? 'Request failed.',
            };

            return response()->json(['message' => $message], $status, ($exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []) + ['Cache-Control' => 'no-store, private']);
        });
    })->create();
