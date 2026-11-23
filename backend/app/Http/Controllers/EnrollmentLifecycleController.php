<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\EnrollmentNoteRequest;
use App\Http\Requests\WithdrawEnrollmentRequest;
use App\Services\EnrollmentLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EnrollmentLifecycleController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly EnrollmentLifecycle $lifecycle) {}

    public function withdraw(WithdrawEnrollmentRequest $request, string $year, string $enrollment): JsonResponse
    {
        $record = $this->lifecycle->withdraw(
            $this->identifier($year), $this->identifier($enrollment), $request->validated('end_date'), $request->notes(),
        );

        return $this->respond($record->toApi(withNotes: true));
    }

    public function suspend(EnrollmentNoteRequest $request, string $year, string $enrollment): JsonResponse
    {
        $record = $this->lifecycle->suspend($this->identifier($year), $this->identifier($enrollment), $request->notes());

        return $this->respond($record->toApi(withNotes: true));
    }

    public function reinstate(EnrollmentNoteRequest $request, string $year, string $enrollment): JsonResponse
    {
        $record = $this->lifecycle->reinstate($this->identifier($year), $this->identifier($enrollment), $request->notes());

        return $this->respond($record->toApi(withNotes: true));
    }

    /**
     * The students of one section in one academic year, with their enrollment status.
     */
    public function roster(Request $request, string $year, string $section): JsonResponse
    {
        $filters = $this->listQuery($request, ['status' => ['active', 'suspended', 'withdrawn', 'transferred', 'promoted', 'retained', 'graduated']]);
        $year = $this->identifier($year);
        $section = $this->identifier($section);
        abort_unless(DB::table('public.class_sections')->where('id', $section)->where('academic_year_id', $year)->exists(), 404);

        $query = DB::table('public.student_enrollments as enrollment')->join('public.students as student', 'student.id', '=', 'enrollment.student_id')
            ->where('enrollment.class_section_id', $section)->where('enrollment.status', $filters['status'] ?? 'active')
            ->orderBy('enrollment.id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('enrollment.id', '>', $filters['after_id']);
        }

        return $this->page($query->get([
            'enrollment.id', 'enrollment.student_id', 'enrollment.status', 'enrollment.enrollment_date', 'enrollment.end_date',
            'student.student_number', 'student.name_ar', 'student.name_en', 'student.gender',
        ]), fn (object $row): array => [
            'enrollment_id' => (string) $row->id,
            'student_id' => (string) $row->student_id,
            'student_number' => $row->student_number,
            'name_ar' => $row->name_ar,
            'name_en' => $row->name_en,
            'gender' => $row->gender,
            'status' => $row->status,
            'enrollment_date' => $row->enrollment_date,
            'end_date' => $row->end_date,
        ]);
    }
}
