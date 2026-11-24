<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\GrantsPermissions;
use Tests\Support\PostgresSchemaInvariantTestCase;

class GradingAndResultsTest extends PostgresSchemaInvariantTestCase
{
    use GrantsPermissions;

    private const BANDS = [
        ['label' => 'A', 'min_percentage' => '90.00', 'max_percentage' => '100.00', 'grade_point' => '4.00'],
        ['label' => 'B', 'min_percentage' => '75.00', 'max_percentage' => '89.99', 'grade_point' => '3.00'],
        ['label' => 'C', 'min_percentage' => '50.00', 'max_percentage' => '74.99', 'grade_point' => '2.00'],
        ['label' => 'F', 'min_percentage' => '0.00', 'max_percentage' => '49.99', 'grade_point' => '0.00'],
    ];

    public function test_a_grading_scale_is_created_with_bands_and_made_default(): void
    {
        $this->actingAs($this->userWithPermissions('academic.grading.view', 'academic.grading.manage'), 'web');

        $id = $this->postJson('/api/academic/grading-scales', [
            'code' => 'STD', 'name_ar' => 'السلم المعتمد', 'pass_percentage' => '50', 'bands' => self::BANDS, 'is_default' => true,
        ])->assertCreated()->assertJsonPath('data.is_default', true)->assertJsonPath('data.pass_percentage', '50.00')->assertJsonCount(4, 'data.bands')
            ->assertJsonPath('data.bands.0.label', 'F')->json('data.id');
        $this->postJson('/api/academic/grading-scales', ['code' => 'STD', 'name_ar' => 'مكرر'])->assertConflict()
            ->assertExactJson(['message' => 'A grading scale with that code already exists.']);

        $second = $this->postJson('/api/academic/grading-scales', ['code' => 'ALT', 'name_ar' => 'بديل', 'bands' => self::BANDS])->assertCreated()->json('data.id');
        $this->patchJson("/api/academic/grading-scales/$second", ['is_default' => true])->assertOk()->assertJsonPath('data.is_default', true);
        $this->assertFalse((bool) DB::table('grading_scales')->where('id', $id)->value('is_default'));
        $this->patchJson("/api/academic/grading-scales/$second", ['is_active' => false])->assertConflict();
        $this->getJson('/api/academic/grading-scales?is_active=true')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/academic/grading-scales/$id")->assertOk()->assertJsonPath('data.code', 'STD');
    }

    public function test_bands_must_not_overlap_and_a_default_scale_must_be_complete(): void
    {
        $this->actingAs($this->userWithPermissions('academic.grading.manage'), 'web');
        $incomplete = $this->postJson('/api/academic/grading-scales', ['code' => 'GAP', 'name_ar' => 'ناقص', 'bands' => [self::BANDS[0], self::BANDS[3]]])->assertCreated()->json('data.id');

        $this->patchJson("/api/academic/grading-scales/$incomplete", ['is_default' => true])->assertConflict()
            ->assertExactJson(['message' => 'The grading scale bands must cover 0 to 100 without gaps.']);
        $this->putJson("/api/academic/grading-scales/$incomplete/bands", ['bands' => [self::BANDS[0], [...self::BANDS[1], 'min_percentage' => '95.00', 'max_percentage' => '96.00']]])
            ->assertConflict()->assertExactJson(['message' => 'The grading bands overlap.']);
        $this->putJson("/api/academic/grading-scales/$incomplete/bands", ['bands' => self::BANDS])->assertOk()->assertJsonCount(4, 'data.bands');
        $this->patchJson("/api/academic/grading-scales/$incomplete", ['is_default' => true])->assertOk();
        // A default scale cannot be left with gaps.
        $this->putJson("/api/academic/grading-scales/$incomplete/bands", ['bands' => [self::BANDS[0]]])->assertConflict();

        foreach ([
            ['bands' => [['label' => 'A', 'min_percentage' => '80', 'max_percentage' => '70']]], ['bands' => [['label' => 'A', 'min_percentage' => '101', 'max_percentage' => '102']]],
            ['bands' => [['label' => 'A', 'min_percentage' => '1.234', 'max_percentage' => '5']]], ['pass_percentage' => '120'], ['bands' => [['min_percentage' => '1', 'max_percentage' => '5']]],
        ] as $bad) {
            $this->postJson('/api/academic/grading-scales', ['code' => 'X'.random_int(1, 9999), 'name_ar' => 'س', ...$bad])->assertUnprocessable();
        }
    }

    public function test_assessment_types_and_weights_total_one_hundred(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.grading.view', 'academic.grading.manage'), 'web');
        $exam = $this->postJson('/api/academic/assessment-types', ['code' => 'exam', 'name_ar' => 'اختبار'])->assertCreated()->json('data.id');
        $quiz = $this->postJson('/api/academic/assessment-types', ['code' => 'quiz', 'name_ar' => 'قصير'])->assertCreated()->json('data.id');
        $this->postJson('/api/academic/assessment-types', ['code' => 'exam', 'name_ar' => 'مكرر'])->assertConflict();
        $path = "/api/academic/years/{$w['year']}/terms/{$w['term']}/grades/{$w['grade']}";

        $this->putJson("$path/subjects/{$w['math']}/assessment-weights", ['weights' => [['assessment_type_id' => (int) $exam, 'weight' => '60'], ['assessment_type_id' => (int) $quiz, 'weight' => '30']]])
            ->assertUnprocessable()->assertJsonValidationErrors('weights');
        $this->putJson("$path/subjects/{$w['math']}/assessment-weights", ['weights' => [['assessment_type_id' => (int) $exam, 'weight' => '60'], ['assessment_type_id' => (int) $quiz, 'weight' => '40.00']]])
            ->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("$path/assessment-weights?subject_id={$w['math']}")->assertOk()->assertJsonCount(2, 'data');
        $this->putJson("$path/subjects/{$w['math']}/assessment-weights", ['weights' => []])->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('assessment_weights', 0);

        $this->putJson("$path/subjects/9999999/assessment-weights", ['weights' => []])->assertNotFound();
        $this->putJson("$path/subjects/{$w['math']}/assessment-weights", ['weights' => [['assessment_type_id' => 9999999, 'weight' => '100']]])->assertConflict();
        $this->putJson("$path/subjects/{$w['math']}/assessment-weights", ['weights' => [['assessment_type_id' => (int) $exam, 'weight' => '0']]])->assertUnprocessable();
        $this->putJson("$path/subjects/{$w['math']}/assessment-weights", ['weights' => [['assessment_type_id' => (int) $exam, 'weight' => '50'], ['assessment_type_id' => (int) $exam, 'weight' => '50']]])->assertUnprocessable();
    }

    public function test_assessments_carry_a_type_and_can_be_shown_and_deleted_until_marked(): void
    {
        $w = $this->world();
        $type = DB::table('assessment_types')->insertGetId(['code' => 'exam', 'name_ar' => 'اختبار']);
        $this->actingAs($this->userWithPermissions('academic.assessments.manage', 'academic.assessments.view', 'academic.marks.manage'), 'web');
        $base = "/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['section']}/assessments";

        $id = $this->postJson($base, ['subject_id' => $w['math'], 'title' => 'اختبار', 'scheduled_date' => '2026-09-15', 'maximum_score' => 20, 'assessment_type_id' => $type])
            ->assertCreated()->assertJsonPath('data.assessment_type_id', $type)->assertJsonPath('data.category', 'اختبار')->json('data.id');
        $this->getJson("$base/$id")->assertOk()->assertJsonPath('data.title', 'اختبار');
        $this->postJson($base, ['subject_id' => $w['math'], 'title' => 'x', 'scheduled_date' => '2026-09-15', 'maximum_score' => 20, 'assessment_type_id' => 9999999])->assertUnprocessable();
        $this->getJson("$base/9999999")->assertNotFound();

        $marked = $this->assessment($w, $w['math'], null, 10);
        $this->mark($w, $marked, $w['students'][0], '5');
        $this->deleteJson("$base/$marked")->assertConflict()->assertExactJson(['message' => 'An assessment with recorded marks cannot be deleted.']);
        $this->deleteJson("$base/$id")->assertOk();
        $this->getJson("$base/$id")->assertNotFound();
    }

    public function test_the_legacy_categories_become_assessment_types_in_the_migration(): void
    {
        $this->assertSame(0, DB::table('assessments')->whereNotNull('category')->whereNull('assessment_type_id')->count());
    }

    public function test_results_use_weighted_exact_decimal_math_and_competition_ranks(): void
    {
        $w = $this->world();
        $exam = DB::table('assessment_types')->insertGetId(['code' => 'exam', 'name_ar' => 'اختبار']);
        $quiz = DB::table('assessment_types')->insertGetId(['code' => 'quiz', 'name_ar' => 'قصير']);
        foreach ([[$exam, '70'], [$quiz, '30']] as [$type, $weight]) {
            DB::table('assessment_weights')->insert(['academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'grade_level_id' => $w['grade'], 'subject_id' => $w['math'], 'assessment_type_id' => $type, 'weight' => $weight]);
        }
        $final = $this->assessment($w, $w['math'], $exam, 100);
        $q1 = $this->assessment($w, $w['math'], $quiz, 10);
        $q2 = $this->assessment($w, $w['math'], $quiz, 10);
        $science = $this->assessment($w, $w['science'], null, 50);
        [$ann, $ben, $cal, $dan] = $w['students'];
        // Ann: exam 80% and quizzes 15/20 = 75% -> 78.5. Ben: same total as Ann through other marks. Cal fails science. Dan is absent for the exam.
        foreach ([[$ann, '80', '10', '5', '45'], [$ben, '80', '10', '5', '45'], [$cal, '90', '10', '10', '20'], [$dan, null, '5', '5', '30']] as [$student, $e, $a, $b, $s]) {
            $e === null ? $this->mark($w, $final, $student, null, 'absent') : $this->mark($w, $final, $student, $e);
            $this->mark($w, $q1, $student, $a);
            $this->mark($w, $q2, $student, $b);
            $this->mark($w, $science, $student, $s);
        }
        $scale = DB::table('grading_scales')->insertGetId(['code' => 'S', 'name_ar' => 'سلم', 'is_default' => true]);
        foreach (self::BANDS as $band) {
            DB::table('grading_scale_bands')->insert(['grading_scale_id' => $scale, 'label' => $band['label'], 'min_percentage' => $band['min_percentage'], 'max_percentage' => $band['max_percentage']]);
        }
        $this->actingAs($this->userWithPermissions('academic.results.view'), 'web');

        $rows = collect($this->getJson($this->results($w).'/preview')->assertOk()->assertJsonPath('meta.next_after_id', null)->json('data'))->keyBy('student_id');
        // Ann: maths 0.7 * 80 + 0.3 * 75 = 78.5. Science 90. Average (78.5 + 90) / 2 = 84.25.
        $this->assertSame('84.2500', $rows[(string) $ann]['average_percentage']);
        $this->assertSame('B', $rows[(string) $ann]['letter']);
        $this->assertTrue($rows[(string) $ann]['passed']);
        $this->assertSame(1, $rows[(string) $ann]['rank']);
        $this->assertSame(1, $rows[(string) $ben]['rank'], 'Equal averages share a rank');
        // Cal: maths 0.7 * 90 + 0.3 * 100 = 93, science 40 fails.
        $this->assertSame('66.5000', $rows[(string) $cal]['average_percentage']);
        $this->assertFalse($rows[(string) $cal]['passed']);
        $this->assertSame(3, $rows[(string) $cal]['rank']);
        // Dan: the absent exam counts as zero: 0.7 * 0 + 0.3 * 50 = 15, science 60.
        $this->assertSame('37.5000', $rows[(string) $dan]['average_percentage']);
        $this->assertFalse($rows[(string) $dan]['passed']);
        $this->assertSame(4, $rows[(string) $dan]['rank']);
        $maths = collect($rows[(string) $ann]['subjects'])->firstWhere('subject_id', (string) $w['math']);
        $this->assertSame('78.5000', $maths['percentage']);
        $this->assertSame('weighted', $maths['breakdown']['mode']);
    }

    public function test_without_weights_a_subject_is_graded_by_total_points(): void
    {
        $w = $this->world();
        $a = $this->assessment($w, $w['math'], null, 30);
        $b = $this->assessment($w, $w['math'], null, 70);
        $this->mark($w, $a, $w['students'][0], '30');
        $this->mark($w, $b, $w['students'][0], '35');
        $this->defaultScale();
        $this->actingAs($this->userWithPermissions('academic.results.view'), 'web');

        $row = collect($this->getJson($this->results($w).'/preview')->assertOk()->json('data'))->firstWhere('student_id', (string) $w['students'][0]);
        $this->assertSame('65.0000', $row['average_percentage']);
        $this->assertSame('points', $row['subjects'][0]['breakdown']['mode']);
        $this->getJson($this->results($w).'/preview?grading_scale_id=9999999')->assertConflict();
    }

    public function test_completeness_lists_every_blocker(): void
    {
        $w = $this->world();
        $this->actingAs($this->userWithPermissions('academic.results.view'), 'web');
        $codes = fn () => array_column($this->getJson($this->results($w).'/completeness')->assertOk()->json('data.problems'), 'code');

        $this->assertSame(['no_assessments'], $codes());
        $exam = DB::table('assessment_types')->insertGetId(['code' => 'exam', 'name_ar' => 'اختبار']);
        $assessment = $this->assessment($w, $w['math'], $exam, 20);
        $this->mark($w, $assessment, $w['students'][0], '10');
        $this->assertSame(['missing_marks'], $codes());
        $response = $this->getJson($this->results($w).'/completeness')->json('data.problems.0');
        $this->assertSame(3, $response['count']);
        foreach (array_slice($w['students'], 1) as $student) {
            $this->mark($w, $assessment, $student, '10');
        }
        $this->assertSame([], $codes());

        DB::table('assessment_weights')->insert(['academic_year_id' => $w['year'], 'academic_term_id' => $w['term'], 'grade_level_id' => $w['grade'], 'subject_id' => $w['math'],
            'assessment_type_id' => DB::table('assessment_types')->insertGetId(['code' => 'quiz', 'name_ar' => 'قصير']), 'weight' => '40']);
        $this->assertSame(['weights_not_total_100', 'assessment_without_weight'], $codes());
        $this->getJson($this->results($w).'/completeness')->assertJsonPath('data.complete', false);
    }

    public function test_publication_freezes_an_immutable_snapshot_and_locks_the_term(): void
    {
        $w = $this->complete();
        $admin = $this->userWithPermissions('academic.results.view', 'academic.results.publish', 'academic.marks.manage', 'academic.assessments.manage', 'academic.grading.manage');
        $this->actingAs($admin, 'web');
        $path = $this->results($w);

        $publication = $this->postJson("$path/publish", [])->assertCreated()->assertJsonPath('data.status', 'published')->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.students_count', 4)->assertJsonPath('data.scale.bands.0.label', 'F')->json('data.id');
        $this->postJson("$path/publish", [])->assertConflict()
            ->assertExactJson(['message' => 'Results are already published for this scope. Revoke them before publishing again.']);

        $shown = $this->getJson($path)->assertOk()->assertJsonPath('data.publication.id', $publication)->json('data.students');
        $this->assertCount(4, $shown);
        $this->assertSame([1, 1, 3, 4], collect($shown)->pluck('rank')->sort()->values()->all());
        $this->getJson("$path/$publication")->assertOk();
        $this->getJson("$path/publications")->assertOk()->assertJsonCount(1, 'data');

        // Marks, assessments and weights are frozen while the publication stands.
        $mark = DB::table('student_marks')->first();
        $marks = "/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['section']}/assessments/{$mark->assessment_id}/marks";
        $lock = 'The results of this term are published. Revoke the publication before changing marks, assessments or weights.';
        $this->patchJson("$marks/{$mark->id}", ['status' => 'graded', 'score' => '1', 'reason' => 'late correction'])->assertConflict()->assertExactJson(['message' => $lock]);
        $this->postJson("/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['section']}/assessments", ['subject_id' => $w['math'], 'title' => 'x', 'scheduled_date' => '2026-09-20', 'maximum_score' => 5])->assertConflict();
        $this->deleteJson("/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['section']}/assessments/{$mark->assessment_id}")->assertConflict();
        $this->putJson("/api/academic/years/{$w['year']}/terms/{$w['term']}/grades/{$w['grade']}/subjects/{$w['math']}/assessment-weights", ['weights' => []])->assertConflict()->assertExactJson(['message' => $lock]);

        // The database refuses any rewrite of the snapshot.
        $this->assertThrowsSqlState(fn () => DB::table('result_student_totals')->update(['letter' => 'A']), '23000', 'Published results cannot be changed or removed.');
        $this->assertThrowsSqlState(fn () => DB::table('result_subject_scores')->delete(), '23000');
        $this->assertThrowsSqlState(fn () => DB::table('result_publications')->delete(), '23000');
        $this->assertThrowsSqlState(fn () => DB::table('result_publications')->where('id', $publication)->update(['pass_percentage' => '10']), '23000');
        $this->assertThrowsSqlState(fn () => DB::table('result_publications')->where('id', $publication)->update(['status' => 'revoked']), '23514');
    }

    public function test_a_revoked_publication_can_be_replaced_by_a_new_version(): void
    {
        $w = $this->complete();
        $this->actingAs($this->userWithPermissions('academic.results.view', 'academic.results.publish', 'academic.marks.manage'), 'web');
        $path = $this->results($w);
        $first = $this->postJson("$path/publish", [])->assertCreated()->json('data.id');

        $this->postJson("$path/$first/revoke", ['reason' => 'a'])->assertUnprocessable();
        $this->postJson("$path/$first/revoke", ['reason' => 'Marks were corrected'])->assertOk()->assertJsonPath('data.status', 'revoked')->assertJsonPath('data.revoke_reason', 'Marks were corrected');
        $this->postJson("$path/$first/revoke", ['reason' => 'again'])->assertConflict()->assertExactJson(['message' => 'The results are already revoked.']);
        $this->getJson($path)->assertNotFound();

        $mark = DB::table('student_marks')->first();
        $this->patchJson("/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['section']}/assessments/{$mark->assessment_id}/marks/{$mark->id}", ['status' => 'graded', 'score' => '1', 'reason' => 'correction'])->assertOk();
        $second = $this->postJson("$path/publish", [])->assertCreated()->assertJsonPath('data.version', 2)->json('data.id');
        $this->assertNotSame($first, $second);
        $this->getJson("$path/publications")->assertOk()->assertJsonPath('data.0.id', $second)->assertJsonPath('data.1.status', 'revoked');
        // The old snapshot still shows what was published at the time.
        $this->getJson("$path/$first")->assertOk()->assertJsonPath('data.publication.status', 'revoked');
    }

    public function test_publication_requires_complete_results_and_its_permission(): void
    {
        $w = $this->world();
        $exam = $this->assessment($w, $w['math'], null, 20);
        $this->mark($w, $exam, $w['students'][0], '10');
        $this->defaultScale();
        $this->actingAs($this->userWithPermissions('academic.results.view', 'academic.results.publish'), 'web');
        $path = $this->results($w);

        $this->postJson("$path/publish", [])->assertConflict()->assertJsonPath('problems.0.code', 'missing_marks')
            ->assertJsonPath('message', 'The results are incomplete. Resolve the listed problems before publishing.');
        $this->assertDatabaseCount('result_publications', 0);
        $this->postJson("$path/publish", ['grading_scale_id' => 'abc'])->assertUnprocessable();
        $this->postJson("$path/publish", ['extra' => 1])->assertUnprocessable();

        $this->actingAs($this->userWithPermissions('academic.results.view', 'academic.marks.manage'), 'web');
        $this->postJson("$path/publish", [])->assertForbidden();
        $this->postJson("$path/1/revoke", ['reason' => 'because'])->assertForbidden();
        $this->actingAs($this->userWithPermissions('academic.marks.view'), 'web');
        $this->getJson($path)->assertForbidden();
        $this->getJson($path.'/completeness')->assertForbidden();
    }

    public function test_publishing_without_a_default_scale_is_refused(): void
    {
        $w = $this->complete(withScale: false);
        $this->actingAs($this->userWithPermissions('academic.results.publish'), 'web');

        $this->postJson($this->results($w).'/publish', [])->assertConflict()->assertExactJson(['message' => 'No default grading scale is configured.']);
    }

    public function test_final_results_average_the_published_terms(): void
    {
        $w = $this->complete();
        $second = $this->createAcademicTerm($w['year'], ['term_order' => 2]);
        $science = $this->assessmentIn($w, $second, $w['science'], 100);
        $math = $this->assessmentIn($w, $second, $w['math'], 100);
        foreach ($w['students'] as $index => $student) {
            $this->markIn($w, $second, $science, $student, (string) (60 + $index * 10));
            $this->markIn($w, $second, $math, $student, (string) (70 + $index * 10));
        }
        $admin = $this->userWithPermissions('academic.results.view', 'academic.results.publish');
        $this->actingAs($admin, 'web');
        $final = "/api/academic/years/{$w['year']}/sections/{$w['section']}/final-results";

        $this->postJson("$final/publish", [])->assertConflict()->assertExactJson(['message' => 'Publish the results of every term before the final results.']);
        $this->postJson($this->results($w).'/publish', [])->assertCreated();
        $this->postJson("/api/academic/years/{$w['year']}/terms/$second/sections/{$w['section']}/results/publish", [])->assertCreated();
        $id = $this->postJson("$final/publish", [])->assertCreated()->assertJsonPath('data.kind', 'final')->assertJsonPath('data.academic_term_id', null)->json('data.id');

        $students = collect($this->getJson($final)->assertOk()->assertJsonPath('data.publication.id', $id)->json('data.students'))->keyBy('student_id');
        $this->assertCount(4, $students);
        $this->assertSame(['terms'], array_unique(array_column(array_column($students[(string) $w['students'][0]]['subjects'], 'breakdown'), 'mode')));
        foreach ($students as $student) {
            $this->assertNotNull($student['rank']);
        }

        // A term cannot be revoked while the final results depend on it.
        $term = DB::table('result_publications')->where('kind', 'term')->where('academic_term_id', $w['term'])->value('id');
        $this->postJson($this->results($w)."/$term/revoke", ['reason' => 'a correction'])->assertConflict()->assertExactJson(['message' => 'Revoke the final results of the year first.']);
        $this->postJson("$final/$id/revoke", ['reason' => 'a correction'])->assertOk();
        $this->postJson($this->results($w)."/$term/revoke", ['reason' => 'a correction'])->assertOk();
        $this->getJson("$final/9999999")->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function world(): array
    {
        $year = $this->createAcademicYear();
        $term = $this->createAcademicTerm($year);
        $grade = $this->createGradeLevel($this->createEducationalStage(['code' => 'primary']));
        $section = $this->createClassSection($year, $grade);
        $math = $this->createSubject();
        $science = $this->createSubject();
        $this->createCurriculumSubject($year, $grade, $math);
        $this->createCurriculumSubject($year, $grade, $science);
        $students = [];
        foreach (range(1, 4) as $ignored) {
            $students[] = $student = $this->createStudent();
            $this->createEnrollment($student, $year, $grade, $section);
        }

        return compact('year', 'term', 'grade', 'section', 'math', 'science', 'students') + ['actor' => $this->createUser()];
    }

    /** A world where every student has a mark for every assessment and a default scale exists. */
    private function complete(bool $withScale = true): array
    {
        $w = $this->world();
        $exam = $this->assessment($w, $w['math'], null, 100);
        $science = $this->assessment($w, $w['science'], null, 100);
        foreach ($w['students'] as $index => $student) {
            $this->mark($w, $exam, $student, (string) [80, 80, 55, 30][$index]);
            $this->mark($w, $science, $student, (string) [90, 90, 40, 60][$index]);
        }
        if ($withScale) {
            $this->defaultScale();
        }

        return $w;
    }

    private function defaultScale(): int
    {
        $scale = DB::table('grading_scales')->insertGetId(['code' => 'S'.random_int(1, 99999), 'name_ar' => 'سلم', 'is_default' => true]);
        foreach (self::BANDS as $band) {
            DB::table('grading_scale_bands')->insert(['grading_scale_id' => $scale, 'label' => $band['label'], 'min_percentage' => $band['min_percentage'], 'max_percentage' => $band['max_percentage']]);
        }

        return $scale;
    }

    private function results(array $w): string
    {
        return "/api/academic/years/{$w['year']}/terms/{$w['term']}/sections/{$w['section']}/results";
    }

    private function assessment(array $w, int $subject, ?int $type, int $max): int
    {
        return $this->assessmentIn($w, $w['term'], $subject, $max, $type);
    }

    private function assessmentIn(array $w, int $term, int $subject, int $max, ?int $type = null): int
    {
        $row = DB::table('academic_terms')->find($term);

        return DB::table('assessments')->insertGetId([
            'academic_year_id' => $w['year'], 'academic_term_id' => $term, 'class_section_id' => $w['section'], 'grade_level_id' => $w['grade'],
            'subject_id' => $subject, 'term_start_date' => $row->start_date, 'term_end_date' => $row->end_date, 'title' => 'T'.random_int(1, 99999),
            'scheduled_date' => $row->start_date, 'maximum_score' => $max, 'assessment_type_id' => $type,
        ]);
    }

    private function mark(array $w, int $assessment, int $student, ?string $score, string $status = 'graded'): void
    {
        $term = DB::table('assessments')->where('id', $assessment)->value('academic_term_id');
        $this->markIn($w, $term, $assessment, $student, $score, $status);
    }

    private function markIn(array $w, int $term, int $assessment, int $student, ?string $score, string $status = 'graded'): void
    {
        $assessmentRow = DB::table('assessments')->find($assessment);
        DB::table('student_marks')->insert([
            'assessment_id' => $assessment, 'student_enrollment_id' => DB::table('student_enrollments')->where('student_id', $student)->value('id'), 'student_id' => $student,
            'academic_year_id' => $w['year'], 'academic_term_id' => $term, 'class_section_id' => $w['section'], 'grade_level_id' => $w['grade'], 'subject_id' => $assessmentRow->subject_id,
            'scheduled_date' => $assessmentRow->scheduled_date, 'maximum_score' => $assessmentRow->maximum_score, 'status' => $status, 'score' => $status === 'graded' ? $score : null,
            'recorded_by_user_id' => $w['actor'],
        ]);
    }
}
