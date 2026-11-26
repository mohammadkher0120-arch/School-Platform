<?php

declare(strict_types=1);

namespace App\Services\Rbac;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Writes config/institute_rbac.php into the database: every permission, the three system roles and exactly their
 * grants. Running it again changes nothing, so it belongs in every deployment.
 */
final class PermissionCatalog
{
    /**
     * @return array{permissions_created: int, permissions_removed: int, roles_created: int, grants_changed: int}
     */
    public function sync(): array
    {
        $permissions = (array) config('institute_rbac.permissions');
        $roles = (array) config('institute_rbac.roles');
        $this->validate($permissions, $roles);

        return DB::transaction(function () use ($permissions, $roles): array {
            // One synchronization at a time. Readers are not blocked.
            DB::statement('LOCK TABLE permissions, roles, permission_role IN SHARE ROW EXCLUSIVE MODE');
            $summary = ['permissions_created' => 0, 'permissions_removed' => 0, 'roles_created' => 0, 'grants_changed' => 0];

            foreach ($permissions as $name => $labels) {
                $permission = Permission::query()->firstOrNew(['name' => $name]);
                $summary['permissions_created'] += $permission->exists ? 0 : 1;
                $permission->fill([
                    'group' => explode('.', $name, 2)[0],
                    'display_name_ar' => $labels['ar'],
                    'display_name_en' => $labels['en'],
                ])->save();
            }
            $summary['permissions_removed'] = Permission::query()->whereNotIn('name', array_keys($permissions))->delete();

            $ids = Permission::query()->pluck('id', 'name');
            foreach ($roles as $name => $definition) {
                $role = Role::query()->firstOrNew(['name' => $name]);
                $summary['roles_created'] += $role->exists ? 0 : 1;
                $role->fill(['display_name_ar' => $definition['ar'], 'display_name_en' => $definition['en'], 'is_system' => true])->save();

                $changes = $role->permissions()->sync(array_map(
                    static fn (string $permission): int => (int) $ids[$permission],
                    $definition['permissions'],
                ));
                $summary['grants_changed'] += count($changes['attached']) + count($changes['detached']);
            }

            return $summary;
        });
    }

    /**
     * @param  array<string, mixed>  $permissions
     * @param  array<string, mixed>  $roles
     */
    private function validate(array $permissions, array $roles): void
    {
        foreach ($roles as $name => $definition) {
            $unknown = array_diff($definition['permissions'] ?? [], array_keys($permissions));
            if ($unknown !== []) {
                throw new InvalidArgumentException("Role {$name} grants unknown permissions: ".implode(', ', $unknown));
            }
        }
    }
}
