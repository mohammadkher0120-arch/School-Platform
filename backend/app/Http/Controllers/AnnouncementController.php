<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StoreAnnouncementRequest;
use App\Http\Requests\UpdateAnnouncementRequest;
use App\Services\Announcements\AnnouncementAudience;
use App\Support\Keyset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Managing announcements, and the feed of those that reach the signed-in user.
 */
class AnnouncementController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly AnnouncementAudience $audience) {}

    /** Every announcement, including scheduled and expired ones. */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, ['audience' => StoreAnnouncementRequest::AUDIENCES, 'status' => ['scheduled', 'active', 'expired']]);
        $query = $this->base()->select('announcement.*')->selectRaw('(select count(*) from public.announcement_reads where announcement_id = announcement.id) as reads_count');
        if ($filters['audience'] !== null) {
            $query->where('announcement.audience', $filters['audience']);
        }
        match ($filters['status']) {
            'scheduled' => $query->where('announcement.publish_at', '>', now()),
            'active' => $this->audience->active($query),
            'expired' => $query->whereNotNull('announcement.expires_at')->where('announcement.expires_at', '<=', now()),
            default => null,
        };
        Keyset::apply($query, $filters['after_id'], 'public.announcements', ['publish_at' => 'desc']);

        return $this->page($query->get(), fn (object $row): array => $this->present($row, managing: true));
    }

    public function show(string $announcement): JsonResponse
    {
        $row = $this->base()->select('announcement.*')->selectRaw('(select count(*) from public.announcement_reads where announcement_id = announcement.id) as reads_count')
            ->where('announcement.id', $this->identifier($announcement))->first();
        abort_if($row === null, 404);

        return $this->respond($this->present($row, managing: true));
    }

    public function store(StoreAnnouncementRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->targetsExist($data['grade_level_id'] ?? null, $data['class_section_id'] ?? null);
        $id = DB::table('public.announcements')->insertGetId([
            'title' => $data['title'], 'body' => $data['body'], 'audience' => $data['audience'],
            'grade_level_id' => $data['grade_level_id'] ?? null, 'class_section_id' => $data['class_section_id'] ?? null,
            'publish_at' => $data['publish_at'] ?? now(), 'expires_at' => $data['expires_at'] ?? null,
            'created_by_user_id' => $request->user('web')->getAuthIdentifier(),
        ]);

        return $this->respond($this->present($this->base()->select('announcement.*')->selectRaw('0 as reads_count')->where('announcement.id', $id)->first(), managing: true), 201);
    }

    public function update(UpdateAnnouncementRequest $request, string $announcement): JsonResponse
    {
        $id = $this->identifier($announcement);
        $data = $request->validated();
        DB::transaction(function () use ($id, $data): void {
            $row = DB::table('public.announcements')->where('id', $id)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $merged = array_replace((array) $row, array_filter($data, fn ($value, $key): bool => $value !== null || in_array($key, ['grade_level_id', 'class_section_id', 'expires_at'], true), ARRAY_FILTER_USE_BOTH));
            // Changing the audience replaces the target unless the request names a new one.
            if (isset($data['audience']) && $data['audience'] !== $row->audience) {
                $merged['grade_level_id'] = $data['grade_level_id'] ?? null;
                $merged['class_section_id'] = $data['class_section_id'] ?? null;
            }
            $this->validateMerged($merged);
            $this->targetsExist($merged['grade_level_id'], $merged['class_section_id']);
            DB::table('public.announcements')->where('id', $id)->update([
                'title' => $merged['title'], 'body' => $merged['body'], 'audience' => $merged['audience'],
                'grade_level_id' => $merged['grade_level_id'], 'class_section_id' => $merged['class_section_id'],
                'publish_at' => $merged['publish_at'], 'expires_at' => $merged['expires_at'], 'updated_at' => now(),
            ]);
        });

        return $this->show($announcement);
    }

    public function destroy(string $announcement): JsonResponse
    {
        abort_if(DB::table('public.announcements')->where('id', $this->identifier($announcement))->delete() === 0, 404);

        return response()->json(null, 204, ['Cache-Control' => 'no-store, private']);
    }

    /** The announcements that currently reach the signed-in user, newest first. */
    public function feed(Request $request): JsonResponse
    {
        $user = (int) $request->user('web')->getAuthIdentifier();
        $filters = $this->listQuery($request, ['status' => ['all', 'unread']]);
        $query = $this->audience->reaching($this->base(), $user)->select('announcement.*')
            ->selectRaw('exists (select 1 from public.announcement_reads where announcement_id = announcement.id and user_id = ?) as is_read', [$user]);
        if ($filters['status'] === 'unread') {
            $query->whereNotExists(fn (Builder $read) => $read->from('public.announcement_reads as seen')->selectRaw('1')
                ->whereColumn('seen.announcement_id', 'announcement.id')->where('seen.user_id', $user));
        }
        Keyset::apply($query, $filters['after_id'], 'public.announcements', ['publish_at' => 'desc']);

        return $this->page($query->get(), fn (object $row): array => $this->present($row, managing: false));
    }

    public function feedShow(Request $request, string $announcement): JsonResponse
    {
        $user = (int) $request->user('web')->getAuthIdentifier();
        $row = $this->audience->reaching($this->base(), $user)->where('announcement.id', $this->identifier($announcement))->select('announcement.*')
            ->selectRaw('exists (select 1 from public.announcement_reads where announcement_id = announcement.id and user_id = ?) as is_read', [$user])->first();
        abort_if($row === null, 404);

        return $this->respond($this->present($row, managing: false));
    }

    public function markRead(Request $request, string $announcement): JsonResponse
    {
        if ($request->all() !== []) {
            throw ValidationException::withMessages(['payload' => 'This request takes no input.']);
        }
        $user = (int) $request->user('web')->getAuthIdentifier();
        $id = $this->identifier($announcement);
        abort_unless($this->audience->reaching($this->base(), $user)->where('announcement.id', $id)->exists(), 404);
        DB::table('public.announcement_reads')->insertOrIgnore(['announcement_id' => $id, 'user_id' => $user]);

        return $this->feedShow($request, $announcement);
    }

    private function base(): Builder
    {
        return DB::table('public.announcements as announcement');
    }

    /**
     * @param  array<string, mixed>  $merged
     */
    private function validateMerged(array $merged): void
    {
        $audience = $merged['audience'];
        $problem = match (true) {
            $audience === 'grade_level' && ($merged['grade_level_id'] === null || $merged['class_section_id'] !== null) => ['grade_level_id', 'A grade-level announcement names a grade level and no class section.'],
            $audience === 'class_section' && ($merged['class_section_id'] === null || $merged['grade_level_id'] !== null) => ['class_section_id', 'A class-section announcement names a class section and no grade level.'],
            in_array($audience, ['school', 'guardians'], true) && ($merged['grade_level_id'] !== null || $merged['class_section_id'] !== null) => ['audience', 'This audience takes no grade level or class section.'],
            $merged['expires_at'] !== null && CarbonImmutable::parse($merged['expires_at'])->lessThanOrEqualTo(CarbonImmutable::parse($merged['publish_at'])) => ['expires_at', 'The expiry must be after the publish time.'],
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem[0] => $problem[1]]);
        }
    }

    private function targetsExist(mixed $grade, mixed $section): void
    {
        if ($grade !== null && ! DB::table('public.grade_levels')->where('id', $grade)->exists()) {
            throw ValidationException::withMessages(['grade_level_id' => 'The grade level does not exist.']);
        }
        if ($section !== null && ! DB::table('public.class_sections')->where('id', $section)->exists()) {
            throw ValidationException::withMessages(['class_section_id' => 'The class section does not exist.']);
        }
    }

    private function present(object $row, bool $managing): array
    {
        $now = CarbonImmutable::now();
        $status = match (true) {
            CarbonImmutable::parse($row->publish_at)->greaterThan($now) => 'scheduled',
            $row->expires_at !== null && CarbonImmutable::parse($row->expires_at)->lessThanOrEqualTo($now) => 'expired',
            default => 'active',
        };

        return [
            'id' => (string) $row->id, 'title' => $row->title, 'body' => $row->body, 'audience' => $row->audience,
            'grade_level_id' => $row->grade_level_id === null ? null : (string) $row->grade_level_id,
            'class_section_id' => $row->class_section_id === null ? null : (string) $row->class_section_id,
            'publish_at' => $row->publish_at, 'expires_at' => $row->expires_at, 'status' => $status,
        ] + ($managing
            ? ['created_by_user_id' => (string) $row->created_by_user_id, 'reads_count' => (int) $row->reads_count, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at]
            : ['is_read' => (bool) $row->is_read]);
    }
}
