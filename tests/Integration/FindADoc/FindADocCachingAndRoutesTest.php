<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Config\Repository;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocEndpoints;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocProviderRepository;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderIndexEndpoint;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderPayloadTransformer;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderShowEndpoint;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderEndpoints;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheKey;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;

covers(
    ServiceProvider::class,
    FindADocEndpoints::class,
    FindADocProviderRepository::class,
    ProviderPayloadTransformer::class,
    ProviderIndexEndpoint::class,
    ProviderShowEndpoint::class,
    WordPressProviderEndpoints::class,
);

/**
 * The Find-a-Doc read API's caching, configuration and routes (UAMS-Web/uams-statamic-archive#1043): the versioned, read-only provider
 * endpoints the UAMS Health app consumes.
 *
 * The payload must stay byte-identical to the site's, so the response body is compared with a
 * golden fixture in `tests/Fixtures/FindADoc/`. The two load-bearing guarantees are that only
 * eligible, searchable providers are exposed and that the payload is an allow-list, so no
 * `people` private field leaks.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/FindADocCachingAndRoutesTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
});

afterEach(function (): void {
    fadApiTearDown();
});

it('caches the index for the configured time', function (): void {
    fadApiCast();
    $first = fadApiBody($this, '/api/v1/find-a-doc/providers');
    fadApiPerson('prov-kirk', 'james-kirk', 'James', 'Kirk');

    expect(fadApiBody($this, '/api/v1/find-a-doc/providers'))->toBe($first)
        ->and(Cache::has(fadApiIndexCacheKey()))->toBeTrue();

    Cache::flush();

    expect(fadApiBody($this, '/api/v1/find-a-doc/providers'))->not->toBe($first);
});

it('keeps the cached index for 300 seconds by default, and no longer', function (): void {
    fadApiCast();
    $start = Carbon::parse('2026-03-02 09:00:00');
    Carbon::setTestNow($start);

    $this->getJson('/api/v1/find-a-doc/providers')->assertOk();
    $kept = [];
    foreach ([299, 300] as $elapsed) {
        Carbon::setTestNow($start->copy()->addSeconds($elapsed));
        $kept[] = Cache::has(fadApiIndexCacheKey());
    }

    Carbon::setTestNow();

    expect($kept)->toBe([true, false]);
});

it('rebuilds the cached index when an entry of a watched collection is saved', function (string $collection): void {
    fadApiCast();
    $first = fadApiBody($this, '/api/v1/find-a-doc/providers');

    // A provider added quietly, with no event, stays out of the cached index
    fadApiPerson('prov-kirk', 'james-kirk', 'James', 'Kirk');
    $cached = fadApiBody($this, '/api/v1/find-a-doc/providers');

    // Then an entry of a watched collection is saved with its events, in a collection made for it when the cast has none
    if (CollectionFacade::findByHandle($collection) === null) {
        CollectionFacade::make($collection)->save();
    }

    $entry = Entry::whereCollection($collection)->first();
    if (! $entry instanceof EntryInstance) {
        $entry = new EntryInstance;
        $entry->collection($collection);
        $entry->locale('default');
        $entry->slug('watched-'.$collection);
        $entry->data(['title' => 'Watched']);
    }

    $entry->save();

    expect($cached)->toBe($first)
        ->and(fadApiBody($this, '/api/v1/find-a-doc/providers'))->not->toBe($first)->toContain('"id":"prov-kirk"');
})->with(FindADocEndpoints::WATCHES);

it('does not cache the show', function (): void {
    fadApiCast();

    $show = app(ClinicalApiRegistry::class)->find('find-a-doc.providers.show') ?? throw new RuntimeException('The show is not registered.');
    $first = fadApiBody($this, '/api/v1/find-a-doc/providers/prov-mccoy');

    // A change to the provider shows at once
    fadApiPerson('prov-mccoy', 'leonard-mccoy', 'Leonard', 'McCoy', ['pronouns' => 'they-them']);

    expect(Cache::has(EndpointCacheKey::for($show, ['provider' => 'prov-mccoy'], app(EndpointCacheGeneration::class)->current($show), 'http://localhost')))->toBeFalse()
        ->and(fadApiBody($this, '/api/v1/find-a-doc/providers/prov-mccoy'))->not->toBe($first)->toContain('"pronouns":"they-them"');
});

it('reads the version, cache time and rate limit from the configuration', function (array $configured, string $version, int $ttl, int $rateLimit): void {
    [$index, $show] = FindADocEndpoints::definitions(new Repository(['find_a_doc_api' => $configured]));

    expect([$index->version, $index->cacheTtl, $index->throttlePerMinute])->toBe([$version, $ttl, $rateLimit])
        ->and([$show->version, $show->cacheTtl, $show->throttlePerMinute])->toBe([$version, 0, $rateLimit])
        ->and([$index->uri(), $show->uri()])->toBe(["{$version}/find-a-doc/providers", "{$version}/find-a-doc/providers/{provider}"])
        ->and([$index->watches, $show->watches])->toBe([FindADocEndpoints::WATCHES, FindADocEndpoints::WATCHES])
        ->and([$index->watchesTaxonomies, $show->watchesTaxonomies])->toBe([FindADocEndpoints::WATCHES_TAXONOMIES, FindADocEndpoints::WATCHES_TAXONOMIES])
        ->and(FindADocEndpoints::WATCHES_TAXONOMIES)->toBe([
            'certifications', 'membership_organizations', 'portals', 'specialties', 'education_organizations',
            'credentials', 'residency_years',
        ])
        ->and(array_map(fn (EndpointDefinition $definition): array => $definition->watchesTaxonomies, WordPressProviderEndpoints::definitions(new Repository(['find_a_doc_api' => $configured]))))->toBe([FindADocEndpoints::WATCHES_TAXONOMIES, FindADocEndpoints::WATCHES_TAXONOMIES])
        ->and(FindADocEndpoints::WATCHES)->toBe([
            'people', 'clinical_locations', 'clinical_specializations', 'clinical_conditions', 'clinical_expertise',
            'clinical_services', 'patient_types', 'departments', 'service_lines',
        ])
        ->and(array_map(fn (EndpointDefinition $definition): ?int => $definition->throttlePerMinute, WordPressProviderEndpoints::definitions(new Repository(['find_a_doc_api' => $configured]))))->toBe([$rateLimit, $rateLimit]);
})->with([
    'the shipped defaults' => [require dirname(__DIR__, 3).'/config/find_a_doc_api.php', 'v1', 300, 60],
    'set values' => [['version' => 'v2', 'index_cache_ttl' => 60, 'rate_limit_per_minute' => 5], 'v2', 60, 5],
    'one second' => [['index_cache_ttl' => 1], 'v1', 1, 60],
    'a cache time of zero' => [['index_cache_ttl' => 0], 'v1', 0, 60],
    'a negative cache time' => [['index_cache_ttl' => -5], 'v1', 0, 60],
    'nothing configured' => [[], 'v1', 300, 60],
    'values of the wrong type' => [['version' => ['v9'], 'index_cache_ttl' => 'soon', 'rate_limit_per_minute' => '5'], 'v1', 300, 60],
    'a rate limit of zero, as an empty environment variable gives' => [['rate_limit_per_minute' => 0], 'v1', 300, 60],
    'a negative rate limit' => [['rate_limit_per_minute' => -3], 'v1', 300, 60],
    'a rate limit of one' => [['rate_limit_per_minute' => 1], 'v1', 300, 1],
    'an empty version' => [['version' => ''], 'v1', 300, 60],
    'a version that is not one URL segment' => [['version' => 'v 1/x'], 'v1', 300, 60],
]);

it('registers the two GET routes in the api group, throttled, ahead of the catch-all', function (): void {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_contains($route->uri(), 'find-a-doc'));

    expect($routes->map(fn (Route $route): string => $route->uri())->sort()->values()->all())
        ->toBe(['api/v1/find-a-doc/providers', 'api/v1/find-a-doc/providers/{provider}']);

    $routes->each(function (Route $route): void {
        expect($route->methods())->toBe(['GET', 'HEAD'])
            ->and($route->gatherMiddleware())->toContain('api')->toContain('throttle:60,1');
    });

    // The request reaches the controller: JSON from the API, not a page from the catch-all
    $response = $this->getJson('/api/v1/find-a-doc/providers')->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/json')
        ->and($this->getJson('/api/v1/find-a-doc/providers/nope')->assertNotFound()->json('message'))->toBe('Provider not found or not available.');
});

it('serves no write verb on the provider endpoints', function (): void {
    // The routes are GET only, so a write finds no route and the front end answers 404
    foreach (['postJson', 'putJson', 'patchJson', 'deleteJson'] as $method) {
        $this->{$method}('/api/v1/find-a-doc/providers')->assertNotFound();
    }
});

it('throttles at the configured requests per minute and reports it in the headers', function (): void {
    $first = $this->getJson('/api/v1/find-a-doc/providers')->assertOk();

    expect($first->headers->get('X-RateLimit-Limit'))->toBe('60')
        ->and($first->headers->get('X-RateLimit-Remaining'))->toBe('59');

    for ($i = 0; $i < 59; $i++) {
        $this->getJson('/api/v1/find-a-doc/providers')->assertOk();
    }

    $this->getJson('/api/v1/find-a-doc/providers')->assertStatus(429);
});
