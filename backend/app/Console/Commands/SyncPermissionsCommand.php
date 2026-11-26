<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Rbac\PermissionCatalog;
use Illuminate\Console\Command;

/**
 * Writes the permission catalog and the three system roles from config/institute_rbac.php. Idempotent: run it after
 * every deployment that changes the catalog.
 */
final class SyncPermissionsCommand extends Command
{
    protected $signature = 'institute:sync-permissions';

    protected $description = 'Synchronize permissions and the institute_admin, teacher and student roles with config/institute_rbac.php';

    public function handle(PermissionCatalog $catalog): int
    {
        $summary = $catalog->sync();
        foreach ($summary as $label => $count) {
            $this->components->twoColumnDetail(str_replace('_', ' ', $label), (string) $count);
        }
        $this->components->info('The permission catalog is synchronized.');

        return self::SUCCESS;
    }
}
