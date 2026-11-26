<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\EnrollmentStatus;
use App\Enums\NotificationType;
use App\Models\Student;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes one notification per recipient. Recipients are resolved when the job runs: every student actively enrolled
 * in a group, or the given students, as long as they have a login. The unique dedupe key makes a retry harmless.
 */
final class DeliverNotifications implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /**
     * @param  array<string, scalar|null>  $data
     * @param  list<int>  $studentIds
     */
    public function __construct(
        public readonly NotificationType $type,
        public readonly string $dedupeKey,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data,
        public readonly ?int $groupId = null,
        public readonly array $studentIds = [],
    ) {}

    public function handle(): void
    {
        $userIds = Student::query()
            ->whereNotNull('user_id')
            ->when($this->groupId !== null, fn (Builder $query) => $query->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                ->where('group_id', $this->groupId)
                ->where('status', EnrollmentStatus::Active->value)))
            ->when($this->groupId === null, fn (Builder $query) => $query->whereIn('id', $this->studentIds))
            ->pluck('user_id');

        $data = json_encode((object) $this->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ($userIds->chunk(500) as $chunk) {
            DB::table('notifications')->insertOrIgnore($chunk->map(fn (mixed $userId): array => [
                'user_id' => (int) $userId,
                'type' => $this->type->value,
                'title' => $this->title,
                'body' => $this->body,
                'data' => $data,
                'dedupe_key' => $this->dedupeKey,
            ])->values()->all());
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Notification delivery failed.', [
            'type' => $this->type->value,
            'dedupe_key' => $this->dedupeKey,
            'group_id' => $this->groupId,
            'student_count' => count($this->studentIds),
            'exception' => $exception::class,
        ]);
    }
}
