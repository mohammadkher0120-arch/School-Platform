<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Student;
use App\Services\Access\AccessScope;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly AccessScope $scope,
    ) {}

    /** A teacher sees the groups they teach; the administrator and the student themselves see every group. */
    public function transcript(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        $onlyTeacher = $this->scope->managesAllGroups($user) || $this->scope->studentId($user) === $student->id ? null : $this->scope->teacherId($user);

        return $this->respond($this->reports->transcript($student, $onlyTeacher));
    }

    public function attendance(Group $group): StreamedResponse
    {
        return $this->reports->attendanceSheet($group);
    }

    public function grades(Group $group): StreamedResponse
    {
        return $this->reports->gradesSheet($group);
    }

    public function certificate(Enrollment $enrollment): JsonResponse
    {
        return $this->respond($this->reports->certificate($enrollment));
    }
}
