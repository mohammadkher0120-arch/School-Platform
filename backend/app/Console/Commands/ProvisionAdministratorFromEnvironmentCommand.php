<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Role;
use App\Services\Users\UserAccountService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * The first administrator on a host with no shell (a free Render service): the container start calls this with
 * INSTITUTE_ADMIN_NAME, INSTITUTE_ADMIN_EMAIL and INSTITUTE_ADMIN_PASSWORD set. It does nothing unless all three are
 * present, and nothing once an administrator exists, so a later restart never touches the account. After the first
 * start, remove INSTITUTE_ADMIN_PASSWORD from the environment: it is not used again.
 */
final class ProvisionAdministratorFromEnvironmentCommand extends Command
{
    protected $signature = 'institute:provision-admin-from-env';

    protected $description = 'Create the first institute administrator from INSTITUTE_ADMIN_* environment variables, once';

    public function handle(UserAccountService $accounts): int
    {
        $name = trim((string) env('INSTITUTE_ADMIN_NAME'));
        $email = trim((string) env('INSTITUTE_ADMIN_EMAIL'));
        $password = (string) env('INSTITUTE_ADMIN_PASSWORD');
        if ($name === '' || $email === '' || $password === '') {
            $this->components->info('No INSTITUTE_ADMIN_* variables set; nothing to provision.');

            return self::SUCCESS;
        }
        $role = Role::query()->where('name', Role::ADMIN)->first();
        if ($role === null) {
            $this->components->error('The roles do not exist yet. Run institute:sync-permissions first.');

            return self::FAILURE;
        }
        if ($role->users()->exists()) {
            $this->components->info('An institute administrator already exists; nothing to do.');

            return self::SUCCESS;
        }

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'password' => ['required', 'string', 'max:72', Password::min(15), 'not_regex:/[\x00-\x1F\x7F]/'],
        ]);
        if ($validator->fails()) {
            // The reasons name the fields, never their values.
            $this->components->error('INSTITUTE_ADMIN_* is invalid: '.implode(' ', $validator->errors()->all()));

            return self::FAILURE;
        }

        $accounts->create(['name' => $name, 'email' => $email, 'password' => $password], [Role::ADMIN]);
        $this->components->info('The institute administrator was created.');

        return self::SUCCESS;
    }
}
