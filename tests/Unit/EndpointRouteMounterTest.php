<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Exceptions\EndpointRegistrationException;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointDispatcher;
use UAMSWeb\Aether\ClinicalApis\Http\Middleware\AcceptJson;
use UAMSWeb\Aether\ClinicalApis\Routing\EndpointRouteMounter;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;

/**
 * The mounter turns every definition into a named, throttled GET route ahead of
 * the routes already registered.
 *
 * @command  vendor/bin/pest tests/Unit/EndpointRouteMounterTest.php
 */

/**
 * A router over a container, and a registry over the given prefix.
 *
 * @param  string  $prefix  The configured route prefix.
 * @param  ?Container  $container  The application, or a plain container when null.
 * @return array{Router, ClinicalApiRegistry, Container} The router, the registry and the container.
 */
function mounterFixture(string $prefix = 'api', ?Container $container = null): array
{
    $container ??= new Container;
    $router = new Router(new Dispatcher($container), $container);
    $registry = new ClinicalApiRegistry(new Repository(['clinical_apis' => ['route_prefix' => $prefix, 'rate_limit_per_minute' => 60, 'cache_ttl' => 300]]));

    return [$router, $registry, $container];
}

/**
 * The URI of every route on the router, in match order.
 *
 * @param  Router  $router  The router.
 * @return list<string> The URIs.
 */
function routeUris(Router $router): array
{
    return array_map(fn (Route $route): string => $route->uri(), array_values($router->getRoutes()->getRoutes()));
}

it('mounts each definition as a GET route under the prefix, named after its key', function (): void {
    // Register one endpoint and mount it
    [$router, $registry, $container] = mounterFixture();
    $registry->register(new EndpointDefinition(key: 'set.show', version: 'v1', set: 'set', path: 'items/{id}', action: EchoController::class));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    // Expect one GET route at the full URI with the endpoint's name and action
    $route = $router->getRoutes()->getRoutes()[0];
    expect($router->getRoutes()->getRoutes())->toHaveCount(1)
        ->and($route->uri())->toBe('api/v1/set/items/{id}')
        ->and($route->methods())->toBe(['GET', 'HEAD'])
        ->and($route->getName())->toBe('clinical-apis.set.show')
        ->and($route->getActionName())->toBe(EndpointDispatcher::class);
});

it('puts every endpoint behind the JSON middleware, the api group and its resolved throttle', function (): void {
    // Register one endpoint with its own throttle and one without
    [$router, $registry, $container] = mounterFixture();
    $registry->register(new EndpointDefinition(key: 'own', version: 'v1', set: 'set', path: 'own', action: EchoController::class, throttlePerMinute: 9));
    $registry->register(new EndpointDefinition(key: 'inherited', version: 'v1', set: 'set', path: 'inherited', action: EchoController::class));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    // Expect the group and the throttle each resolves to
    [$own, $inherited] = $router->getRoutes()->getRoutes();
    expect($own->middleware())->toBe([AcceptJson::class, 'api', 'throttle:9,1'])
        ->and($inherited->middleware())->toBe([AcceptJson::class, 'api', 'throttle:60,1']);
});

it('answers every endpoint with the dispatcher and records its key on the route action', function (): void {
    // Register one endpoint and mount it
    [$router, $registry, $container] = mounterFixture();
    $registry->register(new EndpointDefinition(key: 'set.items', version: 'v1', set: 'set', path: 'items', action: EchoController::class, cacheTtl: 0));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    // Expect the dispatcher as the action, with the key beside Laravel's own action keys
    $route = $router->getRoutes()->getRoutes()[0];
    expect($route->getAction('clinical_api'))->toBe(['key' => 'set.items'])
        ->and($route->getAction('uses'))->toBe(EndpointDispatcher::class.'@__invoke');
});

it('moves the endpoints ahead of the routes registered before them, keeping each group in order', function (): void {
    // Register two routes before mounting, then two endpoints
    [$router, $registry, $container] = mounterFixture();
    $router->get('{entry}/{section}', fn (): string => 'greedy')->where('section', '.*');
    $router->get('about', fn (): string => 'about');
    $registry->register(new EndpointDefinition(key: 'b', version: 'v1', set: 'set', path: 'b', action: EchoController::class));
    $registry->register(new EndpointDefinition(key: 'a', version: 'v1', set: 'set', path: 'a', action: EchoController::class));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    // Expect the endpoints first, in registration order, then the earlier routes in theirs
    expect(routeUris($router))->toBe(['api/v1/set/b', 'api/v1/set/a', '{entry}/{section}', 'about']);
});

it('keeps the routes findable by name after reordering', function (): void {
    // Mount an endpoint behind a named route registered earlier
    [$router, $registry, $container] = mounterFixture();
    $router->get('home', fn (): string => 'home')->name('home');
    $registry->register(new EndpointDefinition(key: 'set.items', version: 'v1', set: 'set', path: 'items', action: EchoController::class));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    // Expect both names to resolve on the router's new collection
    expect($router->getRoutes()->getByName('clinical-apis.set.items')?->uri())->toBe('api/v1/set/items')
        ->and($router->getRoutes()->getByName('home')?->uri())->toBe('home');
});

it('serves the endpoints at the root when the prefix is empty', function (): void {
    // Mount with an empty prefix
    [$router, $registry, $container] = mounterFixture('');
    $registry->register(new EndpointDefinition(key: 'set.items', version: 'v1', set: 'set', path: 'items', action: EchoController::class));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    expect(routeUris($router))->toBe(['v1/set/items']);
});

/**
 * A container that reports its routes as cached or not, as an application does.
 *
 * @param  bool  $cached  Whether the routes are cached.
 * @return Container The container.
 */
function routeCachingContainer(bool $cached): Container
{
    return new class($cached) extends Container implements CachesRoutes
    {
        /**
         * Hold the answer to give.
         *
         * @param  bool  $cached  Whether the routes are cached.
         */
        public function __construct(private readonly bool $cached) {}

        /**
         * Whether the routes are cached.
         */
        public function routesAreCached(): bool
        {
            return $this->cached;
        }

        /**
         * The cached routes file, which these tests never read.
         */
        public function getCachedRoutesPath(): string
        {
            return '';
        }
    };
}

it('mounts nothing when the routes are cached, since the cache already holds the endpoints', function (): void {
    // Register an endpoint on an application whose routes are cached
    [$router, $registry, $container] = mounterFixture(container: routeCachingContainer(true));
    $router->get('about', fn (): string => 'about');
    $registry->register(new EndpointDefinition(key: 'set.items', version: 'v1', set: 'set', path: 'items', action: EchoController::class));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    // Expect the route list untouched
    expect(routeUris($router))->toBe(['about']);
});

it('mounts the endpoints when the application caches routes but has not cached them', function (): void {
    // Register an endpoint on an application with no route cache yet
    [$router, $registry, $container] = mounterFixture(container: routeCachingContainer(false));
    $registry->register(new EndpointDefinition(key: 'set.items', version: 'v1', set: 'set', path: 'items', action: EchoController::class));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    expect(routeUris($router))->toBe(['api/v1/set/items']);
});

it('mounts an endpoint with its own route at that route, outside the prefix', function (): void {
    [$router, $registry, $container] = mounterFixture();
    $registry->register(new EndpointDefinition(key: 'wp.show', version: 'v1', set: 'set', path: 'items/{id}', action: EchoController::class, route: 'wp-json/wp/v2/provider/{id}'));
    new EndpointRouteMounter($router, $registry, $container)->mount();

    expect(routeUris($router))->toBe(['wp-json/wp/v2/provider/{id}'])
        ->and($router->getRoutes()->getRoutes()[0]->getName())->toBe('clinical-apis.wp.show');
});

it('refuses to mount two endpoints served at the same path, adding no route', function (): void {
    [$router, $registry, $container] = mounterFixture();
    $registry->register(new EndpointDefinition(key: 'a', version: 'v1', set: 'set', path: 'items', action: EchoController::class));
    $registry->register(new EndpointDefinition(key: 'b', version: 'v2', set: 'set', path: 'items', action: EchoController::class, route: 'api/v1/set/items'));

    expect(fn () => new EndpointRouteMounter($router, $registry, $container)->mount())->toThrow(EndpointRegistrationException::class)
        ->and(routeUris($router))->toBe([]);
});
