<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DefaultRolesSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $permissions = Permission::query()->pluck('id', 'name');

            foreach ((array) config('school_roles') as $name => $template) {
                if ($name === Role::ADMINISTRATOR) {
                    continue;
                }

                $role = Role::query()->where('name', $name)->first();
                if ($role === null) {
                    $role = new Role([
                        'display_name_ar' => $template['display_name_ar'],
                        'display_name_en' => $template['display_name_en'] ?? null,
                    ]);
                    $role->name = $name;
                    $role->is_system = false;
                    $role->save();
                }

                $missing = array_values(array_diff($template['permissions'], $permissions->keys()->all()));
                if ($missing !== []) {
                    $this->command?->warn("Role {$name} skipped permissions that are not installed yet: ".implode(', ', $missing));
                }

                $ids = $permissions->only($template['permissions'])->values()->all();
                $role->permissions()->syncWithoutDetaching($ids);
            }
        });
    }
}
