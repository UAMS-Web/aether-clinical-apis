<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http;

use Closure;
use Statamic\Facades\URL;

/**
 * The root URL Statamic builds the current request's absolute links on, for the cache key.
 *
 * Under a site whose URL is relative, Statamic prepends the request's own
 * root, Host header included, so data cached for one host holds that host's
 * links. Keying the cache on this root keeps each host's links apart: a
 * request reads only data built for the host it named. The host application
 * decides which hosts reach here at all.
 *
 * The root is read on each call, never kept, so a long-lived instance follows
 * each request.
 */
final readonly class EndpointCacheRoot
{
    /**
     * Read the root from Statamic, or from a resolver given in its place.
     *
     * @param  ?Closure(): string  $resolve  A resolver in place of Statamic's, for code run with no application.
     */
    public function __construct(private ?Closure $resolve = null) {}

    /**
     * The current request's root URL.
     *
     * @return string The root, such as `https://uamshealth.com`.
     */
    public function current(): string
    {
        return $this->resolve instanceof Closure ? ($this->resolve)() : URL::makeAbsolute('/');
    }
}
