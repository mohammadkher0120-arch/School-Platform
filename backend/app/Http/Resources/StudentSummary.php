<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Student;

/**
 * The few student fields shown next to records of other kinds.
 */
final class StudentSummary
{
    /**
     * @return array{id: int, student_number: string, full_name: string}
     */
    public static function of(Student $student): array
    {
        return ['id' => $student->id, 'student_number' => $student->student_number, 'full_name' => $student->full_name];
    }
}
