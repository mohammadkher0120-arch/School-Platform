<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Role;
use App\Services\Users\UserAccountService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates the first institute administrator of a new deployment. It asks for the details interactively, never on the
 * command line, and refuses once an administrator exists: later administrators are created from the API.
 */
final class ProvisionAdministratorCommand extends Command
{
    protected $signature = 'institute:provision-admin
                            {--expected-database= : The exact name of this deployment database, checked against the live session}';

    protected $description = 'Interactively create the first institute administrator of this deployment';

    public function handle(UserAccountService $accounts): int
    {
        if (! $this->input->isInteractive()) {
            return $this->refuse('Provisioning needs an interactive terminal for the hidden password prompt.');
        }
        $expected = (string) $this->option('expected-database');
        if ($expected === '' || DB::connection()->selectOne('SELECT current_database() AS db')?->db !== $expected) {
            return $this->refuse('Pass --expected-database with the exact name of the database this command will write to.');
        }
        $role = Role::query()->where('name', Role::ADMIN)->first();
        if ($role === null) {
            return $this->refuse('The roles do not exist yet. Run institute:sync-permissions first.');
        }
        if ($role->users()->exists()) {
            return $this->refuse('An institute administrator already exists. Create further accounts from the application.');
        }

        $name = trim((string) $this->ask('Administrator name'));
        $email = trim((string) $this->ask('Administrator email'));
        $password = (string) $this->secret('Password (at least 15 characters)');
        $confirmation = (string) $this->secret('Repeat the password');

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'password' => ['required', 'string', 'max:72', Password::min(15), 'not_regex:/[\x00-\x1F\x7F]/'],
        ]);
        if ($validator->fails()) {
            return $this->refuse(implode(' ', $validator->errors()->all()));
        }
        if (! hash_equals($password, $confirmation)) {
            return $this->refuse('The passwords do not match.');
        }
        if (! $this->confirm("Create the administrator {$email} in {$expected}?", false)) {
            return $this->refuse('Provisioning was not confirmed.');
        }

        $accounts->create(['name' => $name, 'email' => $email, 'password' => $password], [Role::ADMIN]);
        $this->components->info('The institute administrator was created.');

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
