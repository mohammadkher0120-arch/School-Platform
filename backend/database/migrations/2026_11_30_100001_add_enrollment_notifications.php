<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two student notifications: a seat in a group was taken for them (`enrollment_created`), and they completed a
 * course, so its certificate is ready (`course_completed`).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE notifications DROP CONSTRAINT chk_notifications_type;
            ALTER TABLE notifications ADD CONSTRAINT chk_notifications_type CHECK (type IN (
                'material_published', 'homework_assigned', 'homework_submitted', 'homework_graded', 'attendance_absent',
                'exam_scheduled', 'exam_submitted', 'exam_graded', 'invoice_issued', 'announcement',
                'enrollment_created', 'course_completed'
            ));
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DELETE FROM notifications WHERE type IN ('enrollment_created', 'course_completed');
            ALTER TABLE notifications DROP CONSTRAINT chk_notifications_type;
            ALTER TABLE notifications ADD CONSTRAINT chk_notifications_type CHECK (type IN (
                'material_published', 'homework_assigned', 'homework_submitted', 'homework_graded', 'attendance_absent',
                'exam_scheduled', 'exam_submitted', 'exam_graded', 'invoice_issued', 'announcement'
            ));
            SQL);
    }
};
