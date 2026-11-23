<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed reference data that is safe on any school database.
     *
     * The permission catalog and the initial administrator are managed by the school:upgrade-permissions
     * and school:provision-admin commands, so no accounts or credentials are created here.
     */
    public function run(): void
    {
        $this->call(DefaultRolesSeeder::class);
    }
}
