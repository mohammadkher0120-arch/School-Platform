<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    use RespondsWithJson;

    /** Enrollment states that keep a student attached to a class section. */
    private const OPEN_ENROLLMENTS = ['active', 'suspended'];

    public function handlesContentionGenerically(): bool
    {
        return false;
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, ['q' => 'text', 'status' => Student::STATUSES, 'archived' => ['only', 'with']]);
        $query = Student::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['archived'] === 'only') {
            $query->onlyTrashed();
        } elseif ($filters['archived'] === 'with') {
            $query->withTrashed();
        }
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }
        if ($filters['q'] !== null) {
            $pattern = $this->likePattern($filters['q']);
            $query->where(fn ($match) => $match->where('student_number', 'ilike', $pattern)->orWhere('name_ar', 'ilike', $pattern)
                ->orWhere('name_en', 'ilike', $pattern)->orWhere('national_id', 'ilike', $pattern));
        }

        return $this->page($query->get(['id', 'student_number', 'name_ar', 'name_en', 'status']), $this->summary(...));
    }

    public function show(string $student): JsonResponse
    {
        return $this->respond($this->detail($this->findStudent($student)));
    }

    public function store(StoreStudentRequest $request): JsonResponse
    {
        $student = new Student($request->safe()->except(['student_number']));
        $student->student_number = $request->validated('student_number');

        $student = DB::transaction(function () use ($student): Student {
            abort_unless($student->save(), 500);

            return $student->refresh();
        });

        return $this->respond($this->detail($student), 201);
    }

    public function update(UpdateStudentRequest $request, string $student): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($student, $attributes): Student {
            $record = $this->findStudent($student, lock: true);
            $record->fill($attributes);
            if ($record->isDirty('status') && $record->status !== 'active' && $this->hasOpenEnrollment($record)) {
                $this->conflict('Withdraw or suspend the student enrollment before changing the student status.');
            }
            if ($record->isDirty()) {
                abort_unless($record->save(), 500);
            }

            return $record;
        });

        return $this->respond($this->detail($record));
    }

    public function archive(string $student): JsonResponse
    {
        $record = DB::transaction(function () use ($student): Student {
            $record = $this->findStudent($student, lock: true, withArchived: true);
            if ($record->trashed()) {
                $this->conflict('The student is already archived.');
            }
            if ($this->hasOpenEnrollment($record)) {
                $this->conflict('The student has an open enrollment. Withdraw it before archiving the student.');
            }
            $record->delete();

            return $record;
        });

        return $this->respond($this->detail($record));
    }

    public function restore(string $student): JsonResponse
    {
        $record = DB::transaction(function () use ($student): Student {
            $record = $this->findStudent($student, lock: true, withArchived: true);
            if (! $record->trashed()) {
                $this->conflict('The student is not archived.');
            }
            $record->restore();

            return $record;
        });

        return $this->respond($this->detail($record));
    }

    private function hasOpenEnrollment(Student $student): bool
    {
        return DB::table('public.student_enrollments')->where('student_id', $student->getKey())
            ->whereIn('status', self::OPEN_ENROLLMENTS)->exists();
    }

    private function findStudent(string $id, bool $lock = false, bool $withArchived = false): Student
    {
        $this->identifier($id);
        $query = $withArchived ? Student::withTrashed() : Student::query();
        if ($lock) {
            $query->lock('for no key update nowait');
        }
        $student = $query->find($id);
        abort_if($student === null, 404);

        return $student;
    }

    private function summary(Student $student): array
    {
        return [
            // A decimal string keeps the full PostgreSQL bigint value in JSON clients.
            'id' => (string) $student->getKey(),
            'student_number' => $student->student_number,
            'name_ar' => $student->name_ar,
            'name_en' => $student->name_en,
            'status' => $student->status,
        ];
    }

    private function detail(Student $student): array
    {
        return [
            ...$this->summary($student),
            'national_id' => $student->national_id,
            'gender' => $student->gender,
            'birth_date' => $student->birth_date?->format('Y-m-d'),
            'birth_place' => $student->birth_place,
            'nationality' => $student->nationality,
            'admission_date' => $student->admission_date?->format('Y-m-d'),
            'archived' => $student->trashed(),
        ];
    }
}
