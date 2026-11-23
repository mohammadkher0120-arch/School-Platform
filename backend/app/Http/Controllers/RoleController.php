<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    use RespondsWithJson;

    public function index(): JsonResponse
    {
        $roles = Role::query()->with('permissions:id,name')->orderBy('name')->get();

        return $this->respond($roles->map($this->roleData(...))->all());
    }

    public function show(string $role): JsonResponse
    {
        return $this->respond($this->roleData($this->findRole($role)->load('permissions:id,name')));
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $attributes = $request->validated();

        $role = DB::transaction(function () use ($attributes): Role {
            $role = new Role($attributes);
            $role->name = $attributes['name'];
            $role->is_system = false;
            $role->save();
            $role->permissions()->sync($this->permissionIds($attributes['permissions']));

            return $role->load('permissions:id,name');
        });

        return $this->respond($this->roleData($role), 201);
    }

    public function update(UpdateRoleRequest $request, string $role): JsonResponse
    {
        $attributes = $request->validated();

        $record = DB::transaction(function () use ($attributes, $role): Role {
            $record = $this->findRole($role, lock: true);
            abort_if($record->is_system, 409, 'System roles cannot be changed through the API.');

            $record->fill($attributes);
            $record->save();
            if (array_key_exists('permissions', $attributes)) {
                $record->permissions()->sync($this->permissionIds($attributes['permissions']));
            }

            return $record->load('permissions:id,name');
        });

        return $this->respond($this->roleData($record));
    }

    public function destroy(string $role): Response|JsonResponse
    {
        DB::transaction(function () use ($role): void {
            $record = $this->findRole($role, lock: true);
            abort_if($record->is_system, 409, 'System roles cannot be deleted through the API.');
            $this->conflictIf($record->users()->exists(), 'A role with members cannot be deleted.');
            $record->permissions()->detach();
            $record->delete();
        });

        return response()->noContent();
    }

    private function findRole(string $id, bool $lock = false): Role
    {
        $query = Role::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        $role = $query->find($this->identifier($id));
        abort_if($role === null, 404, 'The role was not found.');

        return $role;
    }

    /**
     * @param  list<string>  $names
     * @return list<int>
     */
    private function permissionIds(array $names): array
    {
        return Permission::query()->whereIn('name', $names)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    private function conflictIf(bool $condition, string $message): void
    {
        if ($condition) {
            $this->conflict($message);
        }
    }

    private function roleData(Role $role): array
    {
        return [
            'id' => (string) $role->getKey(),
            'name' => $role->name,
            'display_name_ar' => $role->display_name_ar,
            'display_name_en' => $role->display_name_en,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
        ];
    }
}
