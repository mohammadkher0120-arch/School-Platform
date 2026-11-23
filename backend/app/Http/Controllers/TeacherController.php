<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\LinkUserRequest;
use App\Http\Requests\StoreTeacherRequest;
use App\Http\Requests\UpdateTeacherRequest;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeacherController extends Controller
{
    use RespondsWithJson;

    public function handlesContentionGenerically(): bool
    {
        return false;
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, ['q' => 'text', 'is_active' => ['true', 'false']]);
        $query = Teacher::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        if ($filters['is_active'] !== null) {
            $query->where('is_active', $filters['is_active'] === 'true');
        }
        if ($filters['q'] !== null) {
            $pattern = $this->likePattern($filters['q']);
            $query->where(fn ($match) => $match->where('employee_number', 'ilike', $pattern)->orWhere('name_ar', 'ilike', $pattern)
                ->orWhere('name_en', 'ilike', $pattern)->orWhere('national_id', 'ilike', $pattern));
        }

        return $this->page($query->get(['id', 'employee_number', 'name_ar', 'name_en', 'is_active']), $this->summary(...));
    }

    public function show(string $teacher): JsonResponse
    {
        return $this->respond($this->detail($this->findTeacher($teacher)));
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

        return $this->respond($this->summary($record), 201);
    }

    public function update(UpdateTeacherRequest $request, string $teacher): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($teacher, $attributes): Teacher {
            DB::statement('LOCK TABLE public.teachers IN ROW EXCLUSIVE MODE NOWAIT');
            $record = $this->findTeacher($teacher, lock: true);
            $record->fill($attributes);
            if ($record->isDirty('is_active') && ! $record->is_active && $this->hasCurrentAssignments($record)) {
                $this->conflict('The teacher has active class assignments. End them before deactivating the teacher.');
            }
            if ($record->isDirty()) {
                abort_unless($record->save(), 500);
            }

            return $record;
        });

        return $this->respond($this->summary($record));
    }

    public function linkUser(LinkUserRequest $request, string $teacher): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $teacher): Teacher {
            $record = $this->findTeacher($teacher, lock: true);
            $user = User::query()->lockForUpdate()->find($request->validated('user_id'));
            if ($user === null) {
                abort(404);
            }
            if (! $user->is_active) {
                $this->conflict('The user account is disabled.');
            }
            $record->user_id = $user->getKey();
            $record->save();

            return $record;
        });

        return $this->respond($this->detail($record));
    }

    public function unlinkUser(string $teacher): JsonResponse
    {
        $record = DB::transaction(function () use ($teacher): Teacher {
            $record = $this->findTeacher($teacher, lock: true);
            $record->user_id = null;
            $record->save();

            return $record;
        });

        return $this->respond($this->detail($record));
    }

    private function hasCurrentAssignments(Teacher $teacher): bool
    {
        return DB::table('public.teacher_class_assignments')->where('teacher_id', $teacher->getKey())->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', DB::raw('current_date')))->exists();
    }

    private function findTeacher(string $id, bool $lock = false): Teacher
    {
        $this->identifier($id);
        $query = Teacher::query();
        if ($lock) {
            $query->lock('for no key update nowait');
        }
        $record = $query->find($id);
        abort_if($record === null, 404);

        return $record;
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

    private function detail(Teacher $record): array
    {
        return [
            ...$this->summary($record),
            'national_id' => $record->national_id,
            'user_id' => $record->user_id === null ? null : (string) $record->user_id,
            'specialization' => $record->specialization,
            'qualification' => $record->qualification,
            'hire_date' => $record->hire_date?->format('Y-m-d'),
            'gender' => $record->gender,
            'birth_date' => $record->birth_date?->format('Y-m-d'),
        ];
    }
}
