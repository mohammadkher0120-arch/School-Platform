<?php

declare(strict_types=1);

namespace App\Services\Groups;

use App\Models\Group;
use App\Models\Student;
use App\Services\Access\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Lines up the students of a group with the records they hold for one item. A student who left the group but already
 * has a record stays on the roster, so nothing recorded ever disappears from view.
 */
final class GroupRoster
{
    /**
     * @param  Collection<int, Model>  $records  records carrying a student_id
     * @return list<RosterEntry>
     */
    public function build(Group $group, Collection $records, ?int $onlyStudentId = null): array
    {
        $byStudent = $records->keyBy('student_id');
        $students = Student::withTrashed()
            ->where(fn (Builder $query) => $query
                ->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                    ->where('group_id', $group->id)
                    ->whereIn('status', AccessScope::accessStatuses()))
                ->orWhereIn('id', $byStudent->keys()->all()))
            ->when($onlyStudentId !== null, fn (Builder $query) => $query->whereKey($onlyStudentId))
            ->orderBy('full_name')
            ->orderBy('id')
            ->get();

        return $students->map(static fn (Student $student): RosterEntry => new RosterEntry($student, $byStudent->get($student->id)))
            ->values()
            ->all();
    }
}
