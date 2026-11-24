<?php

/*
 * Default role templates created by DefaultRolesSeeder. The seeder only adds missing roles and missing
 * grants. It never removes a grant an administrator has changed, and it never touches school_admin.
 * Roles for the guardian and student portals start without grants until portal features exist.
 */
return [
    'teacher' => [
        'display_name_ar' => 'معلم',
        'display_name_en' => 'Teacher',
        'permissions' => [
            'academic.timetables.view_own',
            'academic.attendance.view_own',
            'academic.attendance.manage_own',
            'academic.assessments.view_own',
            'academic.assessments.manage_own',
            'academic.marks.view_own',
            'academic.marks.manage_own',
            'academic.subjects.view',
            'academic.sections.view',
            'academic.holidays.view',
            'academic.daily_attendance.view_own',
            'academic.daily_attendance.manage_own',
        ],
    ],
    'registrar' => [
        'display_name_ar' => 'مسجل',
        'display_name_en' => 'Registrar',
        'permissions' => [
            'academic.years.view',
            'academic.terms.view',
            'academic.stages.view',
            'academic.grades.view',
            'academic.sections.view',
            'academic.students.view',
            'academic.students.manage',
            'academic.enrollments.view',
            'academic.enrollments.manage',
            'academic.guardians.view',
            'academic.guardians.manage',
            'academic.admissions.view',
            'academic.admissions.manage',
            'academic.enrollments.promote',
            'academic.rooms.view',
            'academic.holidays.view',
            'academic.results.view',
            'academic.report_cards.view',
            'academic.attendance.view',
            'reports.academic.export',
        ],
    ],
    'accountant' => [
        'display_name_ar' => 'محاسب',
        'display_name_en' => 'Accountant',
        'permissions' => [
            'finance.fees.view',
            'finance.fees.manage',
            'finance.discounts.view',
            'finance.discounts.manage',
            'finance.invoices.view',
            'finance.invoices.manage',
            'finance.payments.view',
            'finance.payments.manage',
            'finance.refunds.manage',
            'finance.accounts.view',
            'reports.finance.export',
            'academic.years.view',
            'academic.grades.view',
            'academic.sections.view',
            'academic.students.view',
            'academic.enrollments.view',
            'academic.guardians.view',
        ],
    ],
    'guardian' => [
        'display_name_ar' => 'ولي أمر',
        'display_name_en' => 'Guardian',
        'permissions' => [],
    ],
    'student' => [
        'display_name_ar' => 'طالب',
        'display_name_en' => 'Student',
        'permissions' => [],
    ],
];
