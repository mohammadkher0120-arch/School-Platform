<?php

declare(strict_types=1);

namespace App\Enums;

enum NotificationType: string
{
    case MaterialPublished = 'material_published';
    case HomeworkAssigned = 'homework_assigned';
    case HomeworkSubmitted = 'homework_submitted';
    case HomeworkGraded = 'homework_graded';
    case AttendanceAbsent = 'attendance_absent';
    case ExamScheduled = 'exam_scheduled';
    case ExamSubmitted = 'exam_submitted';
    case ExamGraded = 'exam_graded';
    case InvoiceIssued = 'invoice_issued';
    case Announcement = 'announcement';
    case EnrollmentCreated = 'enrollment_created';
    case CourseCompleted = 'course_completed';
}
