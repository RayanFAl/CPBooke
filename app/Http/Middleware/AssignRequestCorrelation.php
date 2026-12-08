<?php

namespace App\Http\Middleware;

use App\Support\Logging\RequestCorrelation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestCorrelation
{
    public function __construct(
        private readonly RequestCorrelation $correlation,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $id = $this->correlation->resolve($request);

        /** @var Response $response */
        $response = $next($request);

        if (! $response->headers->has(RequestCorrelation::RESPONSE_HEADER)) {
            $response->headers->set(RequestCorrelation::RESPONSE_HEADER, $id);
        }

        return $response;
    }
}
