<?php

namespace Tests\Feature\Schema;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PostgresSchemaInvariantTestCase;

class UserEmailConstraintTest extends PostgresSchemaInvariantTestCase
{
    public function test_rejects_an_email_that_differs_only_by_letter_case(): void
    {
        $email = 'case-'.Str::uuid().'@example.test';
        $this->insertUser($email);

        $this->assertUniqueViolation(
            fn () => $this->insertUser(Str::upper($email)),
            'uq_users_email_lower',
        );
    }

    public function test_still_accepts_different_addresses(): void
    {
        $this->insertUser('first-'.Str::uuid().'@example.test');
        $this->insertUser('second-'.Str::uuid().'@example.test');

        $this->assertTrue(true);
    }

    private function insertUser(string $email): void
    {
        DB::table('users')->insert([
            'name' => 'Email constraint test user',
            'email' => $email,
            'password' => 'not-a-real-hash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
