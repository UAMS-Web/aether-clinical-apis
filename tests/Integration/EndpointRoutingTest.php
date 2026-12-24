<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Exceptions\EndpointRegistrationException;
use UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi;
use UAMSWeb\Aether\ClinicalApis\Http\Middleware\AcceptJson;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\HostFixtureServiceProvider;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

/**
 * Endpoints another provider registers are served in a booted Statamic, ahead
 * of greedy front-end routes added before and after the add-on boots.
 *
 * `tests/Fixtures/HostFixtureServiceProvider.php` registers the endpoints and
 * the earlier greedy route; `TestCase::defineWebRoutes()` adds the later one.
 *
 * @command  vendor/bin/pest tests/Integration/EndpointRoutingTest.php
 */
it('serves an endpoint another provider registered at {prefix}/{version}/{set}/{path}', function (): void {
    // Request the fixture endpoint and expect its own answer
    $this->getJson('/api/v1/fixture/echo/42')
        ->assertOk()
        ->assertExactJson(['version' => 'v1', 'data' => ['echo' => '42']]);
});

it('answers the endpoint ahead of greedy routes added before and after the add-on boots', function (): void {
    // Expect both greedy routes live: each answers a URL no endpoint holds
    $this->get('/host-page/anything/deeper')->assertOk()->assertSee(HostFixtureServiceProvider::GREEDY_BEFORE);
    $this->get('/after/anything')->assertOk()->assertSee(TestCase::GREEDY_AFTER);

    // Expect neither greedy route to take a Control Panel URL
    expect($this->get('/cp/anything')->getContent())
        ->not->toContain(HostFixtureServiceProvider::GREEDY_BEFORE)
        ->not->toContain(TestCase::GREEDY_AFTER);

    // Expect the endpoint's exact body, which neither greedy route gives, at its URL
    $this->get('/api/v1/fixture/defaults/7')
        ->assertOk()
        ->assertExactJson(['version' => 'v1', 'data' => ['echo' => '7']]);
});

it('places every endpoint ahead of the greedy routes in match order', function (): void {
    // Read the match order of the GET routes, keeping the four under test
    $watched = ['api/v1/fixture/echo/{id}', 'api/v1/fixture/defaults/{id}', '{entry}/{section}', '{page}/{rest}'];
    $order = collect(Route::getRoutes()->get('GET'))->map->uri()->intersect($watched)->values()->all();

    // Expect both endpoints, in registration order, before either greedy route
    expect($order)->toBe($watched);
});

it('throttles an endpoint at its own limit, and one without a limit at the configured default', function (): void {
    expect(Route::getRoutes()->getByName('clinical-apis.fixture.echo')?->middleware())->toBe([AcceptJson::class, 'api', 'throttle:7,1'])
        ->and(Route::getRoutes()->getByName('clinical-apis.fixture.defaults')?->middleware())->toBe([AcceptJson::class, 'api', 'throttle:60,1']);
});

it('gives an endpoint without its own cache time the configured default', function (): void {
    // Expect each response to be cacheable for its endpoint's time: its own, or the configured default
    $this->get('/api/v1/fixture/echo/1')->assertHeader('Cache-Control', 'max-age=30, public');
    $this->get('/api/v1/fixture/defaults/1')->assertHeader('Cache-Control', 'max-age=300, public');
});

it("limits requests at the endpoint's throttle", function (): void {
    // Spend the fixture endpoint's seven requests a minute
    foreach (range(1, 7) as $request) {
        $this->getJson("/api/v1/fixture/echo/{$request}")->assertOk();
    }

    // Expect the eighth refused
    $this->getJson('/api/v1/fixture/echo/1')->assertTooManyRequests();
});

it('resolves the facade and the container to the one registry the routes came from', function (): void {
    // Expect the fixture's two definitions in the shared registry
    expect(ClinicalApi::getFacadeRoot())->toBe(app(ClinicalApiRegistry::class))
        ->and(collect(ClinicalApi::all())->map->key->all())->toContain('fixture.echo', 'fixture.defaults');
});

it('refuses a definition registered after the endpoints were mounted', function (): void {
    ClinicalApi::register(new EndpointDefinition(key: 'late', version: 'v1', set: 'fixture', path: 'late', action: EchoController::class));
})->throws(EndpointRegistrationException::class, 'was registered after the endpoints were mounted');
