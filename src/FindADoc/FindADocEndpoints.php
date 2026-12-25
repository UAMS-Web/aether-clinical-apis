<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc;

use Illuminate\Contracts\Config\Repository;
use UAMSWeb\Aether\Clinical\Http\Controllers\Api\V1\FindADoc\ProviderIndexController;
use UAMSWeb\Aether\Clinical\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * The Find a Doc provider endpoint set, which the UAMS Health app reads.
 *
 * The set is read from the `find_a_doc_api` configuration, whose keys and
 * environment variables are those `uams-web/aether-clinical` defined: `version`
 * is the version segment and the envelope's version, `index_cache_ttl` the
 * index's cache time (the provider show is not cached, as before), and
 * `rate_limit_per_minute` the throttle of both. A value of the wrong type falls
 * back to the default the old controllers used, and so does a version that is
 * not one URL segment and a rate limit below one, which an endpoint definition
 * refuses.
 *
 * While `uams-web/aether-clinical` still serves the same routes, the add-on
 * registers nothing for this set; see `servedByAetherClinical()`.
 */
final class FindADocEndpoints
{
    /**
     * The endpoint set's URL segment.
     */
    public const string SET = 'find-a-doc';

    /**
     * The collections a provider's payload and eligibility read: the person, the
     * locations that make them eligible, the specializations named in it, and
     * the entries whose titles the profile fields name (#52).
     *
     * @var list<string>
     */
    public const array WATCHES = [
        'people',
        'clinical_locations',
        'clinical_specializations',
        'clinical_conditions',
        'clinical_expertise',
        'clinical_services',
        'patient_types',
        'departments',
        'service_lines',
    ];

    /**
     * The taxonomies whose term titles a provider's payload names, in either
     * set: boards, associations, the portal, education and training rows,
     * credentials and a resident's year (#57).
     *
     * @var list<string>
     */
    public const array WATCHES_TAXONOMIES = [
        'certifications',
        'membership_organizations',
        'portals',
        'specialties',
        'education_organizations',
        'credentials',
        'residency_years',
    ];

    /**
     * The provider of `uams-web/aether-clinical`, which served these routes itself.
     */
    public const string AETHER_CLINICAL_PROVIDER = ServiceProvider::class;

    /**
     * A controller `uams-web/aether-clinical` ships only while it serves these routes itself.
     */
    public const string AETHER_CLINICAL_CONTROLLER = ProviderIndexController::class;

    /**
     * The two provider endpoints, read from the `find_a_doc_api` configuration.
     *
     * @param  Repository  $config  The application's configuration.
     * @return list<EndpointDefinition> The index and show definitions.
     */
    public static function definitions(Repository $config): array
    {
        // Fall back to the old controllers' defaults for a value of the wrong type, and to the
        // same default for one a definition refuses, which would otherwise stop the host booting
        $version = $config->get('find_a_doc_api.version');
        $version = \is_string($version) && preg_match('/^[A-Za-z0-9._-]+$/', $version) === 1 ? $version : 'v1';

        $ttl = self::indexCacheTtl($config);
        $rateLimit = self::rateLimit($config);

        return [
            new EndpointDefinition(
                key: 'find-a-doc.providers.index',
                version: $version,
                set: self::SET,
                path: 'providers',
                action: ProviderIndexEndpoint::class,
                description: 'Every provider eligible for a clinical profile and searchable.',
                throttlePerMinute: $rateLimit,
                cacheTtl: $ttl,
                watches: self::WATCHES,
                watchesTaxonomies: self::WATCHES_TAXONOMIES,
            ),
            new EndpointDefinition(
                key: 'find-a-doc.providers.show',
                version: $version,
                set: self::SET,
                path: 'providers/{provider}',
                action: ProviderShowEndpoint::class,
                description: 'One eligible, searchable provider by entry id.',
                throttlePerMinute: $rateLimit,
                cacheTtl: 0,
                watches: self::WATCHES,
                watchesTaxonomies: self::WATCHES_TAXONOMIES,
            ),
        ];
    }

    /**
     * Whether `uams-web/aether-clinical` serves these routes itself.
     *
     * It does when its provider is loaded and still ships the Find a Doc
     * controllers. Registering the set as well would add a second route for the
     * same method and path, and Laravel keeps only the later one.
     *
     * @param  array<string, bool>  $loadedProviders  The application's loaded providers, by class name.
     * @param  bool  $controllerShipped  Whether `AETHER_CLINICAL_CONTROLLER` exists.
     * @return bool Whether to leave the set to `uams-web/aether-clinical`.
     */
    public static function servedByAetherClinical(array $loadedProviders, bool $controllerShipped): bool
    {
        return ($loadedProviders[self::AETHER_CLINICAL_PROVIDER] ?? false) && $controllerShipped;
    }

    /**
     * The seconds the provider index is kept: `find_a_doc_api.index_cache_ttl`, 0 for a negative one, 300 for one of the wrong type.
     *
     * @param  Repository  $config  The application's configuration.
     * @return int The seconds; 0 keeps nothing.
     */
    public static function indexCacheTtl(Repository $config): int
    {
        $ttl = $config->get('find_a_doc_api.index_cache_ttl');

        return \is_int($ttl) ? max(0, $ttl) : 300;
    }

    /**
     * The requests a minute the provider endpoints allow: `find_a_doc_api.rate_limit_per_minute`, or 60 for one below 1 or of the wrong type.
     *
     * @param  Repository  $config  The application's configuration.
     * @return int The requests a minute.
     */
    public static function rateLimit(Repository $config): int
    {
        $rateLimit = $config->get('find_a_doc_api.rate_limit_per_minute');

        return \is_int($rateLimit) && $rateLimit >= 1 ? $rateLimit : 60;
    }
}
