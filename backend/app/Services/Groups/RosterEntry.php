<?php

declare(strict_types=1);

namespace App\Services\Groups;

use App\Models\Student;
use Illuminate\Database\Eloquent\Model;

/**
 * One student of a group with the record they have for something (a submission, an attendance record, a mark), or
 * null when nothing was recorded yet.
 */
final readonly class RosterEntry
{
    public function __construct(
        public Student $student,
        public ?Model $record,
    ) {}
}
