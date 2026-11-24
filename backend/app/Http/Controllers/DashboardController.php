<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Services\Reports\Dashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use RespondsWithJson;

    public function __invoke(Request $request, Dashboard $dashboard): JsonResponse
    {
        $this->listQuery($request);

        return $this->respond($dashboard->for($request->user('web')));
    }
}
