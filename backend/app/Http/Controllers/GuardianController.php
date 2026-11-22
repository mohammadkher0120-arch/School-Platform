<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGuardianRequest;
use App\Http\Requests\StoreGuardianStudentRequest;
use App\Http\Requests\UpdateGuardianRequest;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class GuardianController extends Controller
{
    private const PAGE_SIZE = 50;

    public const DUPLICATE_LINK = 'This guardian and student already have a relationship record.';

    public const PRIMARY_CONFLICT = 'The student already has an active primary contact.';

    public function index(Request $request): JsonResponse
    {
        $query = Guardian::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if (($afterId = $this->afterId($request)) !== null) {
            $query->where('id', '>', $afterId);
        }

        return $this->page($query->get(['id', 'name_ar', 'name_en', 'is_active']), $this->summary(...));
    }

    public function show(string $guardian): JsonResponse
    {
        return $this->response(['data' => $this->detail($this->findGuardian($guardian))]);
    }

    public function store(StoreGuardianRequest $request): JsonResponse
    {
        $record = new Guardian($request->validated());
        $record = DB::transaction(function () use ($record): Guardian {
            abort_unless($record->save(), 500);

            return $record->refresh();
        });

        return $this->response(['data' => $this->summary($record)], 201);
    }

    public function update(UpdateGuardianRequest $request, string $guardian): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $guardian): Guardian {
            DB::statement('LOCK TABLE public.guardians IN ROW EXCLUSIVE MODE NOWAIT');
            $record = $this->findGuardian($guardian, 'for no key update nowait');
            $record->fill($request->validated());
            if ($record->isDirty()) {
                abort_unless($record->save(), 500);
            }

            return $record;
        });

        return $this->response(['data' => $this->summary($record)]);
    }

    public function students(Request $request, string $guardian): JsonResponse
    {
        $afterId = $this->afterId($request);
        $record = $this->findGuardian($guardian);
        $query = $this->links()->where('guardian_id', $record->getKey())->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($afterId !== null) {
            $query->where('id', '>', $afterId);
        }

        return $this->page($query->get([
            'id', 'guardian_id', 'student_id', 'relationship_type', 'is_primary_contact',
            'is_emergency_contact', 'has_custody', 'can_pickup', 'is_active',
        ]), $this->relationshipData(...));
    }

    public function linkStudent(StoreGuardianStudentRequest $request, string $guardian): JsonResponse
    {
        $attributes = $request->validated();
        $link = DB::transaction(function () use ($attributes, $guardian): object {
            // After the student lock, the primary-contact check needs a fresh snapshot.
            if (DB::scalar("select current_setting('transaction_isolation')") !== 'read committed') {
                throw new RuntimeException('Guardian relationships require READ COMMITTED isolation.');
            }
            DB::statement('LOCK TABLE public.guardians, public.students IN ROW SHARE MODE NOWAIT');
            DB::statement('LOCK TABLE public.guardian_student IN ROW EXCLUSIVE MODE NOWAIT');
            $record = $this->findGuardian($guardian, 'for share nowait');
            $student = Student::query()->lock('for no key update nowait')->find($attributes['student_id']);
            abort_if($student === null, 404);
            $this->rejectConflictIf(! $record->is_active || $student->status !== 'active', 'The guardian and student must both be active.');

            $links = $this->links()->where('student_id', $student->getKey());
            $this->rejectConflictIf((clone $links)->where('guardian_id', $record->getKey())->exists(), self::DUPLICATE_LINK);
            $primary = $attributes['is_primary_contact'] ?? false;
            $this->rejectConflictIf($primary && $links->where('is_primary_contact', true)->where('is_active', true)->exists(), self::PRIMARY_CONFLICT);

            $id = $this->links()->insertGetId([
                'guardian_id' => $record->getKey(),
                'student_id' => $student->getKey(),
                'relationship_type' => $attributes['relationship_type'],
                'is_primary_contact' => $primary,
                'is_emergency_contact' => $attributes['is_emergency_contact'] ?? false,
            ]);

            $link = $this->links()->find($id);
            abort_if($link === null, 500);

            return $link;
        });

        return $this->response(['data' => $this->relationshipData($link)], 201);
    }

    private function findGuardian(string $id, ?string $lock = null): Guardian
    {
        abort_unless(Guardian::isValidIdentifier($id), 404);
        $query = Guardian::query();
        if ($lock !== null) {
            $query->lock($lock);
        }
        $record = $query->find($id);
        abort_if($record === null, 404);

        return $record;
    }

    private function links(): Builder
    {
        return DB::table('public.guardian_student');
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
            || ! Guardian::isValidIdentifier($value)) {
            throw ValidationException::withMessages(['after_id' => 'Supply one positive identifier within the bigint range.']);
        }

        return $value;
    }

    private function page(Collection $records, callable $data): JsonResponse
    {
        $page = $records->take(self::PAGE_SIZE);

        return $this->response([
            'data' => $page->map($data)->all(),
            'meta' => ['next_after_id' => $records->count() > self::PAGE_SIZE ? (string) $page->last()->id : null],
        ]);
    }

    private function summary(Guardian $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'name_ar' => $record->name_ar,
            'name_en' => $record->name_en,
            'is_active' => $record->is_active,
        ];
    }

    private function detail(Guardian $record): array
    {
        return [
            ...$this->summary($record),
            'primary_phone' => $record->primary_phone,
            'secondary_phone' => $record->secondary_phone,
            'email' => $record->email,
            'occupation' => $record->occupation,
            'address' => $record->address,
        ];
    }

    private function relationshipData(object $link): array
    {
        return [
            'id' => (string) $link->id,
            'guardian_id' => (string) $link->guardian_id,
            'student_id' => (string) $link->student_id,
            'relationship_type' => $link->relationship_type,
            'is_primary_contact' => (bool) $link->is_primary_contact,
            'is_emergency_contact' => (bool) $link->is_emergency_contact,
            'has_custody' => (bool) $link->has_custody,
            'can_pickup' => (bool) $link->can_pickup,
            'is_active' => (bool) $link->is_active,
        ];
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store, private']);
    }

    private function rejectConflictIf(bool $condition, string $message): void
    {
        if ($condition) {
            abort($this->response(['message' => $message], 409));
        }
    }
}
