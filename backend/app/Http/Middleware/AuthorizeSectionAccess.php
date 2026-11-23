<?php

namespace App\Http\Middleware;

use App\Models\ClassSection;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authorizes a section-scoped teaching route through ClassSectionPolicy.
 *
 * Usage: section.access:{domain},{action}, for example section.access:marks,manage.
 * Holders of the school-wide permission pass straight through, so unknown IDs still reach the
 * controller and return 404. Everyone else is denied unless the scoped "_own" permission
 * matches an existing section the user teaches.
 */
class AuthorizeSectionAccess
{
    public function handle(Request $request, Closure $next, string $domain, string $action): Response
    {
        $user = $request->user('web');
        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        $permission = "academic.{$domain}.{$action}";
        if ($user->hasPermission($permission)) {
            return $next($request);
        }
        if (! $user->hasPermission($permission.'_own')) {
            throw new AuthorizationException;
        }

        $section = $this->section($request);
        if ($section === null) {
            // The term's period list has no section, so the scoped permission alone is enough there.
            if ($request->route('section') === null && $domain === 'timetables' && $action === 'view') {
                return $next($request);
            }

            throw new AuthorizationException;
        }

        $ability = $action.Str::studly($domain);
        $arguments = match ($ability) {
            'manageAttendance' => [$section, $this->lessonId($request, $section)],
            'manageAssessments' => [$section, $this->assessmentSubject($request, $section)],
            'viewMarks', 'manageMarks' => [$section, $this->subjectOfAssessment($request, $section)],
            default => [$section],
        };

        if (! Gate::forUser($user)->allows($ability, $arguments)) {
            throw new AuthorizationException;
        }

        return $next($request);
    }

    private function section(Request $request): ?ClassSection
    {
        $year = $this->identifier($request->route('year'));
        $section = $this->identifier($request->route('section'));

        return $year === null || $section === null
            ? null
            : ClassSection::query()->where('academic_year_id', $year)->find($section);
    }

    private function lessonId(Request $request, ClassSection $section): ?int
    {
        if ($request->route('lesson') !== null) {
            return $this->identifier($request->route('lesson'));
        }

        // Corrections identify the record. The lesson comes from the session that recorded it.
        $record = $this->identifier($request->route('record'));
        if ($record === null) {
            return null;
        }
        $lesson = DB::table('public.student_attendance_records as record')
            ->join('public.attendance_sessions as session', 'session.id', '=', 'record.attendance_session_id')
            ->where('record.id', $record)->where('session.class_section_id', $section->getKey())
            ->value('session.weekly_timetable_entry_id');

        return $lesson === null ? null : (int) $lesson;
    }

    private function assessmentSubject(Request $request, ClassSection $section): ?int
    {
        // Creation names the subject in the body. Updates act on an existing assessment.
        if ($request->route('assessment') !== null) {
            return $this->subjectOfAssessment($request, $section);
        }
        $subject = $request->json()->get('subject_id');

        return is_int($subject) && $subject > 0 ? $subject : null;
    }

    private function subjectOfAssessment(Request $request, ClassSection $section): ?int
    {
        $assessment = $this->identifier($request->route('assessment'));
        if ($assessment === null) {
            return null;
        }
        $subject = DB::table('public.assessments')->where('id', $assessment)
            ->where('class_section_id', $section->getKey())->value('subject_id');

        return $subject === null ? null : (int) $subject;
    }

    private function identifier(mixed $value): ?int
    {
        if (! is_string($value) || preg_match('/\A[1-9][0-9]{0,17}\z/', $value) !== 1) {
            return null;
        }

        return (int) $value;
    }
}
