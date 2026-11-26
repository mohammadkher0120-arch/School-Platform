<?php

declare(strict_types=1);

namespace App\Services\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Exceptions\ConflictException;
use App\Exceptions\EnrollmentTransitionException;
use App\Exceptions\GroupFullException;
use App\Exceptions\GroupNotOpenException;
use App\Exceptions\StudentNotActiveException;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Student;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Seats in groups. The group row is locked while seats are counted, so two concurrent enrollments can never
 * overfill it.
 */
final class EnrollmentService
{
    /**
     * @param  array{after_id: int|null, status: string|null}  $filters
     * @return Collection<int, Enrollment>
     */
    public function listForGroup(Group $group, array $filters): Collection
    {
        $query = Enrollment::query()->where('group_id', $group->id)->with('student');
        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }
        Keyset::apply($query, $filters['after_id'], 'enrollments', ['id' => 'asc']);

        return $query->get();
    }

    /**
     * @param  array{student_id: int, agreed_price?: string|null, enrolled_at?: string|null, notes?: string|null}  $attributes
     */
    public function enroll(Group $group, array $attributes): Enrollment
    {
        return DB::transaction(function () use ($group, $attributes): Enrollment {
            $locked = Group::query()->with('course')->lockForUpdate()->findOrFail($group->id);
            $context = ['group_id' => $locked->id, 'student_id' => (int) $attributes['student_id']];

            if (! $locked->status->acceptsEnrollments()) {
                throw new GroupNotOpenException($context);
            }
            $student = Student::query()->lockForUpdate()->findOrFail($attributes['student_id']);
            if ($student->status !== StudentStatus::Active) {
                throw new StudentNotActiveException($context);
            }
            if ($locked->activeEnrollments()->where('student_id', $student->id)->exists()) {
                throw new ConflictException('The student is already actively enrolled in this group.', 'already_enrolled', $context);
            }
            if ($locked->activeEnrollments()->count() >= $locked->capacity) {
                throw new GroupFullException($context);
            }

            return Enrollment::query()->create([
                'student_id' => $student->id,
                'group_id' => $locked->id,
                'agreed_price' => $attributes['agreed_price'] ?? $locked->course->default_price,
                'enrolled_at' => $attributes['enrolled_at'] ?? CarbonImmutable::today()->toDateString(),
                'notes' => $attributes['notes'] ?? null,
            ]);
        });
    }

    /**
     * Withdraw or complete an active enrollment, or update its notes.
     *
     * @param  array{status?: string, withdrawn_at?: string|null, notes?: string|null}  $attributes
     */
    public function update(Enrollment $enrollment, array $attributes): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $attributes): Enrollment {
            $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);

            if (array_key_exists('status', $attributes)) {
                $target = EnrollmentStatus::from($attributes['status']);
                if ($locked->status !== EnrollmentStatus::Active || $target === EnrollmentStatus::Active) {
                    throw new EnrollmentTransitionException(['enrollment_id' => $locked->id]);
                }
                $locked->status = $target;
                if ($target === EnrollmentStatus::Withdrawn) {
                    $withdrawnAt = CarbonImmutable::parse($attributes['withdrawn_at'] ?? CarbonImmutable::today());
                    $locked->withdrawn_at = $withdrawnAt->lessThan($locked->enrolled_at) ? $locked->enrolled_at : $withdrawnAt;
                }
            }
            if (array_key_exists('notes', $attributes)) {
                $locked->notes = $attributes['notes'];
            }
            $locked->save();

            return $locked;
        });
    }
}
