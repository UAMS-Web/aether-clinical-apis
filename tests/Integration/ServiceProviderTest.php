<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntryScheduleReached;
use Statamic\Facades\Addon;
use UAMSWeb\Aether\ClinicalApis\Listeners\ClearWatchingEndpointCaches;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-clinical-apis');
});

it('registers its service provider in the host', function (): void {
    // Expect the application to hold a registered instance of the provider
    expect(app()->getProvider(ServiceProvider::class))->toBeInstanceOf(ServiceProvider::class);
});

it('merges its config defaults under the clinical_apis key', function (): void {
    // Expect the URL prefix, the request limit and the cache time the ticket names, and no store of the endpoints' own
    expect(config('clinical_apis'))->toBe([
        'route_prefix' => 'api',
        'rate_limit_per_minute' => 60,
        'cache_ttl' => 300,
        'cache_store' => null,
    ]);
});

it('merges the config from the file it publishes', function (): void {
    // Expect the merged values to be the package file's own
    expect(config('clinical_apis'))->toBe(require ServiceProvider::CONFIG_FILE);
});

it('merges the Find a Doc defaults under the find_a_doc_api key, as `uams-web/aether-clinical` named them', function (): void {
    // Expect the keys and defaults that add-on ships, from this add-on's own file
    expect(config('find_a_doc_api'))->toBe([
        'version' => 'v1',
        'index_cache_ttl' => 300,
        'rate_limit_per_minute' => 60,
    ])
        ->and(require ServiceProvider::FIND_A_DOC_CONFIG_FILE)->toBe(require dirname(__DIR__, 2).'/vendor/uams-web/aether-clinical/config/find_a_doc_api.php');
});

it('reads the Find a Doc cache time and rate limit from the same environment variables', function (): void {
    // Set both variables, read the file, and clear them again
    $_SERVER['FIND_A_DOC_API_INDEX_CACHE_TTL'] = '45';
    $_SERVER['FIND_A_DOC_API_RATE_LIMIT'] = '9';

    try {
        $config = require ServiceProvider::FIND_A_DOC_CONFIG_FILE;
    } finally {
        unset($_SERVER['FIND_A_DOC_API_INDEX_CACHE_TTL'], $_SERVER['FIND_A_DOC_API_RATE_LIMIT']);
    }

    expect($config)->toBe(['version' => 'v1', 'index_cache_ttl' => 45, 'rate_limit_per_minute' => 9]);
});

it("listens for the entry events that clear a watching endpoint's cache", function (string $event): void {
    expect(Event::getRawListeners()[$event] ?? [])->toContain(ClearWatchingEndpointCaches::class);
})->with([EntrySaved::class, EntryDeleted::class, EntryScheduleReached::class]);

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-clinical-apis-config');

    // Expect the package config to publish to the app's config/clinical_apis.php
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/clinical_apis.php')])
        ->and(array_values($paths))->toBe([config_path('clinical_apis.php')]);
});
