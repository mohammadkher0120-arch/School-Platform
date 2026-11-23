<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class AdmissionTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const PATH = '/api/academic/admissions';

    public function test_an_application_is_submitted_reviewed_and_decided(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.view', 'academic.admissions.manage'), 'web');

        $created = $this->postJson(self::PATH, $this->payload($w, ['student_name_ar' => ' سامي ', 'gender' => 'male']))->assertCreated()
            ->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.student_name_ar', 'سامي');
        $id = $created->json('data.id');
        $this->assertMatchesRegularExpression('/\AADM-\d{4}-\d{6}\z/', $created->json('data.application_number'));
        $second = $this->postJson(self::PATH, $this->payload($w))->assertCreated()->json('data.application_number');
        $this->assertNotSame($created->json('data.application_number'), $second);

        $this->patchJson(self::PATH.'/'.$id, ['guardian_phone' => '0791234567', 'birth_date' => '2018-03-04'])->assertOk()
            ->assertJsonPath('data.guardian_phone', '0791234567')->assertJsonPath('data.birth_date', '2018-03-04');
        $this->postJson(self::PATH."/$id/status", ['status' => 'accepted'])->assertConflict()
            ->assertExactJson(['message' => 'An application that is submitted cannot become accepted.']);
        $this->postJson(self::PATH."/$id/status", ['status' => 'under_review'])->assertOk()->assertJsonPath('data.decided_at', null);
        $accepted = $this->postJson(self::PATH."/$id/status", ['status' => 'accepted', 'notes' => ' passed the interview '])->assertOk()
            ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.decision_notes', 'passed the interview');
        $this->assertNotNull($accepted->json('data.decided_at'));

        // A decided application can no longer be edited.
        $this->patchJson(self::PATH.'/'.$id, ['guardian_phone' => '0790000000'])->assertConflict();
        $this->postJson(self::PATH."/$id/status", ['status' => 'rejected'])->assertConflict();
        $this->postJson(self::PATH."/$id/status", ['status' => 'withdrawn'])->assertOk();
        $this->postJson(self::PATH."/$id/status", ['status' => 'under_review'])->assertConflict();
        $this->postJson(self::PATH."/$id/status", ['status' => 'enrolled'])->assertUnprocessable();
    }

    public function test_applications_are_listed_and_filtered(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.view', 'academic.admissions.manage'), 'web');
        $first = $this->postJson(self::PATH, $this->payload($w, ['student_name_ar' => 'ليلى', 'student_name_en' => 'Layla', 'guardian_phone' => '0795550001']))->json('data.id');
        $second = $this->postJson(self::PATH, $this->payload($w, ['student_name_ar' => 'عمر']))->json('data.id');
        $this->postJson(self::PATH."/$second/status", ['status' => 'rejected'])->assertOk();
        $ids = fn (string $query): array => array_column($this->getJson(self::PATH.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$first, $second], $ids(''));
        $this->assertSame([$second], $ids('?status=rejected'));
        $this->assertSame([$first], $ids('?q=layla'));
        $this->assertSame([$first], $ids('?q=0795550'));
        $this->assertSame([$first, $second], $ids('?grade_level_id='.$w['grade'].'&academic_year_id='.$w['year']));
        $this->assertSame([], $ids('?academic_year_id='.$this->createAcademicYear()));
        foreach (['status=bogus', 'academic_year_id=0', 'q=', 'sort=id'] as $query) {
            $this->getJson(self::PATH.'?'.$query)->assertUnprocessable();
        }
        $this->getJson(self::PATH.'/9999999')->assertNotFound();
    }

    public function test_submission_is_validated_and_bound_to_an_open_year_and_active_grade(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.manage'), 'web');

        foreach ([
            ['student_name_ar' => ''], ['guardian_name_ar' => null], ['gender' => 'x'], ['birth_date' => '2018-02-30'], ['guardian_email' => 'bad'],
            ['relationship_type' => 'cousin'], ['academic_year_id' => 5], ['status' => 'accepted'], ['student_id' => '1'],
        ] as $bad) {
            $this->postJson(self::PATH, $this->payload($w, $bad))->assertUnprocessable();
        }
        $this->postJson(self::PATH, $this->payload($w, ['academic_year_id' => '9999999']))->assertNotFound();
        $this->postJson(self::PATH, $this->payload($w, ['grade_level_id' => '9999999']))->assertNotFound();

        DB::table('grade_levels')->where('id', $w['grade'])->update(['is_active' => false]);
        $this->postJson(self::PATH, $this->payload($w))->assertConflict()->assertExactJson(['message' => 'The grade level is inactive.']);
        DB::table('grade_levels')->where('id', $w['grade'])->update(['is_active' => true]);
        DB::table('academic_years')->where('id', $w['year'])->update(['is_locked' => true]);
        $this->postJson(self::PATH, $this->payload($w))->assertConflict()->assertExactJson(['message' => 'The academic year is locked.']);
        $this->assertDatabaseCount('admission_applications', 0);
    }

    public function test_an_accepted_application_becomes_a_student_with_a_guardian_and_enrollment(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.manage', 'academic.admissions.view'), 'web');
        $id = $this->accepted($w, ['gender' => 'female', 'student_national_id' => 'S-NAT', 'guardian_national_id' => 'G-NAT', 'guardian_phone' => '0791111111', 'relationship_type' => 'mother']);
        $body = ['student_number' => 'ST-2026-001', 'class_section_id' => (string) $w['section'], 'enrollment_date' => '2026-09-03'];

        $response = $this->postJson(self::PATH."/$id/convert", $body)->assertOk()->assertJsonPath('data.status', 'enrolled');
        $student = (int) $response->json('data.student_id');
        $enrollment = (int) $response->json('data.enrollment_id');

        $this->assertDatabaseHas('students', ['id' => $student, 'student_number' => 'ST-2026-001', 'name_ar' => 'طالبة', 'gender' => 'female', 'national_id' => 'S-NAT', 'admission_date' => '2026-09-03', 'status' => 'active']);
        $this->assertDatabaseHas('student_enrollments', ['id' => $enrollment, 'student_id' => $student, 'class_section_id' => $w['section'], 'grade_level_id' => $w['grade'], 'enrollment_type' => 'new_admission', 'status' => 'active']);
        $guardian = DB::table('guardians')->where('national_id', 'G-NAT')->first();
        $this->assertSame('0791111111', $guardian->primary_phone);
        $this->assertDatabaseHas('guardian_student', ['guardian_id' => $guardian->id, 'student_id' => $student, 'relationship_type' => 'mother', 'is_primary_contact' => true, 'has_custody' => false]);

        // Converting twice is refused and creates nothing.
        $this->postJson(self::PATH."/$id/convert", [...$body, 'student_number' => 'ST-2026-002'])->assertConflict()
            ->assertExactJson(['message' => 'Only an accepted application can be converted into a student.']);
        $this->assertSame(1, DB::table('students')->count());
    }

    public function test_siblings_share_one_guardian(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.manage'), 'web');
        $first = $this->accepted($w, ['guardian_national_id' => 'G-1']);
        $second = $this->accepted($w, ['guardian_national_id' => 'G-1', 'student_name_ar' => 'أخ']);
        $placement = fn (string $number) => ['student_number' => $number, 'class_section_id' => (string) $w['section'], 'enrollment_date' => '2026-09-03'];

        $this->postJson(self::PATH."/$first/convert", $placement('S-1'))->assertOk();
        $this->postJson(self::PATH."/$second/convert", $placement('S-2'))->assertOk();

        $this->assertSame(1, DB::table('guardians')->count());
        $this->assertSame(2, DB::table('guardian_student')->count());
        DB::table('guardians')->update(['is_active' => false]);
        $third = $this->accepted($w, ['guardian_national_id' => 'G-1']);
        $this->postJson(self::PATH."/$third/convert", $placement('S-3'))->assertConflict();
    }

    public function test_conversion_requires_a_valid_placement_and_rolls_back_on_failure(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.manage'), 'web');
        $id = $this->accepted($w, ['gender' => 'male']);
        $otherGrade = $this->createGradeLevel($this->createEducationalStage());
        $wrongGrade = $this->createClassSection($w['year'], $otherGrade);
        $girls = $this->createClassSection($w['year'], $w['grade'], ['gender' => 'girls']);
        $foreign = $this->createClassSection($this->createAcademicYear(), $w['grade']);
        $body = fn (array $overrides = []) => ['student_number' => 'ST-1', 'class_section_id' => (string) $w['section'], 'enrollment_date' => '2026-09-03', ...$overrides];

        $this->postJson(self::PATH."/$id/convert", $body(['class_section_id' => (string) $wrongGrade]))->assertConflict()
            ->assertExactJson(['message' => 'The class section belongs to a different grade than the application.']);
        $this->postJson(self::PATH."/$id/convert", $body(['class_section_id' => (string) $girls]))->assertConflict()
            ->assertExactJson(['message' => 'The applicant is not eligible for this class section.']);
        $this->postJson(self::PATH."/$id/convert", $body(['class_section_id' => (string) $foreign]))->assertNotFound();
        $this->postJson(self::PATH."/$id/convert", $body(['enrollment_date' => '2030-01-01']))->assertUnprocessable()->assertJsonValidationErrors('enrollment_date');
        DB::table('class_sections')->where('id', $w['section'])->update(['capacity' => 1]);
        $this->createEnrollment($this->createStudent(), $w['year'], $w['grade'], $w['section']);
        $this->postJson(self::PATH."/$id/convert", $body())->assertConflict()->assertExactJson(['message' => 'The class section has reached capacity.']);

        DB::table('class_sections')->where('id', $w['section'])->update(['capacity' => 30]);
        DB::table('students')->insert(['student_number' => 'TAKEN', 'name_ar' => 'قائم']);
        $this->postJson(self::PATH."/$id/convert", $body(['student_number' => 'TAKEN']))->assertConflict()
            ->assertExactJson(['message' => 'A student with that number already exists.']);
        foreach ([[], ['student_number' => ''], ['class_section_id' => 5], ['extra' => 1]] as $bad) {
            $this->postJson(self::PATH."/$id/convert", $bad === [] ? [] : $body($bad))->assertUnprocessable();
        }

        // Every failure left the application accepted and created nothing new.
        $this->assertSame('accepted', DB::table('admission_applications')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('guardians')->count());
        $this->assertSame(2, DB::table('students')->count());
        $this->postJson(self::PATH."/$id/convert", $body())->assertOk();
    }

    public function test_documents_are_uploaded_downloaded_and_removed(): void
    {
        Storage::fake('local');
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.manage', 'academic.admissions.view'), 'web');
        $id = $this->postJson(self::PATH, $this->payload($w))->json('data.id');
        $pdf = UploadedFile::fake()->createWithContent('شهادة.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");

        $upload = $this->post(self::PATH."/$id/documents", ['document_type' => 'birth_certificate', 'file' => $pdf], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.document_type', 'birth_certificate')->assertJsonPath('data.original_name', 'شهادة.pdf')
            ->assertJsonPath('data.mime_type', 'application/pdf');
        $document = $upload->json('data.id');
        $path = DB::table('admission_documents')->where('id', $document)->value('storage_path');
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith("admissions/$id/", $path);

        $this->getJson(self::PATH."/$id/documents")->assertOk()->assertJsonCount(1, 'data');
        $download = $this->get(self::PATH."/$id/documents/$document")->assertOk();
        $download->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));

        $this->deleteJson(self::PATH."/$id/documents/$document")->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseCount('admission_documents', 0);
        $this->getJson(self::PATH."/$id/documents/$document")->assertNotFound();
    }

    public function test_document_uploads_are_restricted(): void
    {
        Storage::fake('local');
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.manage'), 'web');
        $id = $this->postJson(self::PATH, $this->payload($w))->json('data.id');
        $upload = fn (array $data) => $this->post(self::PATH."/$id/documents", $data, ['Accept' => 'application/json']);

        $upload(['document_type' => 'photo', 'file' => UploadedFile::fake()->create('script.php', 10, 'text/x-php')])->assertUnprocessable();
        // A text file renamed to .pdf is rejected because the content, not the name, decides the type.
        $disguised = tempnam(sys_get_temp_dir(), 'adm');
        file_put_contents($disguised, 'plain text, not a pdf');
        $upload(['document_type' => 'photo', 'file' => new UploadedFile($disguised, 'fake.pdf', 'application/pdf', null, true)])->assertUnprocessable();
        unlink($disguised);
        $upload(['document_type' => 'photo', 'file' => UploadedFile::fake()->image('big.png')->size(6000)])->assertUnprocessable();
        $upload(['document_type' => 'passport', 'file' => UploadedFile::fake()->image('a.png')])->assertUnprocessable();
        $upload(['document_type' => 'photo'])->assertUnprocessable();
        $upload(['document_type' => 'photo', 'file' => UploadedFile::fake()->image('a.png'), 'extra' => 'x'])->assertUnprocessable();
        $this->assertDatabaseCount('admission_documents', 0);

        $upload(['document_type' => 'photo', 'file' => UploadedFile::fake()->image('../../evil.png')])->assertCreated()
            ->assertJsonPath('data.original_name', 'evil.png');
        $this->assertStringNotContainsString('evil', DB::table('admission_documents')->value('storage_path'));

        $this->postJson(self::PATH."/$id/status", ['status' => 'withdrawn'])->assertOk();
        $upload(['document_type' => 'photo', 'file' => UploadedFile::fake()->image('b.png')])->assertConflict();
    }

    public function test_admissions_require_their_permissions(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.admissions.manage'), 'web');
        $id = $this->postJson(self::PATH, $this->payload($w))->json('data.id');

        $this->actingAs($this->userWithPermissions('academic.admissions.view'), 'web');
        $this->getJson(self::PATH)->assertOk();
        $this->postJson(self::PATH, $this->payload($w))->assertForbidden();
        $this->patchJson(self::PATH."/$id", ['guardian_phone' => '1'])->assertForbidden();
        $this->postJson(self::PATH."/$id/status", ['status' => 'under_review'])->assertForbidden();
        $this->postJson(self::PATH."/$id/convert", [])->assertForbidden();
        $this->deleteJson(self::PATH."/$id/documents/1")->assertForbidden();

        $this->actingAs($this->userWithPermissions('academic.students.view', 'academic.enrollments.manage'), 'web');
        $this->getJson(self::PATH)->assertForbidden();
        $this->assertSame('submitted', DB::table('admission_applications')->where('id', $id)->value('status'));
    }

    public function test_the_database_keeps_enrolled_applications_consistent(): void
    {
        $w = $this->world();
        $id = DB::table('admission_applications')->insertGetId([
            'academic_year_id' => $w['year'], 'grade_level_id' => $w['grade'], 'student_name_ar' => 'طالب', 'guardian_name_ar' => 'ولي',
        ]);

        $this->assertCheckViolation(fn () => DB::table('admission_applications')->where('id', $id)->update(['status' => 'enrolled']), 'chk_admission_enrolled_links');
        $student = $this->createStudent();
        $this->assertCheckViolation(fn () => DB::table('admission_applications')->where('id', $id)->update(['student_id' => $student]), 'chk_admission_enrolled_links');
        $this->assertCheckViolation(fn () => DB::table('admission_applications')->where('id', $id)->update(['status' => 'archived']), 'chk_admission_status');
        $this->assertForeignKeyViolation(fn () => DB::table('admission_applications')->where('id', $id)->update(['grade_level_id' => 9999999]), 'fk_admission_grade');
    }

    /** @return array<string, int> */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));

        return ['year' => $year, 'grade' => $grade, 'section' => $this->createClassSection($year, $grade)];
    }

    private function payload(array $world, array $overrides = []): array
    {
        return [
            'academic_year_id' => (string) $world['year'], 'grade_level_id' => (string) $world['grade'],
            'student_name_ar' => 'طالبة', 'guardian_name_ar' => 'ولي الأمر', ...$overrides,
        ];
    }

    private function accepted(array $world, array $overrides = []): string
    {
        $id = $this->postJson(self::PATH, $this->payload($world, $overrides))->assertCreated()->json('data.id');
        $this->postJson(self::PATH."/$id/status", ['status' => 'under_review'])->assertOk();
        $this->postJson(self::PATH."/$id/status", ['status' => 'accepted'])->assertOk();

        return $id;
    }
}
