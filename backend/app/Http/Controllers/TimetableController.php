<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Timetable\TimetableService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TimetableController extends Controller
{
    public function __construct(private readonly TimetableService $timetable) {}

    /** Seven days from `from` (default: the institute's today). */
    public function week(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['from' => 'date']);

        return $this->respond($this->timetable->week($request->user(), $filters['from']));
    }
}
