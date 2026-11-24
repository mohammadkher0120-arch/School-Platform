<?php

namespace App\Jobs;

use App\Notifications\AbsenceAlert;
use App\Services\Notifications\GuardianNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Tells the guardians of a student who was marked absent. A student gets one alert per school day,
 * whatever the number of lessons they missed, and a record corrected away from absent sends nothing.
 */
class SendAbsenceAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /**
     * @param  'lesson'|'daily'  $source  Which attendance table the record ids belong to
     * @param  list<int>  $recordIds
     */
    public function __construct(public readonly string $source, public readonly array $recordIds)
    {
        $this->afterCommit();
    }

    /**
     * Queue an alert for the absent records among those just saved.
     *
     * @param  'lesson'|'daily'  $source
     * @param  iterable<object{id: int|string, status: string}>  $records
     */
    public static function forAbsent(string $source, iterable $records): void
    {
        $ids = [];
        foreach ($records as $record) {
            if ($record->status === 'absent') {
                $ids[] = (int) $record->id;
            }
        }
        if ($ids !== []) {
            self::dispatch($source, $ids);
        }
    }

    public function handle(GuardianNotifier $notifier): void
    {
        $query = $this->source === 'daily'
            ? DB::table('public.daily_attendance_records as record')->select('record.student_id', 'record.attendance_date as date')
            : DB::table('public.student_attendance_records as record')->join('public.attendance_sessions as session', 'session.id', '=', 'record.attendance_session_id')
                ->select('record.student_id', 'session.attendance_date as date');
        $absences = $query->whereIn('record.id', $this->recordIds)->where('record.status', 'absent')->distinct()->get();
        $names = DB::table('public.students')->whereIn('id', $absences->pluck('student_id'))->pluck('name_ar', 'id');

        foreach ($absences as $absence) {
            $notifier->notifyGuardiansOf((int) $absence->student_id, fn (): AbsenceAlert => new AbsenceAlert((int) $absence->student_id, $names[$absence->student_id], $absence->date));
        }
    }
}
