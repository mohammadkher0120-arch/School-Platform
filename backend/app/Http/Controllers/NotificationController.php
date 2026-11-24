<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Models\Guardian;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The signed-in user's own notifications: those sent to the account and to the guardian profiles linked to it.
 * No other user's notification is reachable.
 */
class NotificationController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, ['status' => ['all', 'unread']]);
        $query = $this->mine($request)->orderByDesc('seq')->limit(self::PAGE_SIZE + 1);
        if ($filters['status'] === 'unread') {
            $query->whereNull('read_at');
        }
        if ($filters['after_id'] !== null) {
            $query->where('seq', '<', $filters['after_id']);
        }
        $rows = $query->get();
        $page = $rows->take(self::PAGE_SIZE);

        return $this->respond($page->map(fn (object $row): array => $this->present($row))->values()->all(), 200, [
            'next_after_id' => $rows->count() > self::PAGE_SIZE ? (string) $page->last()->seq : null,
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return $this->respond(['unread' => $this->mine($request)->whereNull('read_at')->count()]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $this->noBody($request);
        abort_unless(Str::isUuid($notification), 404);
        $query = $this->mine($request)->where('id', $notification);
        abort_if(! (clone $query)->exists(), 404);
        (clone $query)->whereNull('read_at')->update(['read_at' => DB::raw('now()'), 'updated_at' => DB::raw('now()')]);

        return $this->respond($this->present((clone $query)->first()));
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $this->noBody($request);
        $updated = $this->mine($request)->whereNull('read_at')->update(['read_at' => DB::raw('now()'), 'updated_at' => DB::raw('now()')]);

        return $this->respond(['marked' => $updated]);
    }

    private function mine(Request $request): Builder
    {
        $user = $request->user('web');
        $guardians = DB::table('public.guardians')->where('user_id', $user->getAuthIdentifier())->select('id');

        return DB::table('public.notifications')->where(function (Builder $query) use ($user, $guardians): void {
            $query->where(fn (Builder $own) => $own->where('notifiable_type', (new User)->getMorphClass())->where('notifiable_id', $user->getAuthIdentifier()))
                ->orWhere(fn (Builder $linked) => $linked->where('notifiable_type', (new Guardian)->getMorphClass())->whereIn('notifiable_id', $guardians));
        });
    }

    private function noBody(Request $request): void
    {
        if ($request->all() !== []) {
            throw ValidationException::withMessages(['payload' => 'This request takes no input.']);
        }
    }

    private function present(object $row): array
    {
        $data = json_decode($row->data, true);
        unset($data['dedupe_key']);

        return [
            'id' => $row->id, 'cursor' => (string) $row->seq, 'kind' => $data['kind'] ?? $row->type, 'title' => $data['title'] ?? null, 'body' => $data['body'] ?? null,
            'data' => array_diff_key($data, array_flip(['kind', 'title', 'body'])), 'read_at' => $row->read_at, 'created_at' => $row->created_at,
        ];
    }
}
