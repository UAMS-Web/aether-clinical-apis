<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheRoot;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointDispatcher;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\CountingController;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\HandlerCalls;

/**
 * The dispatcher refuses a request it cannot tie to an invokable, registered
 * endpoint, with a message saying which. Its answers are covered by
 * `tests/Integration/EndpointResponsesTest.php`.
 *
 * @command  vendor/bin/pest tests/Unit/EndpointDispatcherTest.php
 */

/**
 * A dispatcher over a registry holding the given definition.
 *
 * @param  ?EndpointDefinition  $definition  The definition to register, if any.
 * @param  ?Container  $container  The container handlers are built from, or a new one when null.
 * @return EndpointDispatcher The dispatcher.
 */
function dispatcherFor(?EndpointDefinition $definition, ?Container $container = null): EndpointDispatcher
{
    $registry = new ClinicalApiRegistry(new Repository(['clinical_apis' => ['route_prefix' => 'api', 'rate_limit_per_minute' => 60, 'cache_ttl' => 0]]));
    if ($definition instanceof EndpointDefinition) {
        $registry->register($definition);
    }

    $cache = new CacheRepository(new ArrayStore);

    return new EndpointDispatcher($registry, $container ?? new Container, $cache, new EndpointCacheGeneration($cache), new EndpointCacheRoot(fn (): string => 'https://unit.test'));
}

/**
 * A request matched to a route that names the given endpoint key.
 *
 * @param  string  $key  The endpoint key the route carries.
 * @return Request The request.
 */
function requestForKey(string $key): Request
{
    $request = Request::create('/api/v1/set/items/7');
    $route = new Route('GET', 'api/v1/set/items/{id}', ['clinical_api' => ['key' => $key]]);
    $route->bind($request);

    $request->setRouteResolver(fn (): Route => $route);

    return $request;
}

it("answers a registered endpoint's route with its handler's data", function (): void {
    $dispatcher = dispatcherFor(new EndpointDefinition(key: 'set.items', version: 'v1', set: 'set', path: 'items/{id}', action: EchoController::class));

    expect($dispatcher(requestForKey('set.items'))->getContent())->toBe('{"version":"v1","data":{"echo":"7"}}');
});

it('refuses a request with no route', function (): void {
    dispatcherFor(null)(Request::create('/api/v1/set/items/7'));
})->throws(LogicException::class, 'was dispatched without a route');

it('refuses a route naming an endpoint that is not registered, and says to clear the route cache', function (): void {
    dispatcherFor(null)(requestForKey('set.gone'));
})->throws(LogicException::class, 'The route [api/v1/set/items/{id}] names the clinical API endpoint [set.gone], which is not registered. Clear the route cache');

it('refuses a route whose action carries no key', function (): void {
    // A route mounted without the dispatcher's key
    $request = Request::create('/api/v1/set/items/7');
    $route = new Route('GET', 'api/v1/set/items/{id}', []);
    $route->bind($request);

    $request->setRouteResolver(fn (): Route => $route);

    dispatcherFor(null)($request);
})->throws(LogicException::class, 'names the clinical API endpoint [], which is not registered');

it('refuses an endpoint whose action is not invokable', function (): void {
    dispatcherFor(new EndpointDefinition(key: 'set.items', version: 'v1', set: 'set', path: 'items/{id}', action: HandlerCalls::class))(requestForKey('set.items'));
})->throws(LogicException::class, 'names the action ['.HandlerCalls::class.'], which is not invokable');

it('caches an endpoint whose cache time is one second', function (): void {
    // Dispatch the same request twice to a counting handler cached for one second
    $container = new Container;
    $dispatcher = dispatcherFor(new EndpointDefinition(key: 'set.items', version: 'v1', set: 'set', path: 'items/{id}', action: CountingController::class, cacheTtl: 1), $container);
    $dispatcher(requestForKey('set.items'));
    $response = $dispatcher(requestForKey('set.items'));

    // Expect one call, and the one second in the header
    expect($container->make(HandlerCalls::class)->count)->toBe(1)
        ->and($response->headers->get('Cache-Control'))->toBe('max-age=1, public');
});

it('treats a route whose key is not a string as naming no endpoint', function (): void {
    // A route action whose key is a number
    $request = Request::create('/api/v1/set/items/7');
    $route = new Route('GET', 'api/v1/set/items/{id}', ['clinical_api' => ['key' => 7]]);
    $route->bind($request);

    $request->setRouteResolver(fn (): Route => $route);

    dispatcherFor(null)($request);
})->throws(LogicException::class, 'names the clinical API endpoint [], which is not registered');
