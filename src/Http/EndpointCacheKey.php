<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http;

use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * Builds the cache key an endpoint's data is stored under.
 */
final class EndpointCacheKey
{
    /**
     * The key for an endpoint and the route parameters of one request.
     *
     * The set and version hold no colon, and the parameters end the key as a
     * fixed-length hash, so no two endpoints or parameter sets share a key. The
     * parameters are sorted by name first, so their order does not matter.
     *
     * @param  EndpointDefinition  $definition  The endpoint.
     * @param  array<array-key, mixed>  $parameters  The request's route parameters, as given in the URL.
     * @return string The key, such as `clinical_apis:find-a-doc:v1:find-a-doc.providers.show:<hash>`.
     */
    public static function for(EndpointDefinition $definition, array $parameters): string
    {
        ksort($parameters);

        return \sprintf(
            'clinical_apis:%s:%s:%s:%s',
            $definition->set,
            $definition->version,
            $definition->key,
            hash('xxh128', json_encode($parameters, JSON_THROW_ON_ERROR)),
        );
    }
}
