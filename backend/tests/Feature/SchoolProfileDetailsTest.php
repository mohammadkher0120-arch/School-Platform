<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchoolProfileDetailsTest extends TestCase
{
    use DatabaseTransactions;

    private const URI = '/api/school/profile';

    public function test_registration_and_localization_details_can_be_written_and_read(): void
    {
        $this->actingAs($this->userWith('school.profile.view', 'school.profile.update'), 'web');
        $details = [
            'name' => 'Al Noor School', 'code' => 'ALNOOR-01', 'establishment_year' => 1998, 'timezone' => 'Asia/Dubai',
            'currency_code' => 'AED', 'locale' => 'ar-AE', 'tax_number' => 'TRN-100', 'license_number' => 'LIC-77', 'is_active' => false,
        ];

        $this->putJson(self::URI, $details)->assertCreated();
        $this->getJson(self::URI)->assertOk()->assertJsonPath('data.code', 'ALNOOR-01')->assertJsonPath('data.establishment_year', 1998)
            ->assertJsonPath('data.timezone', 'Asia/Dubai')->assertJsonPath('data.currency_code', 'AED')
            ->assertJsonPath('data.locale', 'ar-AE')->assertJsonPath('data.is_active', false)->assertJsonPath('data.logo_url', null);

        $this->putJson(self::URI, ['code' => null, 'tax_number' => null])->assertOk()->assertJsonPath('data.code', null);
        $this->assertDatabaseHas('school_profile', ['id' => 1, 'code' => null, 'currency_code' => 'AED']);
    }

    public function test_invalid_details_are_rejected(): void
    {
        $this->actingAs($this->userWith('school.profile.update'), 'web');
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'School']);

        foreach ([
            ['code', 'has space'], ['establishment_year', '1998'], ['establishment_year', 1700], ['timezone', 'Mars/Base'],
            ['timezone', null], ['currency_code', 'aed'], ['currency_code', 'AEDX'], ['locale', 'Arabic'], ['is_active', 'yes'],
            ['tax_number', str_repeat('x', 51)], ['license_number', str_repeat('x', 101)],
        ] as [$field, $value]) {
            $this->putJson(self::URI, [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_a_logo_is_uploaded_replaced_and_removed(): void
    {
        Storage::fake('public');
        $this->actingAs($this->userWith('school.profile.view', 'school.profile.update'), 'web');
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'School']);

        $first = $this->postJson(self::URI.'/logo', ['logo' => UploadedFile::fake()->image('first.png', 200, 200)])->assertOk();
        $path = DB::table('school_profile')->value('logo_path');
        Storage::disk('public')->assertExists($path);
        $this->assertSame(Storage::disk('public')->url($path), $first->json('data.logo_url'));
        $this->getJson(self::URI)->assertJsonPath('data.logo_url', $first->json('data.logo_url'));

        $this->postJson(self::URI.'/logo', ['logo' => UploadedFile::fake()->image('second.jpg', 300, 300)])->assertOk();
        Storage::disk('public')->assertMissing($path);
        $replacement = DB::table('school_profile')->value('logo_path');
        Storage::disk('public')->assertExists($replacement);

        $this->deleteJson(self::URI.'/logo')->assertOk()->assertJsonPath('data.logo_url', null);
        Storage::disk('public')->assertMissing($replacement);
        $this->assertNull(DB::table('school_profile')->value('logo_path'));
    }

    public function test_logo_uploads_are_validated_and_need_an_initialized_profile(): void
    {
        Storage::fake('public');
        $this->actingAs($this->userWith('school.profile.update'), 'web');

        $this->postJson(self::URI.'/logo', ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)])->assertConflict();
        DB::table('school_profile')->insert(['id' => 1, 'name' => 'School']);
        foreach ([
            ['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')],
            ['logo' => UploadedFile::fake()->image('big.png', 200, 200)->size(3000)],
            ['logo' => UploadedFile::fake()->image('tiny.png', 10, 10)],
            ['logo' => 'not-a-file'],
            [],
        ] as $body) {
            $this->postJson(self::URI.'/logo', $body)->assertUnprocessable()->assertJsonValidationErrors('logo');
        }
        $this->assertNull(DB::table('school_profile')->value('logo_path'));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_logo_changes_require_the_update_permission(): void
    {
        $this->postJson(self::URI.'/logo', [])->assertUnauthorized();
        $this->actingAs($this->userWith('school.profile.view'), 'web');
        $this->postJson(self::URI.'/logo', [])->assertForbidden();
        $this->deleteJson(self::URI.'/logo')->assertForbidden();
    }

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->forceCreate(['name' => 'profile-'.Str::uuid(), 'display_name_ar' => 'دور اختبار']);
        $user->roles()->attach($role);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->where('name', $name)->first()
                ?? Permission::query()->forceCreate(['name' => $name, 'group' => 'school', 'display_name_ar' => 'صلاحية اختبار']));
        }

        return $user;
    }
}
