<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress;

use Illuminate\Contracts\Config\Repository;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocEndpoints;

/**
 * The temporary WordPress-shaped provider endpoints: the same providers as the
 * Find a Doc set, at the WordPress REST paths and in WordPress's shape, so the
 * shipped app can read Statamic before it moves to v1.
 *
 * The set is retired when the app reads v1. Its responses carry no envelope,
 * and each handler answers its own response, so the dispatcher caches nothing;
 * the provider list is cached by `WordPressProviderPosts` under the index's key,
 * which the watched collections clear.
 */
final class WordPressProviderEndpoints
{
    /**
     * The set's name in the registry; its routes do not use it.
     */
    public const string SET = 'wordpress';

    /**
     * The index endpoint's key, under which the provider list is cached.
     */
    public const string INDEX = 'wordpress.providers.index';

    /**
     * The show endpoint's key.
     */
    public const string SHOW = 'wordpress.providers.show';

    /**
     * The index and show endpoints.
     *
     * @param  Repository  $config  The application's configuration.
     * @return list<EndpointDefinition> The definitions.
     */
    public static function definitions(Repository $config): array
    {
        $rateLimit = FindADocEndpoints::rateLimit($config);

        return [
            new EndpointDefinition(
                key: self::INDEX,
                version: 'wp-v2',
                set: self::SET,
                path: 'provider',
                action: WordPressProviderIndexEndpoint::class,
                description: 'Temporary: providers as WordPress post objects, for the app until it reads v1.',
                throttlePerMinute: $rateLimit,
                cacheTtl: 0,
                watches: FindADocEndpoints::WATCHES,
                envelope: false,
                route: WordPressProviderPost::ROUTE,
                watchesTaxonomies: FindADocEndpoints::WATCHES_TAXONOMIES,
            ),
            new EndpointDefinition(
                key: self::SHOW,
                version: 'wp-v2',
                set: self::SET,
                path: 'provider/{id}',
                action: WordPressProviderShowEndpoint::class,
                description: 'Temporary: one provider as a WordPress post object, for the app until it reads v1.',
                throttlePerMinute: $rateLimit,
                cacheTtl: 0,
                watches: FindADocEndpoints::WATCHES,
                envelope: false,
                route: WordPressProviderPost::ROUTE.'/{id}',
                watchesTaxonomies: FindADocEndpoints::WATCHES_TAXONOMIES,
            ),
        ];
    }
}
