<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;

covers(EndpointCacheGeneration::class);

/**
 * Each endpoint's cache generation starts empty and changes every time it is cleared.
 *
 * @command vendor/bin/pest tests/Unit/EndpointCacheGenerationTest.php
 */

/**
 * A definition with the given key.
 */
function generationDefinition(string $key): EndpointDefinition
{
    return new EndpointDefinition(key: $key, version: 'v1', set: 'items', path: '{id}', action: EchoController::class);
}

it('makes and keeps a token the first time an endpoint is asked for', function (): void {
    $cache = new CacheRepository(new ArrayStore);
    $generation = new EndpointCacheGeneration($cache);
    $show = generationDefinition('items.show');

    $first = $generation->current($show);

    expect($first)->toMatch('/^[0-9a-f]{32}$/')
        ->and($generation->current($show))->toBe($first)
        ->and($cache->get('clinical_apis:generation:items.show'))->toBe($first);
});

it('gives the endpoint a new token each time it is cleared, and leaves the others alone', function (): void {
    $cache = new CacheRepository(new ArrayStore);
    $generation = new EndpointCacheGeneration($cache);
    $show = generationDefinition('items.show');
    $index = generationDefinition('items.index');
    $indexBefore = $generation->current($index);
    $before = $generation->current($show);

    $returned = $generation->clear($show);
    $after = $generation->current($show);

    expect($after)->toMatch('/^[0-9a-f]{32}$/')->not->toBe($before)->toBe($returned)
        ->and($cache->get('clinical_apis:generation:items.show'))->toBe($after)
        ->and($generation->current($index))->toBe($indexBefore);
});

it('keeps the token with no expiry', function (): void {
    $cache = new CacheRepository(new ArrayStore);
    $generation = new EndpointCacheGeneration($cache);
    $show = generationDefinition('items.show');

    Carbon::setTestNow('2026-12-24 09:00:00');
    $token = $generation->current($show);

    Carbon::setTestNow('2036-12-24 09:00:00');
    $later = $generation->current($show);
    Carbon::setTestNow();

    expect($later)->toBe($token);
});

it('replaces a lost token with a new one, never an earlier one', function (): void {
    $cache = new CacheRepository(new ArrayStore);
    $generation = new EndpointCacheGeneration($cache);
    $show = generationDefinition('items.show');
    $before = $generation->current($show);

    $cache->forget('clinical_apis:generation:items.show');
    $after = $generation->current($show);

    expect($after)->toMatch('/^[0-9a-f]{32}$/')->not->toBe($before)->not->toBe('');
});

it('replaces a stored value that is not a token', function (mixed $stored): void {
    $cache = new CacheRepository(new ArrayStore);
    $cache->forever('clinical_apis:generation:items.show', $stored);

    expect(new EndpointCacheGeneration($cache)->current(generationDefinition('items.show')))->toMatch('/^[0-9a-f]{32}$/');
})->with(['a number' => [5], 'an empty string' => ['']]);

it('names the key each generation is kept under', function (): void {
    expect(EndpointCacheGeneration::keyFor(generationDefinition('find-a-doc.providers.index')))
        ->toBe('clinical_apis:generation:find-a-doc.providers.index');
});
