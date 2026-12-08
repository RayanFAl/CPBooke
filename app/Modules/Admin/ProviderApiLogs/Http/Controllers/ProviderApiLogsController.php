<?php

namespace App\Modules\Admin\ProviderApiLogs\Http\Controllers;

use App\Models\ProviderApiLog;
use App\Modules\Monitoring\Services\ProviderApiTrafficAdminService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProviderApiLogsController
{
    public function __construct(
        private readonly ProviderApiTrafficAdminService $providerApiTrafficAdminService,
    ) {
    }

    public function index(Request $request): Response
    {
        Gate::authorize('audit.view');

        $filters = $request->validate([
            'provider_id' => ['nullable', 'integer'],
            'status_code' => ['nullable', 'integer', 'min:100', 'max:599'],
            'success' => ['nullable', 'in:success,failed,1,0'],
            'service' => ['nullable', 'string', 'max:40'],
            'endpoint' => ['nullable', 'string', 'max:160'],
            'correlation_id' => ['nullable', 'string', 'max:80'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $payload = $this->providerApiTrafficAdminService->list($filters);

        return Inertia::render('admin/provider-api-logs/pages/Index', [
            'logs' => $payload['logs'],
            'filters' => $payload['filters'],
            'overview' => $payload['overview'],
            'providers' => $payload['providers'],
            'services' => $payload['services'],
            'retention_days' => (int) config('monitoring.retention.provider_api_logs_days', 30),
            'coverage_note' => 'Current writers: order sync; provider connection tests; flight search and roundtrip search (metadata only); flight results and roundtrip results (metadata only, success polls deduplicated per configured mode). Flight metadata operations never store request or response bodies. Not instrumented: hotel booking, wallet, autocomplete, airlines, insurance, or eSIM outbound agency calls.',
        ]);
    }

    public function show(ProviderApiLog $log): Response
    {
        Gate::authorize('audit.view');

        return Inertia::render('admin/provider-api-logs/pages/Show', [
            'log' => $this->providerApiTrafficAdminService->serializeDetail($log),
        ]);
    }
}
