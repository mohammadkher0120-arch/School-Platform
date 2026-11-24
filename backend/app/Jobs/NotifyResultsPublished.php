<?php

namespace App\Jobs;

use App\Notifications\ResultsPublished;
use App\Services\Notifications\GuardianNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Tells the guardians of every student in a result publication that the results are out.
 * A publication revoked before the job runs notifies nobody.
 */
class NotifyResultsPublished implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $publicationId)
    {
        $this->afterCommit();
    }

    public function handle(GuardianNotifier $notifier): void
    {
        $publication = DB::table('public.result_publications as publication')
            ->join('public.academic_years as year', 'year.id', '=', 'publication.academic_year_id')
            ->leftJoin('public.academic_terms as term', 'term.id', '=', 'publication.academic_term_id')
            ->where('publication.id', $this->publicationId)->where('publication.status', 'published')
            ->first(['publication.kind', 'year.name as year_name', 'term.name_ar as term_name']);
        if ($publication === null) {
            return;
        }
        $period = $publication->kind === 'term' ? "{$publication->term_name} - {$publication->year_name}" : "النتيجة السنوية {$publication->year_name}";

        $students = DB::table('public.result_student_totals as total')->join('public.students as student', 'student.id', '=', 'total.student_id')
            ->where('total.result_publication_id', $this->publicationId)->orderBy('student.id')->get(['student.id', 'student.name_ar']);
        foreach ($students as $student) {
            $notifier->notifyGuardiansOf((int) $student->id, fn (): ResultsPublished => new ResultsPublished($this->publicationId, (int) $student->id, $student->name_ar, $period));
        }
    }
}
