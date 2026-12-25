<?php

declare(strict_types=1);

use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheKey;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;

/**
 * Each endpoint, cache generation and set of route parameters is cached under its own key.
 *
 * @command  vendor/bin/pest tests/Unit/EndpointCacheKeyTest.php
 */

/**
 * A definition for the cache key tests.
 *
 * @param  string  $key  The key.
 * @param  string  $version  The version.
 * @param  string  $set  The set.
 * @return EndpointDefinition The definition.
 */
function cacheKeyDefinition(string $key = 'items.show', string $version = 'v1', string $set = 'items'): EndpointDefinition
{
    return new EndpointDefinition(key: $key, version: $version, set: $set, path: '{id}', action: EchoController::class);
}

it('names the set, version and key, then a hash of the generation, one of the root URL and one of the parameters', function (): void {
    expect(EndpointCacheKey::for(cacheKeyDefinition(), ['id' => '1'], 'g1', 'https://a.test'))
        ->toBe('clinical_apis:items:v1:items.show:'.hash('xxh128', 'g1').':'.hash('xxh128', 'https://a.test').':'.hash('xxh128', '{"id":"1"}'));
});

it('gives the same key for the same endpoint and parameters in any order', function (): void {
    expect(EndpointCacheKey::for(cacheKeyDefinition(), ['b' => '2', 'a' => '1'], 'g1', 'https://a.test'))
        ->toBe(EndpointCacheKey::for(cacheKeyDefinition(), ['a' => '1', 'b' => '2'], 'g1', 'https://a.test'));
});

it('gives a different key when one part differs', function (EndpointDefinition $definition, array $parameters, string $generation = '', string $root = 'https://a.test'): void {
    expect(EndpointCacheKey::for($definition, $parameters, $generation, $root))
        ->not->toBe(EndpointCacheKey::for(cacheKeyDefinition(), ['id' => '1'], '', 'https://a.test'));
})->with([
    'version' => fn (): array => [cacheKeyDefinition(version: 'v2'), ['id' => '1']],
    'set' => fn (): array => [cacheKeyDefinition(set: 'other'), ['id' => '1']],
    'endpoint key' => fn (): array => [cacheKeyDefinition(key: 'items.view'), ['id' => '1']],
    'parameter value' => fn (): array => [cacheKeyDefinition(), ['id' => '2']],
    'parameter name' => fn (): array => [cacheKeyDefinition(), ['slug' => '1']],
    'no parameters' => fn (): array => [cacheKeyDefinition(), []],
    'generation' => fn (): array => [cacheKeyDefinition(), ['id' => '1'], 'g2'],
    'root URL' => fn (): array => [cacheKeyDefinition(), ['id' => '1'], '', 'https://b.test'],
]);
