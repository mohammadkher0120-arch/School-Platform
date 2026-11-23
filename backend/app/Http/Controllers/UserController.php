<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\SyncUserRolesRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use App\Services\UserAdministration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly UserAdministration $administration) {}

    public function index(Request $request): JsonResponse
    {
        $query = User::query()->with('roles:id,name')->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if (($afterId = $this->afterId($request)) !== null) {
            $query->where('id', '>', $afterId);
        }

        return $this->page($query->get(), $this->userData(...));
    }

    public function show(string $user): JsonResponse
    {
        return $this->respond($this->userData($this->findUser($user)->load('roles:id,name')));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $roleIds = $this->administration->assignableRoleIds($attributes['roles'] ?? []);

        $user = DB::transaction(function () use ($attributes, $roleIds): User {
            $user = new User(['name' => $attributes['name'], 'email' => $attributes['email'], 'password' => $attributes['password']]);
            $user->save();
            $user->roles()->sync($roleIds);

            return $user->load('roles:id,name');
        });

        return $this->respond($this->userData($user), 201);
    }

    public function update(UpdateUserRequest $request, string $user): JsonResponse
    {
        $attributes = $request->validated();
        $actor = $request->user('web');

        $record = DB::transaction(function () use ($attributes, $user, $actor): User {
            $record = $this->findUser($user, lock: true);
            $protected = $this->administration->isProtected($record);
            if (array_key_exists('is_active', $attributes) && $attributes['is_active'] === false) {
                abort_if($protected, 409, 'The school administrator account cannot be disabled through the API.');
                abort_if($record->is($actor), 409, 'You cannot disable your own account.');
            }
            abort_if($protected && ! $record->is($actor) && array_key_exists('password', $attributes), 409, 'The school administrator password cannot be changed through the API.');

            $record->fill(array_intersect_key($attributes, array_flip(['name', 'email', 'password'])));
            if (array_key_exists('is_active', $attributes)) {
                $record->is_active = $attributes['is_active'];
            }
            if ($record->isDirty()) {
                $record->save();
            }
            // Disabling the account or changing its password ends every browser session of that user.
            if ($record->wasChanged('password') || ($record->wasChanged('is_active') && ! $record->is_active)) {
                $this->administration->revokeSessions($record);
            }

            return $record->load('roles:id,name');
        });

        return $this->respond($this->userData($record));
    }

    public function syncRoles(SyncUserRolesRequest $request, string $user): JsonResponse
    {
        $roleIds = $this->administration->assignableRoleIds($request->validated('roles'));

        $record = DB::transaction(function () use ($user, $roleIds): User {
            $record = $this->findUser($user, lock: true);
            abort_if($this->administration->isProtected($record), 409, 'The roles of the school administrator cannot be changed through the API.');
            $record->roles()->sync($roleIds);

            return $record->load('roles:id,name');
        });

        return $this->respond($this->userData($record));
    }

    private function findUser(string $id, bool $lock = false): User
    {
        $query = User::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        $user = $query->find($this->identifier($id));
        abort_if($user === null, 404, 'The user was not found.');

        return $user;
    }

    private function userData(User $user): array
    {
        return [
            'id' => (string) $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'roles' => $user->roles->pluck('name')->sort()->values()->all(),
        ];
    }
}
