<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class AnnouncementsTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const MANAGE = '/api/communications/announcements';

    public function test_management_routes_need_their_own_permissions(): void
    {
        $this->getJson(self::MANAGE)->assertUnauthorized();
        $this->getJson('/api/announcements')->assertUnauthorized();

        $this->actingAs($this->userWithPermissions('communications.announcements.view'), 'web');
        $this->getJson(self::MANAGE)->assertOk();
        $this->postJson(self::MANAGE, ['title' => 'x', 'body' => 'y', 'audience' => 'school'])->assertForbidden();
        $this->patchJson(self::MANAGE.'/1', ['title' => 'x'])->assertForbidden();
        $this->deleteJson(self::MANAGE.'/1')->assertForbidden();

        $this->actingAs($this->userWithPermissions('communications.announcements.manage'), 'web');
        $this->postJson(self::MANAGE, ['title' => 'x', 'body' => 'y', 'audience' => 'school'])->assertCreated();
        $this->getJson(self::MANAGE)->assertForbidden();

        $this->actingAs($this->userWithPermissions('academic.students.view'), 'web');
        $this->getJson(self::MANAGE)->assertForbidden();
        $this->getJson('/api/announcements')->assertOk();
    }

    public function test_an_announcement_is_created_validated_updated_and_deleted(): void
    {
        $w = $this->world();
        $author = $this->userWithPermissions('communications.announcements.view', 'communications.announcements.manage');
        $this->actingAs($author, 'web');

        $created = $this->postJson(self::MANAGE, ['title' => '  عطلة رسمية  ', 'body' => 'تعطل المدرسة يوم الخميس.', 'audience' => 'school'])->assertCreated()
            ->assertJsonPath('data.title', 'عطلة رسمية')->assertJsonPath('data.status', 'active')->assertJsonPath('data.reads_count', 0)
            ->assertJsonPath('data.created_by_user_id', (string) $author->id);
        $id = $created->json('data.id');

        foreach ([
            ['audience' => 'grade_level'], ['audience' => 'grade_level', 'grade_level_id' => $w['grade'], 'class_section_id' => $w['section']],
            ['audience' => 'class_section'], ['audience' => 'class_section', 'grade_level_id' => $w['grade']],
            ['audience' => 'school', 'grade_level_id' => $w['grade']], ['audience' => 'guardians', 'class_section_id' => $w['section']],
            ['audience' => 'teachers'], ['audience' => 'grade_level', 'grade_level_id' => 999999999],
            ['audience' => 'class_section', 'class_section_id' => 999999999],
            ['audience' => 'school', 'publish_at' => '2027-01-02T08:00:00+00:00', 'expires_at' => '2027-01-02T08:00:00+00:00'],
            ['audience' => 'school', 'publish_at' => 'tomorrow'], ['audience' => 'school', 'extra' => 1], ['audience' => 'school', 'title' => ''],
        ] as $bad) {
            $this->postJson(self::MANAGE, $bad + ['title' => 'x', 'body' => 'y'])->assertUnprocessable();
        }

        $this->patchJson(self::MANAGE."/$id", ['title' => 'عطلة معدلة'])->assertOk()->assertJsonPath('data.title', 'عطلة معدلة')->assertJsonPath('data.audience', 'school');
        $this->patchJson(self::MANAGE."/$id", ['audience' => 'grade_level'])->assertUnprocessable();
        $this->patchJson(self::MANAGE."/$id", ['audience' => 'grade_level', 'grade_level_id' => $w['grade']])->assertOk()->assertJsonPath('data.grade_level_id', (string) $w['grade']);
        $this->patchJson(self::MANAGE."/$id", ['audience' => 'class_section', 'class_section_id' => $w['section']])->assertOk()
            ->assertJsonPath('data.grade_level_id', null)->assertJsonPath('data.class_section_id', (string) $w['section']);
        $this->patchJson(self::MANAGE."/$id", ['audience' => 'guardians'])->assertOk()->assertJsonPath('data.class_section_id', null);
        $this->patchJson(self::MANAGE."/$id", ['expires_at' => '2000-01-01T00:00:00+00:00'])->assertUnprocessable();
        $this->patchJson(self::MANAGE."/$id", [])->assertUnprocessable();
        $this->patchJson(self::MANAGE.'/999999999', ['title' => 'x'])->assertNotFound();

        $this->deleteJson(self::MANAGE."/$id")->assertNoContent();
        $this->getJson(self::MANAGE."/$id")->assertNotFound();
        $this->deleteJson(self::MANAGE."/$id")->assertNotFound();
    }

    public function test_changes_are_written_to_the_audit_log(): void
    {
        $this->actingAs($this->userWithPermissions('communications.announcements.manage'), 'web');
        $id = $this->postJson(self::MANAGE, ['title' => 'x', 'body' => 'y', 'audience' => 'school'])->assertCreated()->json('data.id');
        $this->patchJson(self::MANAGE."/$id", ['title' => 'z'])->assertOk();
        $this->deleteJson(self::MANAGE."/$id")->assertNoContent();

        $this->assertSame(
            ['announcements.created', 'announcements.updated', 'announcements.deleted'],
            DB::table('audit_logs')->where('auditable_type', 'announcements')->where('auditable_id', $id)->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_each_audience_reaches_only_its_own_members(): void
    {
        $w = $this->world();
        $author = $this->userWithPermissions('communications.announcements.manage', 'communications.announcements.view');
        $titles = [];
        foreach ([
            'school' => ['audience' => 'school'],
            'guardians' => ['audience' => 'guardians'],
            'grade-1' => ['audience' => 'grade_level', 'grade_level_id' => $w['grade']],
            'grade-2' => ['audience' => 'grade_level', 'grade_level_id' => $w['otherGrade']],
            'section-a' => ['audience' => 'class_section', 'class_section_id' => $w['section']],
            'section-b' => ['audience' => 'class_section', 'class_section_id' => $w['otherSection']],
        ] as $title => $payload) {
            $this->actingAs($author, 'web');
            $this->postJson(self::MANAGE, ['title' => $title, 'body' => 'نص'] + $payload)->assertCreated();
            $titles[] = $title;
        }
        $feed = fn (User $user): array => collect($this->actingAs($user, 'web')->getJson('/api/announcements')->assertOk()->json('data'))->pluck('title')->sort()->values()->all();

        $this->assertSame(['grade-1', 'guardians', 'school', 'section-a'], $feed($w['guardian']));
        $this->assertSame(['grade-2', 'guardians', 'school', 'section-b'], $feed($w['otherGuardian']));
        $this->assertSame(['grade-1', 'school', 'section-a'], $feed($w['studentUser']));
        $this->assertSame(['grade-1', 'school', 'section-a'], $feed($w['teacherUser']));
        $this->assertSame(['school'], $feed($w['outsider']));
        $this->assertSame(['school'], $feed($author));

        DB::table('guardian_student')->where('guardian_id', $w['guardianId'])->update(['is_active' => false]);
        $this->assertSame(['guardians', 'school'], $feed($w['guardian']));
        DB::table('guardian_student')->where('guardian_id', $w['guardianId'])->update(['is_active' => true]);
        DB::table('student_enrollments')->where('student_id', $w['student'])->update(['status' => 'withdrawn', 'end_date' => '2026-10-01']);
        $this->assertSame(['guardians', 'school'], $feed($w['guardian']));
        $this->assertSame(['school'], $feed($w['studentUser']));
        DB::table('teacher_class_assignments')->where('id', $w['assignment'])->update(['is_active' => false]);
        $this->assertSame(['school'], $feed($w['teacherUser']));
        DB::table('guardians')->where('id', $w['guardianId'])->update(['is_active' => false]);
        $this->assertSame(['school'], $feed($w['guardian']));
        $this->assertCount(6, $titles);
    }

    public function test_scheduled_and_expired_announcements_are_hidden_from_recipients_but_not_from_managers(): void
    {
        $author = $this->userWithPermissions('communications.announcements.manage', 'communications.announcements.view');
        $reader = $this->userWithPermissions();
        $this->actingAs($author, 'web');
        $base = ['body' => 'نص', 'audience' => 'school'];
        $scheduled = $this->postJson(self::MANAGE, $base + ['title' => 'scheduled', 'publish_at' => now()->addDay()->format('Y-m-d\TH:i:sP')])->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')->json('data.id');
        $expired = DB::table('announcements')->insertGetId([
            'title' => 'expired', 'body' => 'نص', 'audience' => 'school', 'publish_at' => now()->subDays(3), 'expires_at' => now()->subDay(), 'created_by_user_id' => $author->id,
        ]);
        $current = $this->postJson(self::MANAGE, $base + ['title' => 'current', 'expires_at' => now()->addDay()->format('Y-m-d\TH:i:sP')])->assertCreated()->json('data.id');

        $this->getJson(self::MANAGE.'?status=scheduled')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $scheduled);
        $this->getJson(self::MANAGE.'?status=expired')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'expired');
        $this->getJson(self::MANAGE.'?status=active')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $current);
        $this->getJson(self::MANAGE.'?audience=school')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson(self::MANAGE.'?status=bogus')->assertUnprocessable();

        $this->actingAs($reader, 'web');
        $this->getJson('/api/announcements')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $current);
        $this->getJson("/api/announcements/$scheduled")->assertNotFound();
        $this->getJson("/api/announcements/$expired")->assertNotFound();
        $this->postJson("/api/announcements/$scheduled/read")->assertNotFound();
    }

    public function test_reads_are_tracked_per_user_and_counted_for_managers(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('communications.announcements.manage', 'communications.announcements.view'), 'web');
        $mine = $this->postJson(self::MANAGE, ['title' => 'mine', 'body' => 'نص', 'audience' => 'class_section', 'class_section_id' => $w['section']])->assertCreated()->json('data.id');
        $other = $this->postJson(self::MANAGE, ['title' => 'other', 'body' => 'نص', 'audience' => 'class_section', 'class_section_id' => $w['otherSection']])->assertCreated()->json('data.id');

        $this->actingAs($w['guardian'], 'web');
        $this->getJson('/api/announcements?status=unread')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_read', false);
        $this->postJson("/api/announcements/$other/read")->assertNotFound();
        $this->postJson("/api/announcements/$mine/read")->assertOk()->assertJsonPath('data.is_read', true);
        $this->postJson("/api/announcements/$mine/read")->assertOk();
        $this->postJson("/api/announcements/$mine/read", ['x' => 1])->assertUnprocessable();
        $this->getJson('/api/announcements?status=unread')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/announcements?status=all')->assertOk()->assertJsonPath('data.0.is_read', true);
        $this->getJson("/api/announcements/$other")->assertNotFound();

        $this->actingAs($w['studentUser'], 'web');
        $this->getJson("/api/announcements/$mine")->assertOk()->assertJsonPath('data.is_read', false);
        $this->postJson("/api/announcements/$mine/read")->assertOk();

        $this->actingAs($this->userWithPermissions('communications.announcements.view'), 'web');
        $this->getJson(self::MANAGE."/$mine")->assertOk()->assertJsonPath('data.reads_count', 2);
        $this->getJson(self::MANAGE."/$other")->assertOk()->assertJsonPath('data.reads_count', 0);
        $this->assertSame(2, DB::table('announcement_reads')->count());

        $this->actingAs($this->userWithPermissions('communications.announcements.manage'), 'web');
        $this->deleteJson(self::MANAGE."/$mine")->assertNoContent();
        $this->assertSame(0, DB::table('announcement_reads')->count());
    }

    public function test_the_feed_pages_newest_first(): void
    {
        $author = $this->userWithPermissions();
        foreach (range(1, 52) as $number) {
            DB::table('announcements')->insert(['title' => "n$number", 'body' => 'نص', 'audience' => 'school', 'publish_at' => now()->subMinutes(100 - $number), 'created_by_user_id' => $author->id]);
        }
        $this->actingAs($this->userWithPermissions(), 'web');

        $first = $this->getJson('/api/announcements')->assertOk();
        $this->assertCount(50, $first->json('data'));
        $this->assertSame('n52', $first->json('data.0.title'));
        $second = $this->getJson('/api/announcements?after_id='.$first->json('meta.next_after_id'))->assertOk();
        $this->assertSame(['n2', 'n1'], array_column($second->json('data'), 'title'));
        $this->assertNull($second->json('meta.next_after_id'));
    }

    /** @return array<string, mixed> */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $stage = $this->createEducationalStage(['code' => 'primary']);
        $grade = $this->createGradeLevel($stage, ['code' => 'G1', 'level_order' => 1]);
        $otherGrade = $this->createGradeLevel($stage, ['code' => 'G2', 'level_order' => 2]);
        $section = $this->createClassSection($year, $grade);
        $otherSection = $this->createClassSection($year, $otherGrade);
        $subject = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $subject);

        $teacherUser = $this->userWithPermissions();
        $teacher = $this->createTeacher($teacherUser->id);
        $assignment = $this->createTeacherAssignment($year, $grade, $section, $subject, $teacher);

        $guardian = $this->userWithPermissions();
        $student = $this->createStudent();
        $this->createEnrollment($student, $year, $grade, $section);
        $guardianId = $this->createGuardian($guardian->id);
        DB::table('guardian_student')->insert(['guardian_id' => $guardianId, 'student_id' => $student, 'relationship_type' => 'father', 'is_active' => true]);

        $studentUser = $this->userWithPermissions();
        DB::table('students')->where('id', $student)->update(['user_id' => $studentUser->id]);

        $otherGuardian = $this->userWithPermissions();
        $otherStudent = $this->createStudent();
        $this->createEnrollment($otherStudent, $year, $otherGrade, $otherSection);
        DB::table('guardian_student')->insert(['guardian_id' => $this->createGuardian($otherGuardian->id), 'student_id' => $otherStudent, 'relationship_type' => 'mother', 'is_active' => true]);

        return compact('year', 'grade', 'otherGrade', 'section', 'otherSection', 'teacherUser', 'assignment', 'guardian', 'guardianId', 'student', 'studentUser', 'otherGuardian')
            + ['outsider' => $this->userWithPermissions()];
    }
}
