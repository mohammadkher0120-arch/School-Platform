<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\LinkUserRequest;
use App\Http\Requests\StoreGuardianRequest;
use App\Http\Requests\StoreGuardianStudentRequest;
use App\Http\Requests\UpdateGuardianRequest;
use App\Http\Requests\UpdateGuardianStudentRequest;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class GuardianController extends Controller
{
    use RespondsWithJson;

    public const DUPLICATE_LINK = 'This guardian and student already have a relationship record.';

    public const PRIMARY_CONFLICT = 'The student already has an active primary contact.';

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, ['q' => 'text', 'is_active' => ['true', 'false']]);
        $query = Guardian::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        if ($filters['is_active'] !== null) {
            $query->where('is_active', $filters['is_active'] === 'true');
        }
        if ($filters['q'] !== null) {
            $pattern = $this->likePattern($filters['q']);
            $query->where(fn ($match) => $match->where('name_ar', 'ilike', $pattern)->orWhere('name_en', 'ilike', $pattern)
                ->orWhere('national_id', 'ilike', $pattern)->orWhere('primary_phone', 'ilike', $pattern)->orWhere('email', 'ilike', $pattern));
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
                'has_custody' => $attributes['has_custody'] ?? false,
                'can_pickup' => $attributes['can_pickup'] ?? false,
            ]);

            $link = $this->links()->find($id);
            abort_if($link === null, 500);

            return $link;
        });

        return $this->response(['data' => $this->relationshipData($link)], 201);
    }

    public function handlesContentionGenerically(): bool
    {
        return false;
    }

    public function updateLink(UpdateGuardianStudentRequest $request, string $guardian, string $student): JsonResponse
    {
        $attributes = $request->validated();
        $this->identifier($guardian);
        $this->identifier($student);
        $link = DB::transaction(function () use ($attributes, $guardian, $student): object {
            $current = $this->links()->where('guardian_id', $guardian)->where('student_id', $student)->lockForUpdate()->first();
            abort_if($current === null, 404);
            $next = [...(array) $current, ...$attributes];
            if ($next['is_primary_contact'] && $next['is_active']
                && $this->links()->where('student_id', $student)->where('id', '<>', $current->id)
                    ->where('is_primary_contact', true)->where('is_active', true)->exists()) {
                $this->conflict(self::PRIMARY_CONFLICT);
            }
            $this->links()->where('id', $current->id)->update([...$attributes, 'updated_at' => now()]);

            return $this->links()->find($current->id);
        });

        return $this->response(['data' => $this->relationshipData($link)]);
    }

    public function forStudent(Request $request, string $student): JsonResponse
    {
        $filters = $this->listQuery($request);
        $this->identifier($student);
        abort_unless(Student::query()->whereKey($student)->exists(), 404);
        $query = $this->links()->join('public.guardians', 'guardians.id', '=', 'guardian_student.guardian_id')
            ->whereNull('guardians.deleted_at')->where('guardian_student.student_id', $student)
            ->orderBy('guardian_student.id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('guardian_student.id', '>', $filters['after_id']);
        }

        return $this->page($query->get([
            'guardian_student.id', 'guardian_student.guardian_id', 'guardian_student.student_id', 'guardian_student.relationship_type',
            'guardian_student.is_primary_contact', 'guardian_student.is_emergency_contact', 'guardian_student.has_custody',
            'guardian_student.can_pickup', 'guardian_student.is_active', 'guardians.name_ar as guardian_name_ar',
            'guardians.name_en as guardian_name_en', 'guardians.primary_phone as guardian_primary_phone',
        ]), fn (object $link): array => [
            ...$this->relationshipData($link),
            'guardian' => ['name_ar' => $link->guardian_name_ar, 'name_en' => $link->guardian_name_en, 'primary_phone' => $link->guardian_primary_phone],
        ]);
    }

    public function linkUser(LinkUserRequest $request, string $guardian): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $guardian): Guardian {
            $record = $this->findGuardian($guardian, 'for no key update nowait');
            $user = User::query()->lockForUpdate()->find($request->validated('user_id'));
            abort_if($user === null, 404);
            if (! $user->is_active) {
                $this->conflict('The user account is disabled.');
            }
            $record->user_id = $user->getKey();
            $record->save();

            return $record;
        });

        return $this->response(['data' => $this->detail($record)]);
    }

    public function unlinkUser(string $guardian): JsonResponse
    {
        $record = DB::transaction(function () use ($guardian): Guardian {
            $record = $this->findGuardian($guardian, 'for no key update nowait');
            $record->user_id = null;
            $record->save();

            return $record;
        });

        return $this->response(['data' => $this->detail($record)]);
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
            'national_id' => $record->national_id,
            'user_id' => $record->user_id === null ? null : (string) $record->user_id,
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
