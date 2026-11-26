<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\Rbac\PermissionCatalog;
use Illuminate\Database\Seeder;

/**
 * The state every deployment needs: the permission catalog and the three system roles. Sample data is seeded
 * separately with DemoInstituteSeeder.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(PermissionCatalog $catalog): void
    {
        $catalog->sync();
    }
}
