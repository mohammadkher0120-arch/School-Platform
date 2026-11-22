<?php

return [
    'version' => 1,
    'group' => 'school',
    // Reserved for the activation command. Exclude from general settings reads and writes.
    'activation_key' => 'security.rbac_activation',

    'permissions' => [
        'school.profile.view' => [
            'display_name_ar' => 'عرض ملف المدرسة',
            'display_name_en' => 'View school profile',
        ],
        'school.profile.update' => [
            'display_name_ar' => 'تحديث ملف المدرسة',
            'display_name_en' => 'Update school profile',
        ],
        'school.settings.view' => [
            'display_name_ar' => 'عرض إعدادات المدرسة',
            'display_name_en' => 'View school settings',
        ],
        'school.settings.update' => [
            'display_name_ar' => 'تحديث إعدادات المدرسة',
            'display_name_en' => 'Update school settings',
        ],
    ],

    'role_permissions' => [
        'school_admin' => [
            'school.profile.view',
            'school.profile.update',
            'school.settings.view',
            'school.settings.update',
        ],
    ],
];
