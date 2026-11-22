<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTeacherRequest;
use App\Http\Requests\UpdateTeacherRequest;
use App\Models\Teacher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherController extends Controller
{
    private const PAGE_SIZE = 50;

    public function index(Request $request): JsonResponse
    {
        $query = Teacher::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if (($afterId = $this->afterId($request)) !== null) {
            $query->where('id', '>', $afterId);
        }

        $teachers = $query->get(['id', 'employee_number', 'name_ar', 'name_en', 'is_active']);
        $page = $teachers->take(self::PAGE_SIZE);

        return $this->profileResponse([
            'data' => $page->map($this->summary(...))->all(),
            'meta' => ['next_after_id' => $teachers->count() > self::PAGE_SIZE ? (string) $page->last()->getKey() : null],
        ]);
    }

    public function show(string $teacher): JsonResponse
    {
        $record = $this->findTeacher($teacher);

        return $this->profileResponse(['data' => [
            ...$this->summary($record),
            'specialization' => $record->specialization,
            'qualification' => $record->qualification,
            'hire_date' => $record->hire_date?->format('Y-m-d'),
            'gender' => $record->gender,
            'birth_date' => $record->birth_date?->format('Y-m-d'),
        ]]);
    }

    public function store(StoreTeacherRequest $request): JsonResponse
    {
        $record = new Teacher($request->safe()->except(['employee_number', 'national_id']));
        $record->employee_number = $request->validated('employee_number');
        $record->national_id = $request->validated('national_id');
        $record = DB::transaction(function () use ($record): Teacher {
            DB::statement('LOCK TABLE public.teachers IN ROW EXCLUSIVE MODE NOWAIT');
            abort_unless($record->save(), 500);

            return $record->refresh();
        });

        return $this->profileResponse(['data' => $this->summary($record)], 201);
    }

    public function update(UpdateTeacherRequest $request, string $teacher): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($teacher, $attributes): Teacher {
            DB::statement('LOCK TABLE public.teachers IN ROW EXCLUSIVE MODE NOWAIT');
            $record = $this->findTeacher($teacher, lock: true);
            $record->fill($attributes);
            if ($record->isDirty()) {
                abort_unless($record->save(), 500);
            }

            return $record;
        });

        return $this->profileResponse(['data' => $this->summary($record)]);
    }

    private function findTeacher(string $id, bool $lock = false): Teacher
    {
        abort_unless($this->validId($id), 404);
        $query = Teacher::query();
        if ($lock) {
            $query->lock('for no key update nowait');
        }
        $record = $query->find($id);
        abort_if($record === null, 404);

        return $record;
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
            throw ValidationException::withMessages(['after_id' => 'Supply one positive identifier within the bigint range.']);
        }

        return $value;
    }

    private function validId(string $id): bool
    {
        return preg_match('/\A[1-9][0-9]{0,18}\z/', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0);
    }

    private function summary(Teacher $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'employee_number' => $record->employee_number,
            'name_ar' => $record->name_ar,
            'name_en' => $record->name_en,
            'is_active' => $record->is_active,
        ];
    }

    private function profileResponse(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store, private']);
    }
}
