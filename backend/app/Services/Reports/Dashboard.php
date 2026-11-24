<?php

namespace App\Services\Reports;

use App\Http\Controllers\InvoiceController;
use App\Models\Guardian;
use App\Models\User;
use App\Services\Announcements\AnnouncementAudience;
use App\Services\AttendanceSummary;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The operational summary of the school for one user. A section appears only when the user holds the permission
 * that opens the underlying records, so the dashboard never shows a figure the user could not read elsewhere.
 * Every user gets the "me" section: their own unread notifications and announcements.
 */
class Dashboard
{
    public function __construct(private readonly AttendanceSummary $summary, private readonly AnnouncementAudience $audience) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $year = DB::table('public.academic_years')->where('is_current', true)->first(['id', 'name']);
        $sections = ['me' => $this->me($user)];

        $people = [];
        if ($user->hasPermission('academic.students.view')) {
            $people['students_active'] = DB::table('public.students')->where('status', 'active')->whereNull('deleted_at')->count();
        }
        if ($user->hasPermission('academic.teachers.view')) {
            $people['teachers_active'] = DB::table('public.teachers')->where('is_active', true)->whereNull('deleted_at')->count();
        }
        if ($user->hasPermission('academic.staff.view')) {
            $people['staff_active'] = DB::table('public.staff_members')->where('is_active', true)->count();
        }
        if ($people !== []) {
            $sections['people'] = $people;
        }

        if ($year !== null && $user->hasPermission('academic.enrollments.view')) {
            $sections['enrollment'] = [
                'active_enrollments' => DB::table('public.student_enrollments')->where('academic_year_id', $year->id)->where('status', 'active')->count(),
                'active_sections' => DB::table('public.class_sections')->where('academic_year_id', $year->id)->where('is_active', true)->count(),
            ];
        }

        if ($user->hasPermission('academic.daily_attendance.view') || $user->hasPermission('academic.attendance.view')) {
            $sections['attendance'] = $this->attendanceToday();
        }

        if ($year !== null && $user->hasPermission('academic.results.view')) {
            $sections['results'] = $this->results((int) $year->id);
        }

        if ($user->hasPermission('finance.accounts.view')) {
            $sections['finance'] = $this->finance($year === null ? null : (int) $year->id);
        }

        return ['generated_at' => now()->toIso8601String(), 'academic_year' => $year === null ? null : ['id' => (string) $year->id, 'name' => $year->name], 'sections' => $sections];
    }

    /**
     * @return array<string, int>
     */
    private function me(User $user): array
    {
        $guardians = DB::table('public.guardians')->where('user_id', $user->id)->select('id');
        $notifications = DB::table('public.notifications')->whereNull('read_at')->where(fn (Builder $query) => $query
            ->where(fn (Builder $own) => $own->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id))
            ->orWhere(fn (Builder $linked) => $linked->where('notifiable_type', (new Guardian)->getMorphClass())->whereIn('notifiable_id', $guardians)));
        $announcements = $this->audience->reaching(DB::table('public.announcements as announcement'), $user->id)->whereNotExists(fn (Builder $read) => $read
            ->from('public.announcement_reads as seen')->selectRaw('1')->whereColumn('seen.announcement_id', 'announcement.id')->where('seen.user_id', $user->id));

        return ['unread_notifications' => $notifications->count(), 'unread_announcements' => $announcements->count()];
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceToday(): array
    {
        $today = now()->toDateString();
        $totals = $this->summary->aggregate($this->summary->rows('daily', $today, $today), '1', 'one')->first();
        $counts = $this->summary->counts($totals ?? (object) ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'total' => 0]);

        return ['date' => $today, 'source' => 'daily'] + $counts;
    }

    /**
     * @return array<string, int>
     */
    private function results(int $yearId): array
    {
        $published = fn (string $kind) => DB::table('public.result_publications')->where('academic_year_id', $yearId)->where('status', 'published')->where('kind', $kind);

        return [
            'active_sections' => DB::table('public.class_sections')->where('academic_year_id', $yearId)->where('is_active', true)->count(),
            'sections_with_term_results' => $published('term')->distinct()->count('class_section_id'),
            'sections_with_final_results' => $published('final')->distinct()->count('class_section_id'),
            'term_publications' => $published('term')->count(),
            'final_publications' => $published('final')->count(),
        ];
    }

    /**
     * Money of the current year's issued invoices, and what is overdue or held as credit overall. Amounts are strings.
     *
     * @return array<string, string|null>
     */
    private function finance(?int $yearId): array
    {
        $paid = InvoiceController::NET_PAID;
        $invoices = DB::table('public.invoices as invoice')->where('invoice.status', 'issued');
        $year = $yearId === null ? ['total' => 0, 'paid' => 0] : (array) (clone $invoices)->where('invoice.academic_year_id', $yearId)
            ->selectRaw("coalesce(sum(invoice.total), 0) as total, coalesce(sum({$paid}), 0) as paid")->first();
        $overdue = (clone $invoices)->where('invoice.due_date', '<', now()->toDateString())->selectRaw("coalesce(sum(invoice.total - {$paid}), 0) as due")->value('due');
        $credit = BigDecimal::of(DB::table('public.payments')->sum('amount') ?: 0)
            ->minus(DB::table('public.payment_allocations')->sum('amount') ?: 0)
            ->minus(DB::table('public.refunds')->whereNull('invoice_id')->sum('amount') ?: 0);

        return [
            'currency_code' => DB::table('public.school_profile')->value('currency_code'),
            'invoiced' => (string) BigDecimal::of($year['total'])->toScale(2),
            'collected' => (string) BigDecimal::of($year['paid'])->toScale(2),
            'receivable' => (string) BigDecimal::of($year['total'])->minus($year['paid'])->toScale(2),
            'overdue' => (string) BigDecimal::of($overdue)->toScale(2),
            'unapplied_credit' => (string) $credit->toScale(2),
        ];
    }
}
