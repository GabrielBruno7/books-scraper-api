<?php

namespace App\Http\Controllers;

use App\Health\HealthCheck;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __invoke(HealthCheck $healthCheck): JsonResponse
    {
        $report = $healthCheck->report();

        return response()->json($report->toArray(), $report->httpStatus());
    }
}
