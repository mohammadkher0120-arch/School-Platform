<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\Student;
use App\Models\StudentAttendanceRecord;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PostgresSchemaInvariantTestCase;

class FactoriesTest extends PostgresSchemaInvariantTestCase
{
    /**
     * @return array<string, array{0: class-string<Model>}>
     */
    public static function models(): array
    {
        $cases = [];
        foreach (glob(dirname(__DIR__, 2).'/app/Models/*.php') as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $cases[basename($file, '.php')] = [$class];
        }

        return $cases;
    }

    /**
     * @param  class-string<Model>  $class
     *
     * @dataProvider models
     */
    #[DataProvider('models')]
    public function test_every_model_has_a_factory_that_writes_a_valid_row(string $class): void
    {
        $record = $class::factory()->create();

        $this->assertTrue($record->exists);
        $this->assertSame(1, DB::table($record->getTable())->where($record->getKeyName(), $record->getKey())->count());
        $this->assertSame(1, $class::query()->whereKey($record->getKey())->count());
    }

    public function test_related_factories_keep_denormalised_columns_consistent(): void
    {
        $record = StudentAttendanceRecord::factory()->create();

        $section = ClassSection::query()->findOrFail($record->class_section_id);
        $enrollment = StudentEnrollment::query()->findOrFail($record->student_enrollment_id);
        $this->assertSame($section->academic_year_id, $record->academic_year_id);
        $this->assertSame($section->getKey(), $enrollment->class_section_id);
        $this->assertSame($enrollment->student_id, $record->student_id);
    }

    public function test_year_and_term_states_compose(): void
    {
        $year = AcademicYear::factory()->current()->locked()->create();
        $terms = collect([1, 2, 3])->map(fn (int $order): AcademicTerm => AcademicTerm::factory()->order($order)->create(['academic_year_id' => $year->getKey()]));

        $this->assertTrue($year->is_current);
        $this->assertTrue($year->is_locked);
        $this->assertCount(3, $terms);
        $this->assertCount(3, $terms->pluck('start_date')->unique());
    }

    public function test_many_records_can_be_made_without_clashing_on_unique_columns(): void
    {
        $this->assertCount(5, AcademicYear::factory()->count(5)->create());
        $this->assertCount(6, Student::factory()->count(6)->create());
        $this->assertCount(4, Subject::factory()->count(4)->create());
    }
}
