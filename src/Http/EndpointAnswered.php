<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Carries a response a handler returned in place of data out of the cache
 * callback, so the cache stores nothing for it.
 *
 * @internal Thrown and caught by `EndpointDispatcher` only.
 */
final class EndpointAnswered extends RuntimeException
{
    /**
     * Hold the handler's response.
     *
     * @param  Response  $response  The response the handler returned.
     */
    public function __construct(public readonly Response $response)
    {
        parent::__construct('The endpoint handler answered with a response.');
    }
}
