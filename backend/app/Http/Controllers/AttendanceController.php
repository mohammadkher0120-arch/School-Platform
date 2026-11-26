<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Http\Requests\Attendance\CorrectAttendanceRequest;
use App\Http\Requests\Attendance\RecordAttendanceRequest;
use App\Http\Requests\Attendance\StoreSessionRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Http\Resources\CorrectionResource;
use App\Http\Resources\GroupSessionResource;
use App\Http\Resources\RosterResource;
use App\Models\AttendanceRecord;
use App\Models\Group;
use App\Models\GroupSession;
use App\Services\Access\AccessScope;
use App\Services\Attendance\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AccessScope $scope,
    ) {}

    public function sessions(Request $request, Group $group): JsonResponse
    {
        $studentId = $this->scope->restrictedStudentId($request->user(), $group);

        return $this->respondCollection($this->attendance->sessions($group, $studentId), GroupSessionResource::class);
    }

    public function storeSession(StoreSessionRequest $request, Group $group): JsonResponse
    {
        return $this->respond(new GroupSessionResource($this->attendance->createSession($group, $request->user(), $request->validated())), 201);
    }

    /** The session with its roster: every student and their record. A student sees only their own line. */
    public function show(Request $request, GroupSession $session): JsonResponse
    {
        return $this->showSession($request, $session, 200);
    }

    public function record(RecordAttendanceRequest $request, GroupSession $session): JsonResponse
    {
        $this->attendance->record($session, $request->validated('records'));

        return $this->showSession($request, $session, 200);
    }

    public function correct(CorrectAttendanceRequest $request, AttendanceRecord $record): JsonResponse
    {
        $corrected = $this->attendance->correct($record, $request->user(), AttendanceStatus::from($request->validated('status')), $request->validated('reason'));

        return $this->respond(new AttendanceRecordResource($corrected));
    }

    public function corrections(AttendanceRecord $record): JsonResponse
    {
        return $this->respondCollection($this->attendance->corrections($record), CorrectionResource::class);
    }

    private function showSession(Request $request, GroupSession $session, int $status): JsonResponse
    {
        $studentId = $this->scope->restrictedStudentId($request->user(), $session->group);

        return $this->respond([
            'session' => (new GroupSessionResource($session))->resolve($request),
            'roster' => RosterResource::present($this->attendance->roster($session, $studentId), 'record', AttendanceRecordResource::class, $request),
        ], $status);
    }
}
