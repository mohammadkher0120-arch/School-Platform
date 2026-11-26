<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Exceptions\ProtectedAccountException;
use App\Models\Role;
use App\Models\User;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Login accounts and their role membership.
 */
final class UserAccountService
{
    /**
     * @param  array{after_id: int|null, role: string|null, is_active: string|null, search: string|null}  $filters
     * @return Collection<int, User>
     */
    public function list(array $filters): Collection
    {
        $query = User::query()->with('roles')
            ->when($filters['role'] !== null, fn (Builder $q) => $q->whereHas('roles', fn (Builder $r) => $r->where('roles.name', $filters['role'])))
            ->when($filters['is_active'] !== null, fn (Builder $q) => $q->where('is_active', $filters['is_active'] === 'true'))
            ->when($filters['search'] !== null, fn (Builder $q) => $q->where(fn (Builder $match) => $match
                ->whereRaw('lower(name) like ?', [Keyset::contains((string) $filters['search'])])
                ->orWhereRaw('lower(email) like ?', [Keyset::contains((string) $filters['search'])])));
        Keyset::apply($query, $filters['after_id'], 'users', ['name' => 'asc']);

        return $query->get();
    }

    /**
     * @param  array{name: string, email: string, password: string, is_active?: bool}  $attributes
     * @param  list<string>  $roles
     */
    public function create(array $attributes, array $roles): User
    {
        return DB::transaction(function () use ($attributes, $roles): User {
            $user = new User(['name' => $attributes['name'], 'email' => $attributes['email'], 'password' => $attributes['password']]);
            $user->is_active = $attributes['is_active'] ?? true;
            $user->save();
            $user->roles()->sync($this->roleIds($roles));

            return $user->load('roles');
        });
    }

    /**
     * @param  array{name?: string, email?: string, password?: string, is_active?: bool, roles?: list<string>}  $attributes
     * @param  string|null  $actorSessionId  the session that made the change, kept when the actor edits themselves
     */
    public function update(User $actor, User $user, array $attributes, ?string $actorSessionId = null): User
    {
        return DB::transaction(function () use ($actor, $user, $attributes, $actorSessionId): User {
            $record = User::query()->lockForUpdate()->findOrFail($user->id);
            $isSelf = $record->is($actor);

            if ($isSelf && ($attributes['is_active'] ?? true) === false) {
                throw new ProtectedAccountException(['user_id' => $record->id]);
            }
            if ($isSelf && array_key_exists('roles', $attributes) && ! in_array(Role::ADMIN, $attributes['roles'], true)
                && $record->hasRole(Role::ADMIN)) {
                throw new ProtectedAccountException(['user_id' => $record->id]);
            }

            $record->fill(array_intersect_key($attributes, array_flip(['name', 'email', 'password'])));
            if (array_key_exists('is_active', $attributes)) {
                $record->is_active = $attributes['is_active'];
            }
            $record->save();

            if (array_key_exists('roles', $attributes)) {
                $record->roles()->sync($this->roleIds($attributes['roles']));
                $record->forgetPermissions();
            }
            // A new password or a disabled account ends every browser session of that user.
            if ($record->wasChanged('password') || ($record->wasChanged('is_active') && ! $record->is_active)) {
                $this->revokeSessions($record, $isSelf ? $actorSessionId : null);
            }

            return $record->load('roles');
        });
    }

    /**
     * Remove every browser session of the account, optionally keeping one.
     */
    public function revokeSessions(User $user, ?string $except = null): void
    {
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($except !== null, fn ($query) => $query->where('id', '!=', $except))
            ->delete();
    }

    /**
     * @param  list<string>  $names
     * @return list<int>
     */
    private function roleIds(array $names): array
    {
        return Role::query()->whereIn('name', $names)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }
}
