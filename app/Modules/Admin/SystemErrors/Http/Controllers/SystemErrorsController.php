<?php

namespace App\Modules\Admin\SystemErrors\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\SystemErrors\Services\SystemErrorsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SystemErrorsController extends Controller
{
    public function __construct(
        private readonly SystemErrorsService $systemErrorsService,
    ) {
    }

    public function index(Request $request): Response
    {
        $payload = $this->systemErrorsService->dashboard(
            logLimit: (int) $request->integer('limit', 80),
        );

        return Inertia::render('admin/system-errors/pages/Index', [
            'log_entries' => $payload['log_entries'],
            'fill_errors' => $payload['fill_errors'],
            'fill_progress' => $payload['fill_progress'],
            'failed_jobs' => $payload['failed_jobs'],
            'meta' => $payload['meta'],
            'provider_logs_url' => route('admin.provider-api-logs.index'),
            'api_traffic_url' => route('admin.api-traffic.index'),
            'flight_calendar_url' => route('admin.flight-calendar.index'),
        ]);
    }
}
