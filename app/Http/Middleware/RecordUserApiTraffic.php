<?php

namespace App\Http\Middleware;

use App\Modules\Monitoring\Services\UserApiLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordUserApiTraffic
{
    public function __construct(
        private readonly UserApiLogService $userApiLogService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $started = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $durationMs = (int) max(0, round((microtime(true) - $started) * 1000));
        $this->userApiLogService->record($request, $response, $durationMs);

        return $response;
    }
}
