<?php

namespace App\Console\Commands;

use App\Console\Concerns\VerifiesSchoolDatabase;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

class ProvisionSchoolAdministratorCommand extends Command
{
    use VerifiesSchoolDatabase;

    protected $signature = 'school:provision-admin
                            {--connection= : Explicitly select the pgsql connection}
                            {--expected-database= : Exact name of this school deployment database}';

    protected $description = 'Interactively provision the first school administrator in an explicitly verified PostgreSQL database';

    private const ROLE = 'school_admin';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            return $this->refuse('Provisioning requires interactive confirmation and hidden password prompts.');
        }

        $expectedDatabase = $this->option('expected-database');
        $config = config('database.connections.pgsql');

        if ($this->option('connection') !== 'pgsql' || ! $this->isExpectedConfiguration($config, $expectedDatabase)) {
            return $this->refuse('Select --connection=pgsql and supply the exact configured database with --expected-database.');
        }

        try {
            $connection = DB::connection('pgsql');

            if (! $this->isExpectedConfiguration($connection->getConfig(), $expectedDatabase)
                || $connection->getConfig('host') !== $config['host']
                || ! $this->matchesLiveTarget($connection, $config)) {
                return $this->refuse('The live PostgreSQL session does not match the approved target.');
            }

            if (! $this->hasRequiredSchema($connection)) {
                return $this->refuse('The required public schema for administrator provisioning is missing.');
            }

            $this->info("Verified PostgreSQL database {$expectedDatabase} on {$config['host']}:5432 (schema public).");

            $name = trim((string) $this->ask('Administrator name'));
            $email = trim((string) $this->ask('Administrator email'));

            if (Validator::make(compact('name', 'email'), [
                'name' => ['required', 'string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'],
                'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc'],
            ])->fails()) {
                return $this->refuse('Enter a valid administrator name and email address.');
            }

            if (! $this->confirm("Provision the first school administrator in {$expectedDatabase}?", false)) {
                return $this->refuse('Administrator provisioning was not confirmed.');
            }

            $password = $this->secret('Administrator password (at least 15 characters and at most 72 bytes)', false);
            $confirmation = $this->secret('Confirm administrator password', false);

            if (! is_string($password) || ! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
                return $this->refuse('Password confirmation does not match.');
            }

            if (strlen($password) > 72 || Validator::make(['password' => $password], [
                'password' => ['required', 'string', Password::min(15), 'not_regex:/[\x00-\x1F\x7F]/'],
            ])->fails()) {
                return $this->refuse('Use a password of at least 15 characters and at most 72 bytes without control characters.');
            }

            $hash = Hash::make($password);
            unset($password, $confirmation);

            $error = $connection->transaction(function () use ($connection, $config, $name, $email, $hash): ?string {
                if (! $this->matchesLiveTarget($connection, $config)) {
                    return 'The PostgreSQL session changed before provisioning.';
                }

                // Serialize first-time checks and inserts with other writers to these tables.
                $connection->statement('LOCK TABLE public.users, public.roles, public.role_user, public.permission_role IN SHARE ROW EXCLUSIVE MODE NOWAIT');
                $connection->statement('SET LOCAL row_security = off');

                $role = $connection->table('public.roles')->where('name', self::ROLE)->first(['id', 'is_system']);

                if ($role && $connection->table('public.role_user')->where('role_id', $role->id)->exists()) {
                    return 'An initial school administrator already exists.';
                }

                // An empty users table under the lock also guarantees that the proposed email is unused.
                if ($connection->table('public.users')->exists() || $connection->table('public.role_user')->exists()) {
                    return 'Existing accounts or role assignments prevent first-time provisioning.';
                }

                if ($role && ($role->is_system !== true || $connection->table('public.permission_role')->where('role_id', $role->id)->exists())) {
                    return 'The existing school_admin role is in an ambiguous state.';
                }

                $roleId = $role->id ?? $connection->table('public.roles')->insertGetId([
                    'name' => self::ROLE,
                    'display_name_ar' => 'مدير المدرسة',
                    'display_name_en' => 'School Administrator',
                    'is_system' => true,
                ]);

                $now = now();
                $userId = $connection->table('public.users')->insertGetId([
                    'name' => $name,
                    'email' => $email,
                    'password' => $hash,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $assigned = $connection->table('public.role_user')
                    ->where('user_id', $userId)
                    ->where('role_id', $roleId);

                if (! $assigned->insert(['user_id' => $userId, 'role_id' => $roleId]) || ! $assigned->exists()) {
                    throw new \RuntimeException('The initial role assignment could not be stored.');
                }

                return null;
            });

            if ($error !== null) {
                return $this->refuse($error);
            }
        } catch (QueryException $exception) {
            return $this->refuse($exception->getCode() === '55P03'
                ? 'The provisioning tables are locked by another session. No administrator was created.'
                : 'Administrator provisioning failed during a database operation.');
        } catch (Throwable) {
            return $this->refuse('Administrator provisioning could not be completed.');
        }

        $this->info('The initial school administrator was provisioned.');

        return self::SUCCESS;
    }

    private function hasRequiredSchema(Connection $connection): bool
    {
        $schema = $connection->getSchemaBuilder();

        foreach ([
            'public.users' => ['id', 'name', 'email', 'password', 'created_at', 'updated_at'],
            'public.roles' => ['id', 'name', 'display_name_ar', 'display_name_en', 'is_system', 'created_at', 'updated_at'],
            'public.role_user' => ['user_id', 'role_id', 'assigned_at'],
            'public.permission_role' => ['role_id', 'permission_id'],
        ] as $table => $columns) {
            if (! $schema->hasTable($table) || ! $schema->hasColumns($table, $columns)) {
                return false;
            }
        }

        return true;
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
