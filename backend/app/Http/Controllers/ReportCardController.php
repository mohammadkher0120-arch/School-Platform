<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Services\Reports\ReportCards;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PDF downloads of published results: the term report card, the final year card and the academic transcript.
 */
class ReportCardController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly ReportCards $cards) {}

    public function term(Request $request, string $year, string $term, string $student): Response
    {
        $this->listQuery($request);
        $pdf = $this->cards->card($this->identifier($year), $this->identifier($term), $this->identifier($student));

        return $this->download($pdf, $student, 'report-card-term');
    }

    public function final(Request $request, string $year, string $student): Response
    {
        $this->listQuery($request);
        $pdf = $this->cards->card($this->identifier($year), null, $this->identifier($student));

        return $this->download($pdf, $student, 'report-card-final');
    }

    public function transcript(Request $request, string $student): Response
    {
        $this->listQuery($request);
        $id = $this->identifier($student);
        abort_unless(DB::table('public.students')->where('id', $id)->exists(), 404);

        return $this->download($this->cards->transcript($id), $student, 'transcript');
    }

    private function download(?string $pdf, string $student, string $prefix): Response
    {
        abort_if($pdf === null, 404);
        $number = (string) DB::table('public.students')->where('id', $this->identifier($student))->value('student_number');
        $name = $prefix.'-'.(Str::slug($number) ?: $student).'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
