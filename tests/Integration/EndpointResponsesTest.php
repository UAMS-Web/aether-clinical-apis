<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheKey;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\HandlerCalls;

/**
 * A registered endpoint answers in the shared envelope, caches its data for its
 * cache time, answers errors as JSON, and marks a deprecated endpoint.
 *
 * The endpoints are registered by `tests/Fixtures/HostFixtureServiceProvider.php`.
 *
 * @command  vendor/bin/pest tests/Integration/EndpointResponsesTest.php
 */

/**
 * The calls the counting fixture handlers have taken in this test.
 *
 * @return int The count.
 */
function handlerCalls(): int
{
    return app(HandlerCalls::class)->count;
}

it("wraps an endpoint's data, from an Arrayable included, as {version, data} with the definition's version", function (): void {
    $this->getJson('/api/v1/fixture/uncached/a')
        ->assertOk()
        ->assertExactJson(['version' => 'v1', 'data' => ['id' => 'a', 'call' => 1]]);

    $this->getJson('/api/v2/fixture/cached/a')
        ->assertOk()
        ->assertExactJson(['version' => 'v2', 'data' => ['id' => 'a', 'call' => 2]]);
});

it('does not call the handler again within the cache time, and says how long a client may keep it', function (): void {
    // Request the cached endpoint twice
    $first = $this->get('/api/v1/fixture/cached/a');
    $second = $this->get('/api/v1/fixture/cached/a');

    // Expect one handler call, the same body twice, and the cache time in the header
    expect(handlerCalls())->toBe(1)
        ->and($second->json())->toBe($first->json())->toBe(['version' => 'v1', 'data' => ['id' => 'a', 'call' => 1]]);
    $second->assertHeader('Cache-Control', 'max-age=60, public');
});

it("stores the data under the endpoint's cache key for its cache time", function (): void {
    // Request the cached endpoint, then read the store directly
    $this->get('/api/v1/fixture/cached/a')->assertOk();
    $definition = app(ClinicalApiRegistry::class)->find('fixture.cached') ?? throw new LogicException('The fixture endpoint is not registered.');
    $key = EndpointCacheKey::for($definition, ['id' => 'a'], app(EndpointCacheGeneration::class)->current($definition), 'http://localhost');

    expect(Cache::get($key))->toBe(['id' => 'a', 'call' => 1]);

    // Expect the entry gone once the cache time passes
    $this->travel(61)->seconds();
    expect(Cache::get($key))->toBeNull();
});

it('caches each route parameter and each version separately', function (): void {
    // Request two parameters and another version of the same handler
    $this->get('/api/v1/fixture/cached/a')->assertJsonPath('data.call', 1);
    $this->get('/api/v1/fixture/cached/b')->assertJsonPath('data.call', 2);
    $this->get('/api/v2/fixture/cached/a')->assertJsonPath('data.call', 3);
    $this->get('/api/v1/fixture/cached/a')->assertJsonPath('data.call', 1);

    expect(handlerCalls())->toBe(3);
});

it('calls the handler on every request when the cache time is zero, and marks nothing cacheable', function (): void {
    // Request the uncached endpoint twice
    $this->get('/api/v1/fixture/uncached/a')->assertJsonPath('data.call', 1);
    $response = $this->get('/api/v1/fixture/uncached/a')->assertJsonPath('data.call', 2);

    expect(handlerCalls())->toBe(2)
        ->and($response->headers->get('Cache-Control'))->not->toContain('max-age')->not->toContain('public');
});

it('answers a missing record with a JSON 404 and never caches it', function (): void {
    // Ask twice for a record the handler reports missing, with no Accept header
    $this->get('/api/v1/fixture/missing/nope')->assertNotFound()->assertExactJson(['message' => 'No record [nope].']);
    $response = $this->get('/api/v1/fixture/missing/nope')->assertNotFound();

    // Expect the handler asked both times, and no cache time on the error
    expect(handlerCalls())->toBe(2)
        ->and($response->headers->get('Content-Type'))->toBe('application/json')
        ->and($response->headers->get('Cache-Control'))->not->toContain('max-age');
});

it('renders a 404 the handler throws as JSON, not HTML, for a client that asks for neither', function (): void {
    $response = $this->get('/api/v1/fixture/missing/thrown', ['Accept' => 'text/html']);

    $response->assertNotFound()->assertJson(['message' => 'Thrown record not found.']);
    expect($response->headers->get('Content-Type'))->toBe('application/json');
});

it('renders a throttled request as JSON', function (): void {
    // Spend the fixture endpoint's seven requests a minute, then one more
    foreach (range(1, 7) as $request) {
        $this->get("/api/v1/fixture/echo/{$request}")->assertOk();
    }

    $response = $this->get('/api/v1/fixture/echo/8');
    $response->assertTooManyRequests()->assertJsonStructure(['message']);
});

it('serves a record the handler finds in the envelope, from cache the second time', function (): void {
    $this->get('/api/v1/fixture/missing/present')->assertOk()->assertExactJson(['version' => 'v1', 'data' => ['id' => 'present']]);
    $this->get('/api/v1/fixture/missing/present')->assertOk();

    expect(handlerCalls())->toBe(1);
});

it('marks a deprecated endpoint with its deprecation moment and sunset, and keeps answering', function (): void {
    $this->get('/api/v1/fixture/retiring/a')
        ->assertOk()
        ->assertExactJson(['version' => 'v1', 'data' => ['echo' => 'a']])
        ->assertHeader('Deprecation', '@'.new DateTimeImmutable('2026-12-01T00:00:00Z')->getTimestamp())
        ->assertHeader('Sunset', 'Wed, 30 Jun 2027 23:00:00 GMT');
});

it('marks an endpoint deprecated with no moment as true, with no sunset', function (): void {
    $this->get('/api/v1/fixture/deprecated/present')
        ->assertOk()
        ->assertExactJson(['version' => 'v1', 'data' => ['id' => 'present']])
        ->assertHeader('Deprecation', 'true')
        ->assertHeaderMissing('Sunset');
});

it("marks the error response a deprecated endpoint's handler returns", function (): void {
    $this->get('/api/v1/fixture/deprecated/nope')
        ->assertNotFound()
        ->assertExactJson(['message' => 'No record [nope].'])
        ->assertHeader('Deprecation', 'true');
});

it('adds no deprecation headers to a current endpoint', function (): void {
    $this->get('/api/v1/fixture/echo/a')->assertOk()->assertHeaderMissing('Deprecation')->assertHeaderMissing('Sunset');
});

it('answers an endpoint without the envelope as its bare data at its own route, cached as any other', function (): void {
    $this->getJson('/fixture-bare/a')
        ->assertOk()
        ->assertExactJson(['id' => 'a', 'call' => 1])
        ->assertHeader('Cache-Control', 'max-age=60, public');

    $this->getJson('/fixture-bare/a')->assertExactJson(['id' => 'a', 'call' => 1]);

    expect(handlerCalls())->toBe(1);
});
