<?php

use App\Http\Controllers\AcademicReportController;
use App\Http\Controllers\AcademicTermController;
use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AssessmentTypeController;
use App\Http\Controllers\AssessmentWeightController;
use App\Http\Controllers\AttendanceSummaryController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\ClassSectionController;
use App\Http\Controllers\CurriculumSubjectController;
use App\Http\Controllers\DailyAttendanceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\EducationalStageController;
use App\Http\Controllers\EnrollmentLifecycleController;
use App\Http\Controllers\FeeCategoryController;
use App\Http\Controllers\FeeStructureController;
use App\Http\Controllers\FinanceReportController;
use App\Http\Controllers\GradeLevelController;
use App\Http\Controllers\GradingScaleController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\ReportCardController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SchoolHolidayController;
use App\Http\Controllers\SchoolLogoController;
use App\Http\Controllers\SchoolProfileController;
use App\Http\Controllers\SchoolSettingsController;
use App\Http\Controllers\SchoolTimetableController;
use App\Http\Controllers\StaffAttendanceController;
use App\Http\Controllers\StaffMemberController;
use App\Http\Controllers\StaffPositionController;
use App\Http\Controllers\StudentAccountController;
use App\Http\Controllers\StudentAttendanceController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentEnrollmentController;
use App\Http\Controllers\StudentFeeSetupController;
use App\Http\Controllers\StudentMarkController;
use App\Http\Controllers\StudentSectionTransferController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\TeacherClassAssignmentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TimetableMaintenanceController;
use App\Http\Controllers\TimetableOverviewController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Laravel starts the web session before auth. Permission denials precede CSRF validation.
Route::get('/api/school/profile', [SchoolProfileController::class, 'show'])
    ->middleware(["can:has-permission,'school.profile.view'", 'web']);

Route::put('/api/school/profile', [SchoolProfileController::class, 'update'])
    ->middleware(["can:has-permission,'school.profile.update'", 'web']);

Route::post('/api/school/profile/logo', [SchoolLogoController::class, 'update'])
    ->middleware(["can:has-permission,'school.profile.update'", 'web']);

Route::delete('/api/school/profile/logo', [SchoolLogoController::class, 'destroy'])
    ->middleware(["can:has-permission,'school.profile.update'", 'web']);

Route::get('/api/school/settings', [SchoolSettingsController::class, 'show'])
    ->middleware(["can:has-permission,'school.settings.view'", 'web']);

Route::put('/api/school/settings', [SchoolSettingsController::class, 'update'])
    ->middleware(["can:has-permission,'school.settings.update'", 'web']);

Route::prefix('api/academic/years')->controller(AcademicYearController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.years.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{id}', 'show')->whereNumber('id');
    });

    Route::middleware(["can:has-permission,'academic.years.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{id}', 'update')->whereNumber('id');
        Route::put('/{id}/current', 'setCurrent')->whereNumber('id');
    });

    Route::put('/{id}/lock', 'setLocked')->whereNumber('id')
        ->middleware(["can:has-permission,'academic.calendar.lock'", 'web']);
});

Route::prefix('api/academic/years/{year}/terms')->where(['year' => '[0-9]+'])->controller(AcademicTermController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.terms.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{term}', 'show')->whereNumber('term');
    });

    Route::middleware(["can:has-permission,'academic.terms.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{term}', 'update')->whereNumber('term');
        Route::put('/{term}/current', 'setCurrent')->whereNumber('term');
    });

    Route::put('/{term}/lock', 'setLocked')->whereNumber('term')
        ->middleware(["can:has-permission,'academic.calendar.lock'", 'web']);
});

Route::prefix('api/academic/years/{year}/terms/{term}')->where(['year' => '[0-9]+', 'term' => '[0-9]+'])
    ->controller(SchoolTimetableController::class)->group(function (): void {
        Route::middleware(['section.access:timetables,view', 'web'])->group(function (): void {
            Route::get('/periods', 'periods');
            Route::get('/sections/{section}/timetable', 'timetable')->whereNumber('section');
        });
        Route::get('/teachers/{teacher}/timetable', [TimetableOverviewController::class, 'teacher'])->whereNumber('teacher')->middleware('web');
        Route::get('/timetable', [TimetableOverviewController::class, 'school'])
            ->middleware(["can:has-permission,'academic.timetables.view'", 'web']);
        Route::middleware(["can:has-permission,'academic.timetables.manage'", 'web'])->controller(TimetableMaintenanceController::class)->group(function (): void {
            Route::post('/timetable/copy', 'copy');
            Route::delete('/periods/{period}', 'destroyPeriod')->whereNumber('period');
            Route::delete('/sections/{section}/timetable/{entry}', 'destroyLesson')->whereNumber(['section', 'entry']);
        });
        Route::middleware(["can:has-permission,'academic.timetables.manage'", 'web'])->group(function (): void {
            Route::post('/periods', 'storePeriod');
            Route::patch('/periods/{period}', 'updatePeriod')->whereNumber('period');
            Route::post('/sections/{section}/timetable', 'storeLesson')->whereNumber('section');
            Route::patch('/sections/{section}/timetable/{entry}', 'updateLesson')->whereNumber(['section', 'entry']);
        });
    });

Route::get('/api/academic/years/{year}/sections/{section}/roster', [EnrollmentLifecycleController::class, 'roster'])
    ->whereNumber(['year', 'section'])->middleware(["can:has-permission,'academic.enrollments.view'", 'web']);

Route::prefix('api/academic/years/{year}/holidays')->where(['year' => '[0-9]+'])->controller(SchoolHolidayController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.holidays.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{holiday}', 'show')->whereNumber('holiday');
    });

    Route::middleware(["can:has-permission,'academic.holidays.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{holiday}', 'update')->whereNumber('holiday');
        Route::delete('/{holiday}', 'destroy')->whereNumber('holiday');
    });
});

Route::prefix('api/academic/years/{year}/sections')->where(['year' => '[0-9]+'])->controller(ClassSectionController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.sections.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{section}', 'show')->whereNumber('section');
    });

    Route::middleware(["can:has-permission,'academic.sections.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{section}', 'update')->whereNumber('section');
    });
});

Route::prefix('api/academic/years/{year}/terms/{term}/sections/{section}/attendance/{date}')
    ->whereNumber(['year', 'term', 'section'])->controller(StudentAttendanceController::class)->group(function (): void {
        Route::get('/', 'index')->middleware(['section.access:attendance,view', 'web']);
        Route::get('/records/{record}/corrections', 'corrections')->whereNumber('record')->middleware(['section.access:attendance,view', 'web']);
        Route::middleware(['section.access:attendance,manage', 'web'])->group(function (): void {
            Route::post('/lessons/{lesson}', 'store')->whereNumber('lesson');
            Route::patch('/records/{record}', 'update')->whereNumber('record');
        });
    });

Route::prefix('api/academic/years/{year}/terms/{term}/sections/{section}/daily-attendance/{date}')
    ->whereNumber(['year', 'term', 'section'])->controller(DailyAttendanceController::class)->group(function (): void {
        Route::middleware(['section.access:daily_attendance,view', 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/records/{record}/corrections', 'corrections')->whereNumber('record');
        });
        Route::middleware(['section.access:daily_attendance,manage', 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/records/{record}', 'update')->whereNumber('record');
        });
    });

Route::get('/api/academic/years/{year}/sections/{section}/attendance-summary', [AttendanceSummaryController::class, 'section'])
    ->whereNumber(['year', 'section'])->middleware(['section.access:attendance,view', 'web']);

Route::get('/api/academic/students/{student}/attendance-summary', [AttendanceSummaryController::class, 'student'])
    ->whereNumber('student')->middleware(["can:has-permission,'academic.attendance.view'", 'web']);

Route::prefix('api/academic/staff-attendance/{date}')->controller(StaffAttendanceController::class)->group(function (): void {
    Route::get('/', 'index')->middleware(["can:has-permission,'academic.staff_attendance.view'", 'web']);
    Route::middleware(["can:has-permission,'academic.staff_attendance.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/records/{record}', 'update')->whereNumber('record');
    });
});

Route::prefix('api/academic/years/{year}/terms/{term}/sections/{section}/assessments')
    ->whereNumber(['year', 'term', 'section'])->controller(AssessmentController::class)->group(function (): void {
        Route::get('/', 'index')->middleware(['section.access:assessments,view', 'web']);
        Route::get('/{assessment}', 'show')->whereNumber('assessment')->middleware(['section.access:assessments,view', 'web']);
        Route::middleware(['section.access:assessments,manage', 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/{assessment}', 'update')->whereNumber('assessment');
            Route::delete('/{assessment}', 'destroy')->whereNumber('assessment');
        });
    });

Route::prefix('api/academic/years/{year}/terms/{term}/sections/{section}/assessments/{assessment}/marks')
    ->whereNumber(['year', 'term', 'section', 'assessment'])->controller(StudentMarkController::class)->group(function (): void {
        Route::middleware(['section.access:marks,view', 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{mark}/corrections', 'corrections')->whereNumber('mark');
        });
        Route::middleware(['section.access:marks,manage', 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/{mark}', 'update')->whereNumber('mark');
        });
    });

Route::prefix('api/academic/years/{year}/grades/{grade}/curriculum-subjects')
    ->where(['year' => '[0-9]+', 'grade' => '[0-9]+'])->controller(CurriculumSubjectController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'academic.curriculum.view'", 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{assignment}', 'show')->whereNumber('assignment');
        });

        Route::middleware(["can:has-permission,'academic.curriculum.manage'", 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/{assignment}', 'update')->whereNumber('assignment');
        });
    });

Route::prefix('api/academic/years/{year}/sections/{section}/teacher-assignments')
    ->where(['year' => '[0-9]+', 'section' => '[0-9]+'])->controller(TeacherClassAssignmentController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'academic.teacher_assignments.view'", 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{assignment}', 'show')->whereNumber('assignment');
        });

        Route::middleware(["can:has-permission,'academic.teacher_assignments.manage'", 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/{assignment}', 'update')->whereNumber('assignment');
        });
    });

Route::prefix('api/academic/years/{year}/enrollments')->where(['year' => '[0-9]+'])->controller(StudentEnrollmentController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.enrollments.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{enrollment}', 'show')->whereNumber('enrollment');
    });

    Route::post('/', 'store')->middleware(["can:has-permission,'academic.enrollments.manage'", 'web']);
    Route::controller(EnrollmentLifecycleController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'academic.enrollments.manage'", 'web'])->group(function (): void {
            Route::post('/{enrollment}/withdraw', 'withdraw')->whereNumber('enrollment');
            Route::post('/{enrollment}/suspend', 'suspend')->whereNumber('enrollment');
            Route::post('/{enrollment}/reinstate', 'reinstate')->whereNumber('enrollment');
        });
    });
    Route::post('/promotions', [PromotionController::class, 'store'])
        ->middleware(["can:has-permission,'academic.enrollments.promote'", 'web']);
    Route::post('/{enrollment}/transfer', [StudentSectionTransferController::class, 'store'])->whereNumber('enrollment')
        ->middleware(["can:has-permission,'academic.enrollments.manage'", 'web']);
});

Route::prefix('api/academic/stages')->controller(EducationalStageController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.stages.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{id}', 'show')->whereNumber('id');
    });

    Route::middleware(["can:has-permission,'academic.stages.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{id}', 'update')->whereNumber('id');
    });
});

Route::prefix('api/academic/stages/{stage}/grades')->where(['stage' => '[0-9]+'])->controller(GradeLevelController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.grades.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{grade}', 'show')->whereNumber('grade');
    });

    Route::middleware(["can:has-permission,'academic.grades.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{grade}', 'update')->whereNumber('grade');
    });
});

Route::prefix('api/academic/students')->controller(StudentController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.students.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{student}', 'show')->whereNumber('student');
    });

    Route::middleware(["can:has-permission,'academic.students.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{student}', 'update')->whereNumber('student');
        Route::delete('/{student}', 'archive')->whereNumber('student');
        Route::post('/{student}/restore', 'restore')->whereNumber('student');
    });
});

Route::get('/api/academic/students/{student}/guardians', [GuardianController::class, 'forStudent'])->whereNumber('student')
    ->middleware(["can:has-permission,'academic.guardians.view'", 'web']);

Route::prefix('api/academic/guardians')->controller(GuardianController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.guardians.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{guardian}', 'show')->whereNumber('guardian');
        Route::get('/{guardian}/students', 'students')->whereNumber('guardian');
    });

    Route::middleware(["can:has-permission,'academic.guardians.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{guardian}', 'update')->whereNumber('guardian');
        Route::post('/{guardian}/students', 'linkStudent')->whereNumber('guardian');
        Route::patch('/{guardian}/students/{student}', 'updateLink')->whereNumber(['guardian', 'student']);
        Route::put('/{guardian}/user', 'linkUser')->whereNumber('guardian');
        Route::delete('/{guardian}/user', 'unlinkUser')->whereNumber('guardian');
    });
});

Route::get('/api/academic/teachers/{teacher}/assignments', [TeacherClassAssignmentController::class, 'forTeacher'])->whereNumber('teacher')
    ->middleware(["can:has-permission,'academic.teacher_assignments.view'", 'web']);

Route::prefix('api/academic/teachers')->controller(TeacherController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.teachers.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{teacher}', 'show')->whereNumber('teacher');
    });

    Route::middleware(["can:has-permission,'academic.teachers.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{teacher}', 'update')->whereNumber('teacher');
        Route::put('/{teacher}/user', 'linkUser')->whereNumber('teacher');
        Route::delete('/{teacher}/user', 'unlinkUser')->whereNumber('teacher');
    });
});

foreach ([
    'rooms' => [RoomController::class, 'room', 'rooms'],
    'departments' => [DepartmentController::class, 'department', 'staff'],
    'staff-positions' => [StaffPositionController::class, 'position', 'staff'],
] as $uri => [$controller, $parameter, $permission]) {
    Route::prefix('api/academic/'.$uri)->controller($controller)->group(function () use ($parameter, $permission): void {
        Route::middleware(["can:has-permission,'academic.{$permission}.view'", 'web'])->group(function () use ($parameter): void {
            Route::get('/', 'index');
            Route::get('/{'.$parameter.'}', 'show')->whereNumber($parameter);
        });

        Route::middleware(["can:has-permission,'academic.{$permission}.manage'", 'web'])->group(function () use ($parameter): void {
            Route::post('/', 'store');
            Route::patch('/{'.$parameter.'}', 'update')->whereNumber($parameter);
        });
    });
}

Route::prefix('api/academic/staff')->controller(StaffMemberController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.staff.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{staff}', 'show')->whereNumber('staff');
    });

    Route::middleware(["can:has-permission,'academic.staff.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{staff}', 'update')->whereNumber('staff');
        Route::put('/{staff}/user', 'linkUser')->whereNumber('staff');
        Route::delete('/{staff}/user', 'unlinkUser')->whereNumber('staff');
    });
});

Route::prefix('api/academic/admissions')->controller(AdmissionController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.admissions.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{application}', 'show')->whereNumber('application');
        Route::get('/{application}/documents', 'documents')->whereNumber('application');
        Route::get('/{application}/documents/{document}', 'downloadDocument')->whereNumber(['application', 'document']);
    });

    Route::middleware(["can:has-permission,'academic.admissions.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{application}', 'update')->whereNumber('application');
        Route::post('/{application}/status', 'transition')->whereNumber('application');
        Route::post('/{application}/convert', 'convert')->whereNumber('application');
        Route::post('/{application}/documents', 'storeDocument')->whereNumber('application');
        Route::delete('/{application}/documents/{document}', 'destroyDocument')->whereNumber(['application', 'document']);
    });
});

Route::prefix('api/academic/grading-scales')->controller(GradingScaleController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.grading.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{scale}', 'show')->whereNumber('scale');
    });
    Route::middleware(["can:has-permission,'academic.grading.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{scale}', 'update')->whereNumber('scale');
        Route::put('/{scale}/bands', 'replaceBands')->whereNumber('scale');
    });
});

Route::prefix('api/academic/assessment-types')->controller(AssessmentTypeController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.grading.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{type}', 'show')->whereNumber('type');
    });
    Route::middleware(["can:has-permission,'academic.grading.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{type}', 'update')->whereNumber('type');
    });
});

Route::prefix('api/academic/years/{year}/terms/{term}/grades/{grade}')->whereNumber(['year', 'term', 'grade'])
    ->controller(AssessmentWeightController::class)->group(function (): void {
        Route::get('/assessment-weights', 'index')->middleware(["can:has-permission,'academic.grading.view'", 'web']);
        Route::put('/subjects/{subject}/assessment-weights', 'replace')->whereNumber('subject')
            ->middleware(["can:has-permission,'academic.grading.manage'", 'web']);
    });

Route::prefix('api/academic/years/{year}/terms/{term}/sections/{section}/results')->whereNumber(['year', 'term', 'section'])
    ->controller(ResultController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'academic.results.view'", 'web'])->group(function (): void {
            Route::get('/completeness', 'completeness');
            Route::get('/preview', 'preview');
            Route::get('/publications', 'publications');
            Route::get('/', 'current');
            Route::get('/{publication}', 'show')->whereNumber('publication');
        });
        Route::middleware(["can:has-permission,'academic.results.publish'", 'web'])->group(function (): void {
            Route::post('/publish', 'publish');
            Route::post('/{publication}/revoke', 'revoke')->whereNumber('publication');
        });
    });

Route::prefix('api/academic/years/{year}/sections/{section}/final-results')->whereNumber(['year', 'section'])
    ->controller(ResultController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'academic.results.view'", 'web'])->group(function (): void {
            Route::get('/publications', 'publicationsFinal');
            Route::get('/', 'currentFinal');
            Route::get('/{publication}', 'showFinal')->whereNumber('publication');
        });
        Route::middleware(["can:has-permission,'academic.results.publish'", 'web'])->group(function (): void {
            Route::post('/publish', 'publishFinal');
            Route::post('/{publication}/revoke', 'revokeFinal')->whereNumber('publication');
        });
    });

Route::middleware(["can:has-permission,'academic.report_cards.view'", 'web'])->controller(ReportCardController::class)->group(function (): void {
    Route::get('/api/academic/years/{year}/terms/{term}/students/{student}/report-card', 'term')->whereNumber(['year', 'term', 'student']);
    Route::get('/api/academic/years/{year}/students/{student}/report-card', 'final')->whereNumber(['year', 'student']);
    Route::get('/api/academic/students/{student}/transcript', 'transcript')->whereNumber('student');
});

Route::prefix('api/academic/subjects')->controller(SubjectController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'academic.subjects.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{subject}', 'show')->whereNumber('subject');
    });

    Route::middleware(["can:has-permission,'academic.subjects.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{subject}', 'update')->whereNumber('subject');
    });
});

Route::prefix('api/finance')->group(function (): void {
    Route::prefix('fee-categories')->controller(FeeCategoryController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'finance.fees.view'", 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{category}', 'show')->whereNumber('category');
        });
        Route::middleware(["can:has-permission,'finance.fees.manage'", 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/{category}', 'update')->whereNumber('category');
        });
    });

    Route::prefix('discounts')->controller(DiscountController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'finance.discounts.view'", 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{discount}', 'show')->whereNumber('discount');
        });
        Route::middleware(["can:has-permission,'finance.discounts.manage'", 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/{discount}', 'update')->whereNumber('discount');
        });
    });

    Route::prefix('years/{year}')->whereNumber('year')->group(function (): void {
        Route::prefix('fee-structures')->controller(FeeStructureController::class)->group(function (): void {
            Route::get('/', 'index')->middleware(["can:has-permission,'finance.fees.view'", 'web']);
            Route::middleware(["can:has-permission,'finance.fees.manage'", 'web'])->group(function (): void {
                Route::post('/', 'store');
                Route::patch('/{structure}', 'update')->whereNumber('structure');
            });
        });

        Route::controller(StudentFeeSetupController::class)->prefix('students/{student}')->whereNumber('student')->group(function (): void {
            Route::get('/fee-assignments', 'fees')->middleware(["can:has-permission,'finance.fees.view'", 'web']);
            Route::post('/fee-assignments', 'assignFee')->middleware(["can:has-permission,'finance.fees.manage'", 'web']);
            Route::get('/discounts', 'discounts')->middleware(["can:has-permission,'finance.discounts.view'", 'web']);
            Route::post('/discounts', 'assignDiscount')->middleware(["can:has-permission,'finance.discounts.manage'", 'web']);
        });

        Route::post('/invoices/generate', [InvoiceController::class, 'generate'])->middleware(["can:has-permission,'finance.invoices.manage'", 'web']);
    });

    Route::delete('/fee-assignments/{assignment}', [StudentFeeSetupController::class, 'removeFee'])->whereNumber('assignment')
        ->middleware(["can:has-permission,'finance.fees.manage'", 'web']);
    Route::delete('/student-discounts/{assignment}', [StudentFeeSetupController::class, 'removeDiscount'])->whereNumber('assignment')
        ->middleware(["can:has-permission,'finance.discounts.manage'", 'web']);

    Route::prefix('invoices')->controller(InvoiceController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'finance.invoices.view'", 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{invoice}', 'show')->whereNumber('invoice');
        });
        Route::post('/{invoice}/void', 'void')->whereNumber('invoice')->middleware(["can:has-permission,'finance.invoices.manage'", 'web']);
    });

    Route::prefix('payments')->controller(PaymentController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'finance.payments.view'", 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{payment}', 'show')->whereNumber('payment');
        });
        Route::middleware(["can:has-permission,'finance.payments.manage'", 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::post('/{payment}/allocations', 'allocate')->whereNumber('payment');
        });
        Route::post('/{payment}/refunds', 'refund')->whereNumber('payment')->middleware(["can:has-permission,'finance.refunds.manage'", 'web']);
    });

    Route::prefix('students/{student}')->whereNumber('student')->controller(StudentAccountController::class)->middleware(["can:has-permission,'finance.accounts.view'", 'web'])->group(function (): void {
        Route::get('/balance', 'balance');
        Route::get('/statement', 'statement');
    });
});

// The dashboard shows each user only the sections their permissions open.
Route::get('/api/dashboard', DashboardController::class)->middleware('web');

Route::prefix('api/reports')->group(function (): void {
    Route::middleware(["can:has-permission,'reports.academic.export'", 'web'])->controller(AcademicReportController::class)->group(function (): void {
        Route::get('/enrollments', 'enrollments');
        Route::get('/sections/{section}/roster', 'roster')->whereNumber('section');
        Route::get('/attendance', 'attendance');
        Route::get('/results', 'results');
    });
    Route::middleware(["can:has-permission,'reports.finance.export'", 'web'])->controller(FinanceReportController::class)->group(function (): void {
        Route::get('/invoices', 'invoices');
        Route::get('/payments', 'payments');
        Route::get('/balances', 'balances');
    });
});

// A user's own notifications need no permission: every query is scoped to the signed-in user.
Route::prefix('api/notifications')->middleware('web')->controller(NotificationController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/unread-count', 'unreadCount');
    Route::post('/read-all', 'markAllRead');
    Route::post('/{notification}/read', 'markRead');
});

// The feed is scoped to the signed-in user: an announcement outside the user's audience is reported as missing.
Route::prefix('api/announcements')->middleware('web')->controller(AnnouncementController::class)->group(function (): void {
    Route::get('/', 'feed');
    Route::get('/{announcement}', 'feedShow');
    Route::post('/{announcement}/read', 'markRead');
});

Route::prefix('api/communications/announcements')->controller(AnnouncementController::class)->group(function (): void {
    Route::middleware(["can:has-permission,'communications.announcements.view'", 'web'])->group(function (): void {
        Route::get('/', 'index');
        Route::get('/{announcement}', 'show')->whereNumber('announcement');
    });
    Route::middleware(["can:has-permission,'communications.announcements.manage'", 'web'])->group(function (): void {
        Route::post('/', 'store');
        Route::patch('/{announcement}', 'update')->whereNumber('announcement');
        Route::delete('/{announcement}', 'destroy')->whereNumber('announcement');
    });
});

Route::prefix('api/admin')->group(function (): void {
    Route::get('/permissions', [PermissionController::class, 'index'])
        ->middleware(["can:has-permission,'admin.roles.view'", 'web']);

    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->middleware(["can:has-permission,'admin.audit_logs.view'", 'web']);

    Route::prefix('roles')->controller(RoleController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'admin.roles.view'", 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{role}', 'show')->whereNumber('role');
        });

        Route::middleware(["can:has-permission,'admin.roles.manage'", 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/{role}', 'update')->whereNumber('role');
            Route::delete('/{role}', 'destroy')->whereNumber('role');
        });
    });

    Route::prefix('users')->controller(UserController::class)->group(function (): void {
        Route::middleware(["can:has-permission,'admin.users.view'", 'web'])->group(function (): void {
            Route::get('/', 'index');
            Route::get('/{user}', 'show')->whereNumber('user');
        });

        Route::middleware(["can:has-permission,'admin.users.manage'", 'web'])->group(function (): void {
            Route::post('/', 'store');
            Route::patch('/{user}', 'update')->whereNumber('user');
            Route::put('/{user}/roles', 'syncRoles')->whereNumber('user');
        });
    });
});
