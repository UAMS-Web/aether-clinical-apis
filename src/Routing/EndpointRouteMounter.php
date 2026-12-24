<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Routing;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;

/**
 * Mounts every registered endpoint as a route.
 *
 * Each endpoint is a GET route at `{prefix}/{version}/{set}/{path}`, named
 * `clinical-apis.{key}`, behind the `api` middleware group and a per-minute
 * throttle. The route's action carries the endpoint's key and resolved cache
 * time under `clinical_api`, for the response layer to read.
 *
 * The endpoints are then moved ahead of every route already added, so a greedy
 * route registered before the add-on booted cannot answer an endpoint's URL;
 * routes added later follow them.
 */
final class EndpointRouteMounter
{
    /**
     * The route-name prefix every endpoint's name starts with.
     */
    public const string NAME_PREFIX = 'clinical-apis.';

    /**
     * Hold the router, the registry and the application.
     *
     * @param  Router  $router  The router the routes are added to.
     * @param  ClinicalApiRegistry  $registry  The endpoints to mount.
     * @param  Container  $app  The application, asked whether its routes are cached.
     */
    public function __construct(
        private readonly Router $router,
        private readonly ClinicalApiRegistry $registry,
        private readonly Container $app,
    ) {}

    /**
     * Add a route for every registered endpoint, in registration order, unless
     * the routes are cached: the cache then already holds the endpoints.
     */
    public function mount(): void
    {
        // Leave a cached route list as it is
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        $prefix = $this->registry->prefix();

        foreach ($this->registry->all() as $definition) {
            // Serve the endpoint behind the API group and its throttle
            $route = $this->router->get(ltrim("{$prefix}/{$definition->uri()}", '/'), $definition->action)
                ->name(self::NAME_PREFIX.$definition->key)
                ->middleware(['api', \sprintf('throttle:%d,1', $this->registry->throttleFor($definition))]);

            // Record the endpoint's key and cache time for the response layer
            $route->setAction([
                ...$route->action,
                'clinical_api' => [
                    'key' => $definition->key,
                    'cache_ttl' => $this->registry->cacheTtlFor($definition),
                ],
            ]);
        }

        // Put the endpoints ahead of the routes added before them
        $this->moveEndpointsFirst();
    }

    /**
     * Rebuild the router's route collection with every endpoint first, keeping
     * the order within the endpoints and within the other routes.
     */
    private function moveEndpointsFirst(): void
    {
        // Split the routes into the endpoints and the rest, in their current order
        $endpoints = [];
        $others = [];
        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            if (\array_key_exists('clinical_api', $route->action)) {
                $endpoints[] = $route;
            } else {
                $others[] = $route;
            }
        }

        // Hand the router a collection in the new order
        $collection = new RouteCollection;
        foreach ([...$endpoints, ...$others] as $route) {
            $collection->add($route);
        }

        $this->router->setRoutes($collection);
    }
}
