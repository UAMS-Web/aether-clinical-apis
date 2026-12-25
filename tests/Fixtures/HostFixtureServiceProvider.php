<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Fixtures;

use DateTimeImmutable;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi;

/**
 * Stands for another package or the host in the Integration suite.
 *
 * It registers the fixture endpoints from its own `register()`, as the registry asks,
 * and adds a greedy front-end route before the add-on boots, which the
 * endpoints must still come ahead of.
 */
final class HostFixtureServiceProvider extends ServiceProvider
{
    /**
     * The response body of the greedy route added before the add-on boots.
     */
    public const string GREEDY_BEFORE = 'greedy route registered before boot';

    /**
     * Register the fixture endpoints and the greedy route.
     */
    #[\Override]
    public function register(): void
    {
        // An endpoint with its own throttle and cache time
        ClinicalApi::register(new EndpointDefinition(
            key: 'fixture.echo',
            version: 'v1',
            set: 'fixture',
            path: 'echo/{id}',
            action: EchoController::class,
            description: 'Echoes its id.',
            throttlePerMinute: 7,
            cacheTtl: 30,
            allowedKeys: ['echo'],
        ));

        // An endpoint that inherits the configured defaults
        ClinicalApi::register(new EndpointDefinition(
            key: 'fixture.defaults',
            version: 'v1',
            set: 'fixture',
            path: 'defaults/{id}',
            action: EchoController::class,
        ));

        // A cached endpoint and an uncached one that count their handler's calls
        ClinicalApi::register(new EndpointDefinition(key: 'fixture.cached', version: 'v1', set: 'fixture', path: 'cached/{id}', action: CountingController::class, cacheTtl: 60, watches: ['fixture_watched'], watchesTaxonomies: ['fixture_terms']));
        ClinicalApi::register(new EndpointDefinition(key: 'fixture.uncached', version: 'v1', set: 'fixture', path: 'uncached/{id}', action: CountingController::class, cacheTtl: 0));

        // An endpoint answered without the envelope, at a route of its own
        ClinicalApi::register(new EndpointDefinition(key: 'fixture.bare', version: 'v1', set: 'fixture', path: 'bare/{id}', action: CountingController::class, cacheTtl: 60, envelope: false, route: 'fixture-bare/{id}'));

        // The same handler under another version, so the cache keys must differ by version
        ClinicalApi::register(new EndpointDefinition(key: 'fixture.cached.v2', version: 'v2', set: 'fixture', path: 'cached/{id}', action: CountingController::class, cacheTtl: 60));

        // An endpoint whose handler answers most records as missing
        ClinicalApi::register(new EndpointDefinition(key: 'fixture.missing', version: 'v1', set: 'fixture', path: 'missing/{id}', action: MissingController::class, cacheTtl: 60));

        // Deprecated endpoints: with a moment and a sunset, and with neither (whose handler can also answer missing)
        ClinicalApi::register(new EndpointDefinition(
            key: 'fixture.retiring',
            version: 'v1',
            set: 'fixture',
            path: 'retiring/{id}',
            action: EchoController::class,
            deprecated: new DateTimeImmutable('2026-12-01T00:00:00Z'),
            sunset: new DateTimeImmutable('2027-06-30T18:00:00-05:00'),
        ));
        ClinicalApi::register(new EndpointDefinition(key: 'fixture.deprecated', version: 'v1', set: 'fixture', path: 'deprecated/{id}', action: MissingController::class, cacheTtl: 0, deprecated: true));

        // A greedy front-end route, added before the add-on boots. It leaves `cp` alone,
        // so a Control Panel test in this suite still reaches Statamic, and `after`, so
        // the greedy route the test case adds after boot has a URL of its own.
        Route::get('{entry}/{section}', fn (): string => self::GREEDY_BEFORE)
            ->where(['entry' => '(?!(?:cp|after)(?:/|$))[^/]+', 'section' => '.*']);
    }
}
