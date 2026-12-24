<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes an endpoint request ask for JSON, whatever the client sent.
 *
 * Laravel renders an exception as JSON only for a request that asks for it, so
 * without this a client that sends no `Accept` header would get an HTML page
 * for a missing record or a throttled request.
 */
final class AcceptJson
{
    /**
     * Set the `Accept` header to JSON and pass the request on.
     *
     * @param  Request  $request  The request.
     * @param  Closure(Request): Response  $next  The rest of the stack.
     * @return Response The response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
