<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Exceptions\EndpointRegistrationException;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;

/**
 * The registry accepts read-only endpoints once each, and resolves their defaults.
 *
 * @command  vendor/bin/pest tests/Unit/ClinicalApiRegistryTest.php
 */

/**
 * A registry over the given configuration.
 *
 * @param  array<string, mixed>  $config  The `clinical_apis` values.
 * @return ClinicalApiRegistry The registry.
 */
function clinicalApiRegistry(array $config = []): ClinicalApiRegistry
{
    return new ClinicalApiRegistry(new Repository(['clinical_apis' => [...['route_prefix' => 'api', 'rate_limit_per_minute' => 60, 'cache_ttl' => 300], ...$config]]));
}

/**
 * A GET definition at `v1/set/{path}`.
 *
 * @param  string  $key  The key.
 * @param  string  $path  The path below the set.
 * @param  string  $method  The HTTP method.
 * @return EndpointDefinition The definition.
 */
function registryDefinition(string $key, string $path, string $method = 'GET'): EndpointDefinition
{
    return new EndpointDefinition(key: $key, version: 'v1', set: 'set', path: $path, action: EchoController::class, method: $method);
}

it('keeps registered definitions in registration order', function (): void {
    // Register two definitions
    $registry = clinicalApiRegistry();
    $first = registryDefinition('b.first', 'b');
    $second = registryDefinition('a.second', 'a');
    $registry->register($first);
    $registry->register($second);

    // Expect both, first registered first
    expect($registry->all())->toBe([$first, $second]);
});

it('refuses a second definition with the same key, naming both', function (): void {
    // Register a definition, then another under its key
    $registry = clinicalApiRegistry();
    $registry->register(registryDefinition('set.items', 'items'));

    expect(fn () => $registry->register(registryDefinition('set.items', 'other')))
        ->toThrow(EndpointRegistrationException::class, 'The clinical API endpoint [set.items] GET v1/set/other reuses the key of [set.items] GET v1/set/items.');
});

it('refuses a second definition with the same method and path, naming both', function (): void {
    // Register a definition, then another at the same path with its parameter renamed
    $registry = clinicalApiRegistry();
    $registry->register(registryDefinition('set.show', 'items/{id}'));

    expect(fn () => $registry->register(registryDefinition('set.view', 'items/{item}')))
        ->toThrow(EndpointRegistrationException::class, 'The clinical API endpoint [set.view] GET v1/set/items/{item} has the same method and path as [set.show] GET v1/set/items/{id}.');
});

it('refuses a definition that is not GET, and keeps nothing from it', function (string $method): void {
    // Register a write endpoint
    $registry = clinicalApiRegistry();

    expect(fn () => $registry->register(registryDefinition('set.write', 'items', $method)))
        ->toThrow(EndpointRegistrationException::class, 'is not a GET endpoint')
        ->and($registry->all())->toBe([]);
})->with(['POST', 'put', 'DELETE', 'HEAD']);

it('refuses a definition once closed, naming it and register()', function (): void {
    // Close the registry, then register
    $registry = clinicalApiRegistry();
    $registry->close();

    expect(fn () => $registry->register(registryDefinition('set.late', 'late')))
        ->toThrow(EndpointRegistrationException::class, '[set.late] GET v1/set/late was registered after the endpoints were mounted')
        ->and($registry->all())->toBe([]);
});

it('accepts definitions before it is closed', function (): void {
    // Register, close, and read back
    $registry = clinicalApiRegistry();
    $registry->register(registryDefinition('set.items', 'items'));
    $registry->close();

    expect($registry->all())->toHaveCount(1);
});

it('gives a definition without its own throttle or cache time the configured defaults', function (): void {
    // Configure defaults other than the shipped ones
    $registry = clinicalApiRegistry(['rate_limit_per_minute' => 42, 'cache_ttl' => 17]);
    $definition = registryDefinition('set.items', 'items');

    expect($registry->throttleFor($definition))->toBe(42)
        ->and($registry->cacheTtlFor($definition))->toBe(17);
});

it("keeps a definition's own throttle and cache time, zero included", function (): void {
    // A definition that turns caching off and sets its own limit
    $registry = clinicalApiRegistry(['rate_limit_per_minute' => 42, 'cache_ttl' => 17]);
    $definition = new EndpointDefinition(key: 'k', version: 'v1', set: 'set', path: 'p', action: EchoController::class, throttlePerMinute: 5, cacheTtl: 0);

    expect($registry->throttleFor($definition))->toBe(5)
        ->and($registry->cacheTtlFor($definition))->toBe(0);
});

it('reads the route prefix without its slashes', function (): void {
    expect(clinicalApiRegistry(['route_prefix' => '/clinical/'])->prefix())->toBe('clinical');
});

it('finds a definition by its key, and nothing for an unknown key', function (): void {
    // Register one definition
    $registry = clinicalApiRegistry();
    $definition = registryDefinition('set.items', 'items');
    $registry->register($definition);

    expect($registry->find('set.items'))->toBe($definition)
        ->and($registry->find('set.other'))->toBeNull();
});

it('refuses, once configured, an endpoint whose own route is the path another is served at below the prefix', function (): void {
    $registry = clinicalApiRegistry(['route_prefix' => 'api']);
    $registry->register(new EndpointDefinition(key: 'a', version: 'v1', set: 'set', path: 'items/{id}', action: EchoController::class));
    $registry->register(new EndpointDefinition(key: 'b', version: 'v9', set: 'other', path: 'x', action: EchoController::class, route: 'api/v1/set/items/{item}'));

    expect(fn () => $registry->refuseDuplicateServedPaths())
        ->toThrow(EndpointRegistrationException::class, 'The clinical API endpoint [b] GET /api/v1/set/items/{item} has the same method and path as [a] GET v1/set/items/{id}.');
});

it('accepts endpoints served at different paths below the prefix, routed or not', function (): void {
    $registry = clinicalApiRegistry(['route_prefix' => 'api']);
    $registry->register(new EndpointDefinition(key: 'a', version: 'v1', set: 'set', path: 'items/{id}', action: EchoController::class));
    $registry->register(new EndpointDefinition(key: 'c', version: 'v9', set: 'other', path: 'x', action: EchoController::class, route: 'v1/set/items/{item}'));

    $registry->refuseDuplicateServedPaths();

    expect($registry->all())->toHaveCount(2);
});
