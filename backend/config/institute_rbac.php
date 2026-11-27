<?php

declare(strict_types=1);

/*
| The permission catalog and the three system roles. institute:sync-permissions writes exactly this state into the
| database and is safe to run on every deployment. Object-level scope (which groups, which students) is decided by the
| policies; a permission only says which kind of action a role may take at all.
*/

return [
    'permissions' => [
        'courses.view' => ['ar' => 'عرض الدورات', 'en' => 'View courses'],
        'courses.manage' => ['ar' => 'إدارة الدورات', 'en' => 'Manage courses'],
        'groups.view' => ['ar' => 'عرض المجموعات', 'en' => 'View groups'],
        'groups.manage' => ['ar' => 'إدارة كل المجموعات', 'en' => 'Manage all groups'],
        'teachers.manage' => ['ar' => 'إدارة الأساتذة', 'en' => 'Manage teachers'],
        'students.view' => ['ar' => 'عرض الطلاب', 'en' => 'View students'],
        'students.manage' => ['ar' => 'إدارة الطلاب', 'en' => 'Manage students'],
        'enrollments.manage' => ['ar' => 'إدارة التسجيل في المجموعات', 'en' => 'Manage enrollments'],
        'materials.view' => ['ar' => 'عرض المحاضرات والمواد', 'en' => 'View materials'],
        'materials.manage' => ['ar' => 'إدارة المحاضرات والمواد', 'en' => 'Manage materials'],
        'homework.view' => ['ar' => 'عرض الوظائف', 'en' => 'View homework'],
        'homework.manage' => ['ar' => 'إدارة الوظائف وتصحيحها', 'en' => 'Manage and grade homework'],
        'homework.submit' => ['ar' => 'تسليم الوظائف', 'en' => 'Submit homework'],
        'attendance.view' => ['ar' => 'عرض الحضور', 'en' => 'View attendance'],
        'attendance.manage' => ['ar' => 'تسجيل الحضور وتصحيحه', 'en' => 'Record and correct attendance'],
        'exams.view' => ['ar' => 'عرض الامتحانات والدرجات', 'en' => 'View exams and marks'],
        'exams.manage' => ['ar' => 'إدارة الامتحانات ورصد الدرجات', 'en' => 'Manage exams and marks'],
        'exams.take' => ['ar' => 'تقديم الامتحانات الإلكترونية', 'en' => 'Take online exams'],
        'chat.use' => ['ar' => 'استخدام المحادثات', 'en' => 'Use chat'],
        'chat.moderate' => ['ar' => 'الإشراف على كل المحادثات', 'en' => 'Moderate all conversations'],
        'finance.manage' => ['ar' => 'إدارة الفواتير والدفعات', 'en' => 'Manage invoices and payments'],
        'finance.view_own' => ['ar' => 'عرض الحساب المالي الشخصي', 'en' => 'View own financial account'],
        'settings.manage' => ['ar' => 'إدارة ملف المعهد', 'en' => 'Manage the institute profile'],
        'users.manage' => ['ar' => 'إدارة المستخدمين', 'en' => 'Manage users'],
        'announcements.publish' => ['ar' => 'نشر الإعلانات', 'en' => 'Publish announcements'],
    ],

    'roles' => [
        'institute_admin' => [
            'ar' => 'مدير المعهد',
            'en' => 'Institute administrator',
            'permissions' => [
                'courses.view', 'courses.manage', 'groups.view', 'groups.manage', 'teachers.manage',
                'students.view', 'students.manage', 'enrollments.manage', 'materials.view', 'materials.manage',
                'homework.view', 'homework.manage', 'attendance.view', 'attendance.manage', 'exams.view', 'exams.manage',
                'chat.use', 'chat.moderate', 'finance.manage', 'settings.manage', 'users.manage', 'announcements.publish',
            ],
        ],
        'teacher' => [
            'ar' => 'أستاذ',
            'en' => 'Teacher',
            'permissions' => [
                'courses.view', 'groups.view', 'students.view', 'materials.view', 'materials.manage',
                'homework.view', 'homework.manage', 'attendance.view', 'attendance.manage', 'exams.view', 'exams.manage',
                'chat.use', 'announcements.publish',
            ],
        ],
        'student' => [
            'ar' => 'طالب',
            'en' => 'Student',
            'permissions' => [
                'courses.view', 'groups.view', 'materials.view', 'homework.view', 'homework.submit',
                'attendance.view', 'exams.view', 'exams.take', 'chat.use', 'finance.view_own',
            ],
        ],
    ],
];
