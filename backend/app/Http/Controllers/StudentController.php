<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    private const PAGE_SIZE = 50;

    public function index(Request $request): JsonResponse
    {
        $afterId = $this->afterId($request);
        $query = Student::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($afterId !== null) {
            $query->where('id', '>', $afterId);
        }

        $students = $query->get(['id', 'student_number', 'name_ar', 'name_en', 'status']);
        $page = $students->take(self::PAGE_SIZE);

        return $this->profileResponse([
            'data' => $page->map($this->summary(...))->all(),
            'meta' => [
                'next_after_id' => $students->count() > self::PAGE_SIZE ? (string) $page->last()->getKey() : null,
            ],
        ]);
    }

    public function show(string $student): JsonResponse
    {
        return $this->profileResponse(['data' => $this->detail($this->findStudent($student))]);
    }

    public function store(StoreStudentRequest $request): JsonResponse
    {
        $student = new Student($request->safe()->except(['student_number']));
        $student->student_number = $request->validated('student_number');

        $student = DB::transaction(function () use ($student): Student {
            abort_unless($student->save(), 500);

            return $student->refresh();
        });

        return $this->profileResponse(['data' => $this->detail($student)], 201);
    }

    public function update(UpdateStudentRequest $request, string $student): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($student, $attributes): Student {
            $record = $this->findStudent($student, lock: true);
            $record->fill($attributes);
            if ($record->isDirty()) {
                abort_unless($record->save(), 500);
            }

            return $record;
        });

        return $this->profileResponse(['data' => $this->detail($record)]);
    }

    private function afterId(Request $request): ?string
    {
        $query = $request->query->all();
        $raw = (string) $request->server->get('QUERY_STRING', '');
        if ($query === [] && $raw === '') {
            return null;
        }

        [$key, $value] = array_pad(explode('=', $raw, 2), 2, '');
        $value = ltrim(urldecode($value), '0');
        if (array_keys($query) !== ['after_id'] || urldecode($key) !== 'after_id' || str_contains($raw, '&')
            || ! $this->validId($value)) {
            throw ValidationException::withMessages(['after_id' => 'Supply one positive student identifier within the bigint range.']);
        }

        return $value;
    }

    private function validId(string $id): bool
    {
        return preg_match('/\A[1-9][0-9]{0,18}\z/', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0);
    }

    private function findStudent(string $id, bool $lock = false): Student
    {
        abort_unless($this->validId($id), 404);
        $query = Student::query();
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
            'gender' => $student->gender,
            'birth_date' => $student->birth_date?->format('Y-m-d'),
            'admission_date' => $student->admission_date?->format('Y-m-d'),
        ];
    }

    private function profileResponse(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store, private']);
    }
}
