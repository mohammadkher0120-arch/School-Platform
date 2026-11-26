<?php

declare(strict_types=1);

namespace App\Services\People;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Exceptions\ConflictException;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Users\UserAccountService;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class StudentService
{
    public function __construct(
        private readonly UserAccountService $accounts,
        private readonly AccessScope $scope,
    ) {}

    /**
     * One keyset page of the students the account may read, ordered by name.
     *
     * @param  array{after_id: int|null, status: string|null, group_id: string|null, search: string|null}  $filters
     * @return Collection<int, Student>
     */
    public function list(User $user, array $filters): Collection
    {
        $query = $this->scope->visibleStudents($user)->with('user')
            ->when($filters['status'] !== null, fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['group_id'] !== null, fn (Builder $q) => $q->whereHas('enrollments', fn (Builder $e) => $e
                ->where('group_id', (int) $filters['group_id'])
                ->whereIn('status', AccessScope::accessStatuses())))
            ->when($filters['search'] !== null, fn (Builder $q) => $q->where(fn (Builder $match) => $match
                ->whereRaw('lower(full_name) like ?', [Keyset::contains((string) $filters['search'])])
                ->orWhereRaw('lower(student_number) like ?', [Keyset::contains((string) $filters['search'])])));
        Keyset::apply($query, $filters['after_id'], 'students', ['full_name' => 'asc']);

        return $query->get();
    }

    /**
     * Create the record and, when login details are given, its student account in the same transaction.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array{email: string, password: string}|null  $account
     */
    public function create(array $attributes, ?array $account): Student
    {
        return DB::transaction(function () use ($attributes, $account): Student {
            $student = new Student($attributes);
            if ($account !== null) {
                $user = $this->accounts->create(
                    ['name' => $attributes['full_name'], 'email' => $account['email'], 'password' => $account['password']],
                    [Role::STUDENT],
                );
                $student->user_id = $user->id;
            }
            $student->save();

            return $student->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Student $student, array $attributes): Student
    {
        return DB::transaction(function () use ($student, $attributes): Student {
            $locked = Student::query()->lockForUpdate()->findOrFail($student->id);
            $locked->fill($attributes);
            if (array_key_exists('status', $attributes)) {
                $locked->status = StudentStatus::from($attributes['status']);
            }
            $locked->save();

            return $locked;
        });
    }

    /**
     * Archive a student who no longer attends. Active enrollments must be withdrawn or completed first.
     */
    public function archive(Student $student): Student
    {
        return DB::transaction(function () use ($student): Student {
            $locked = Student::query()->lockForUpdate()->findOrFail($student->id);
            if ($locked->enrollments()->where('status', EnrollmentStatus::Active->value)->exists()) {
                throw new ConflictException(
                    'The student still has active enrollments. Withdraw or complete them before archiving.',
                    'student_has_active_enrollments',
                    ['student_id' => $locked->id],
                );
            }
            $locked->status = StudentStatus::Archived;
            $locked->save();

            return $locked;
        });
    }
}
