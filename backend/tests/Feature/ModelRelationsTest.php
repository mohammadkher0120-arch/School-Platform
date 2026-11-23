<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionMethod;
use Tests\Support\PostgresSchemaInvariantTestCase;

class ModelRelationsTest extends PostgresSchemaInvariantTestCase
{
    public function test_every_declared_relation_runs_against_the_schema(): void
    {
        $checked = 0;
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (! is_subclass_of($class, Model::class)) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $type = $method->getReturnType()?->getName();
                if ($method->class !== $class || $type === null || ! is_subclass_of($type, Relation::class)) {
                    continue;
                }
                $relation = (new $class)->{$method->name}();
                $relation->getQuery()->limit(1)->get();
                $checked++;
            }
        }

        $this->assertGreaterThan(60, $checked);
    }

    public function test_relations_resolve_the_linked_records(): void
    {
        $year = $this->createAcademicYear();
        $stage = $this->createEducationalStage();
        $grade = $this->createGradeLevel($stage);
        $section = $this->createClassSection($year, $grade);
        $user = $this->createUser();
        $teacher = $this->createTeacher($user);
        $student = $this->createStudent();
        $guardian = $this->createGuardian();
        $enrollment = $this->createEnrollment($student, $year, $grade, $section);
        DB::table('guardian_student')->insert(['guardian_id' => $guardian, 'student_id' => $student, 'relationship_type' => 'father', 'has_custody' => true]);

        $this->assertSame($teacher, User::query()->findOrFail($user)->teacher->getKey());
        $this->assertSame($user, Teacher::query()->findOrFail($teacher)->user->getKey());
        $record = StudentEnrollment::query()->findOrFail($enrollment);
        $this->assertSame($student, $record->student->getKey());
        $this->assertSame($section, $record->section->getKey());
        $this->assertSame($grade, $record->grade->getKey());
        $this->assertSame($year, $record->year->getKey());
        $this->assertSame([$enrollment], $record->section->enrollments->modelKeys());

        $linked = Student::query()->findOrFail($student)->guardians->sole();
        $this->assertSame($guardian, $linked->getKey());
        $this->assertSame('father', $linked->pivot->relationship_type);
        $this->assertTrue($linked->pivot->has_custody);
        $this->assertSame([$student], Guardian::query()->findOrFail($guardian)->students->modelKeys());
    }
}
