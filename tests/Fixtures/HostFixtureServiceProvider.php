<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Fixtures;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi;

/**
 * Stands for another package or the host in the Integration suite.
 *
 * It registers two endpoints from its own `register()`, as the registry asks,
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
        ));

        // An endpoint that inherits the configured defaults
        ClinicalApi::register(new EndpointDefinition(
            key: 'fixture.defaults',
            version: 'v1',
            set: 'fixture',
            path: 'defaults/{id}',
            action: EchoController::class,
        ));

        // A greedy front-end route, added before the add-on boots. It leaves `cp` alone,
        // so a Control Panel test in this suite still reaches Statamic, and `after`, so
        // the greedy route the test case adds after boot has a URL of its own.
        Route::get('{entry}/{section}', fn (): string => self::GREEDY_BEFORE)
            ->where(['entry' => '(?!(?:cp|after)(?:/|$))[^/]+', 'section' => '.*']);
    }
}
