<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocEndpoints;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\HostFixtureServiceProvider;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

covers(FindADocEndpoints::class, ServiceProvider::class);

/**
 * The Find a Doc provider routes match ahead of a host's greedy front-end routes.
 *
 * The test host adds `{entry}/{section}` before the add-on boots, as `uams-statamic` does for its
 * Area of Expertise sections, and `{page}/{rest}` after, as a host's `routes/web.php` does. Both
 * match the index path, and Laravel takes the first route that matches.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/FindADocRouteOrderTest.php
 */

/**
 * The route the router matches for a GET of a path.
 */
function findADocMatchedRoute(string $path): Route
{
    return app(Router::class)->getRoutes()->match(Request::create($path, 'GET'));
}

/**
 * The host's greedy routes, which the API routes must precede.
 *
 * @return list<Route>
 */
function findADocGreedyRoutes(): array
{
    return array_values(array_filter(
        app(Router::class)->getRoutes()->getRoutes(),
        fn (Route $route): bool => in_array($route->uri(), ['{entry}/{section}', '{page}/{rest}'], true),
    ));
}

it("really is shadowed by the host's routes in this host, which is what the tests below guard against", function (): void {
    $greedy = findADocGreedyRoutes();

    expect($greedy)->toHaveCount(2);

    foreach ($greedy as $route) {
        expect($route->matches(Request::create('/api/v1/find-a-doc/providers', 'GET')))->toBeTrue();
    }
});

it('matches the index path to the index endpoint, ahead of the host routes', function (): void {
    expect(findADocMatchedRoute('/api/v1/find-a-doc/providers')->getName())->toBe('clinical-apis.find-a-doc.providers.index');
});

it('matches the show path to the show endpoint, with its parameter', function (): void {
    $route = findADocMatchedRoute('/api/v1/find-a-doc/providers/abc');

    expect($route->getName())->toBe('clinical-apis.find-a-doc.providers.show')
        ->and($route->parameter('provider'))->toBe('abc');
});

it("leaves the host's own routes reachable for a path that is not the API's", function (): void {
    $this->get('/some/overview')->assertOk()->assertSee(HostFixtureServiceProvider::GREEDY_BEFORE);
    $this->get('/after/overview')->assertOk()->assertSee(TestCase::GREEDY_AFTER);
});
