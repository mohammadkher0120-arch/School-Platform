<?php

declare(strict_types=1);

namespace App\Services\People;

use App\Models\Role;
use App\Models\Teacher;
use App\Services\Users\UserAccountService;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TeacherService
{
    public function __construct(private readonly UserAccountService $accounts) {}

    /**
     * @param  array{after_id: int|null, is_active: string|null, search: string|null}  $filters
     * @return Collection<int, Teacher>
     */
    public function list(array $filters): Collection
    {
        $query = Teacher::query()->with('user')->withCount('groups')
            ->when($filters['is_active'] !== null, fn (Builder $q) => $q->where('is_active', $filters['is_active'] === 'true'))
            ->when($filters['search'] !== null, fn (Builder $q) => $q->whereRaw('lower(full_name) like ?', [Keyset::contains((string) $filters['search'])]));
        Keyset::apply($query, $filters['after_id'], 'teachers', ['full_name' => 'asc']);

        return $query->get();
    }

    /**
     * Create the profile and, when login details are given, its teacher account in the same transaction.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array{email: string, password: string}|null  $account
     */
    public function create(array $attributes, ?array $account): Teacher
    {
        return DB::transaction(function () use ($attributes, $account): Teacher {
            $teacher = new Teacher($attributes);
            if ($account !== null) {
                $user = $this->accounts->create(
                    ['name' => $attributes['full_name'], 'email' => $account['email'], 'password' => $account['password']],
                    [Role::TEACHER],
                );
                $teacher->user_id = $user->id;
            }
            $teacher->save();

            return $teacher->load('user');
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Teacher $teacher, array $attributes): Teacher
    {
        $teacher->fill($attributes)->save();

        return $teacher->load('user');
    }
}
