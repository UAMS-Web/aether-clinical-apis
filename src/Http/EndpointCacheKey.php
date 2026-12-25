<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http;

use Statamic\Facades\URL;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * Builds the cache key an endpoint's data is stored under.
 */
final class EndpointCacheKey
{
    /**
     * The key for an endpoint, its cache generation, the root URL and the route parameters of one request.
     *
     * The set and version hold no colon, and the generation, the root URL and
     * the parameters end the key as fixed-length hashes, so no two endpoints,
     * generations, roots or parameter sets share a key. The parameters are
     * sorted by name first, so their order does not matter.
     *
     * @param  EndpointDefinition  $definition  The endpoint.
     * @param  array<array-key, mixed>  $parameters  The request's route parameters, as given in the URL.
     * @param  string  $generation  The endpoint's cache generation, from `EndpointCacheGeneration`.
     * @param  string  $root  The root URL the cached data's links are built on, from `requestRoot()`.
     * @return string The key, such as `clinical_apis:find-a-doc:v1:find-a-doc.providers.show:<hash>:<hash>:<hash>`.
     */
    public static function for(EndpointDefinition $definition, array $parameters, string $generation, string $root): string
    {
        ksort($parameters);

        return \sprintf(
            '%s%s:%s:%s:%s:%s:%s',
            EndpointCacheStore::KEY_PREFIX,
            $definition->set,
            $definition->version,
            $definition->key,
            hash('xxh128', $generation),
            hash('xxh128', $root),
            hash('xxh128', json_encode($parameters, JSON_THROW_ON_ERROR)),
        );
    }

    /**
     * The root URL Statamic builds the current request's absolute links on.
     *
     * Under a site whose URL is relative, Statamic prepends the request's own
     * root, Host header included, so data cached for one host holds that host's
     * links. Keying the cache on this root keeps each host's links apart: a
     * request reads only data built for the host it named. The host application
     * decides which hosts reach here at all.
     *
     * @return string The root, such as `https://uamshealth.com`.
     */
    public static function requestRoot(): string
    {
        return URL::makeAbsolute('/');
    }
}
