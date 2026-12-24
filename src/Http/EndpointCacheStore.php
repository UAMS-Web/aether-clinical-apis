<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http;

use Illuminate\Contracts\Config\Repository as Config;

/**
 * The cache store the endpoints' responses and cache generations are kept in.
 *
 * `clinical_apis.cache_store` names one of the application's stores; unset, it
 * is the application's default store. A store of the endpoints' own lets a host
 * prune or flush their responses without touching the rest of its cache.
 */
final class EndpointCacheStore
{
    /**
     * The start of every key the endpoints keep, after the store's own prefix.
     */
    public const string KEY_PREFIX = 'clinical_apis:';

    /**
     * The name of the store the endpoints use.
     *
     * @param  Config  $config  The application's configuration.
     * @return string The configured store, or the application's default store.
     */
    public static function name(Config $config): string
    {
        $name = $config->get('clinical_apis.cache_store');

        return \is_string($name) && $name !== '' ? $name : $config->string('cache.default');
    }
}
