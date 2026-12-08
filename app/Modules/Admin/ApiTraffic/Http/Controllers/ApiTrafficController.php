<?php

namespace App\Modules\Admin\ApiTraffic\Http\Controllers;

use App\Models\UserApiLog;
use App\Modules\Monitoring\Services\UserApiTrafficAdminService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ApiTrafficController
{
    public function __construct(
        private readonly UserApiTrafficAdminService $userApiTrafficAdminService,
    ) {
    }

    public function index(Request $request): Response
    {
        Gate::authorize('audit.view');

        $filters = $request->validate([
            'user_id' => ['nullable', 'integer'],
            'method' => ['nullable', 'string', 'max:10'],
            'path' => ['nullable', 'string', 'max:255'],
            'status_code' => ['nullable', 'integer', 'min:100', 'max:599'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $payload = $this->userApiTrafficAdminService->list($filters);

        return Inertia::render('admin/api-traffic/pages/Index', [
            'logs' => $payload['logs'],
            'filters' => $payload['filters'],
            'logging_enabled' => (bool) config('user_api_logging.enabled', true),
            'retention_days' => (int) config('user_api_logging.retention_days', 30),
        ]);
    }

    public function show(UserApiLog $log): Response
    {
        Gate::authorize('audit.view');

        return Inertia::render('admin/api-traffic/pages/Show', [
            'log' => $this->userApiTrafficAdminService->serializeDetail($log),
        ]);
    }
}
