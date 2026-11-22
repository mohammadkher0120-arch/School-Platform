<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSubjectRequest;
use App\Http\Requests\UpdateSubjectRequest;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubjectController extends Controller
{
    private const PAGE_SIZE = 50;

    public function index(Request $request): JsonResponse
    {
        $query = Subject::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if (($afterId = $this->afterId($request)) !== null) {
            $query->where('id', '>', $afterId);
        }

        $subjects = $query->get(['id', 'code', 'name_ar', 'name_en', 'is_active']);
        $page = $subjects->take(self::PAGE_SIZE);

        return $this->subjectResponse([
            'data' => $page->map($this->subjectData(...))->all(),
            'meta' => ['next_after_id' => $subjects->count() > self::PAGE_SIZE ? (string) $page->last()->getKey() : null],
        ]);
    }

    public function show(string $subject): JsonResponse
    {
        return $this->subjectResponse(['data' => $this->subjectData($this->findSubject($subject))]);
    }

    public function store(StoreSubjectRequest $request): JsonResponse
    {
        $record = new Subject($request->safe()->except(['code']));
        $record->code = $request->validated('code');
        $record = DB::transaction(function () use ($record): Subject {
            DB::statement('LOCK TABLE public.subjects IN ROW EXCLUSIVE MODE NOWAIT');
            abort_unless($record->save(), 500);

            return $record->refresh();
        });

        return $this->subjectResponse(['data' => $this->subjectData($record)], 201);
    }

    public function update(UpdateSubjectRequest $request, string $subject): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($subject, $attributes): Subject {
            DB::statement('LOCK TABLE public.subjects IN ROW EXCLUSIVE MODE NOWAIT');
            $record = $this->findSubject($subject, lock: true);
            $record->fill($attributes);
            if ($record->isDirty()) {
                abort_unless($record->save(), 500);
            }

            return $record;
        });

        return $this->subjectResponse(['data' => $this->subjectData($record)]);
    }

    private function findSubject(string $id, bool $lock = false): Subject
    {
        abort_unless($this->validId($id), 404);
        $query = Subject::query();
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

    private function subjectData(Subject $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'code' => $record->code,
            'name_ar' => $record->name_ar,
            'name_en' => $record->name_en,
            'is_active' => $record->is_active,
        ];
    }

    private function subjectResponse(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store, private']);
    }
}
