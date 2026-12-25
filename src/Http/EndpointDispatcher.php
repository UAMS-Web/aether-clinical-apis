<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * Answers every mounted endpoint: calls its handler, caches and wraps the data
 * it returns, and marks a deprecated endpoint's responses.
 *
 * A handler returns its data (an array, an `Arrayable` or any value JSON can
 * encode), which is answered as `{"version": ..., "data": ...}`, or as it is
 * when the definition turns the envelope off. With a cache
 * time above zero the data is kept under `EndpointCacheKey` for that many
 * seconds, so a repeat request within it does not call the handler, and the
 * response says `Cache-Control: max-age=<seconds>, public`. The key carries
 * the endpoint's cache generation, so clearing the endpoint's cache, when a
 * watched entry changes or on command, makes the next request call the handler.
 * A handler may instead return a response, such as `EndpointResponse::notFound()`,
 * which is answered as it is and never cached; an exception it throws is never
 * cached either.
 */
final class EndpointDispatcher
{
    /**
     * Hold the registry, the container the handlers are built from, and the cache.
     *
     * @param  ClinicalApiRegistry  $registry  The registered endpoints.
     * @param  Container  $container  Builds and calls the handlers.
     * @param  Cache  $cache  Keeps the endpoints' data: the store `EndpointCacheStore` names.
     * @param  EndpointCacheGeneration  $generation  Each endpoint's cache generation, which clearing replaces.
     */
    public function __construct(
        private readonly ClinicalApiRegistry $registry,
        private readonly Container $container,
        private readonly Cache $cache,
        private readonly EndpointCacheGeneration $generation,
        private readonly EndpointCacheRoot $root,
    ) {}

    /**
     * Answer the endpoint the request's route was mounted for.
     *
     * @param  Request  $request  The request.
     * @return Response The endpoint's response.
     *
     * @throws LogicException When the route was not mounted for a registered endpoint, or its action is not invokable.
     */
    public function __invoke(Request $request): Response
    {
        // Find the endpoint the route was mounted for
        $route = $request->route();
        if (! $route instanceof Route) {
            throw new LogicException('A clinical API endpoint was dispatched without a route.');
        }

        $definition = $this->definitionFor($route);
        $ttl = $this->registry->cacheTtlFor($definition);
        $handler = $this->container->make($definition->action);
        if (! \is_callable($handler)) {
            throw new LogicException("The clinical API endpoint [{$definition->key}] names the action [{$definition->action}], which is not invokable.");
        }

        $build = fn (): mixed => $this->data($this->container->call($handler, $route->parameters()));

        // Read the data from the cache when the endpoint is cached, else from the handler
        try {
            // A time of zero gives the same answer through the cache, whose put() stores nothing for a time of
            // zero or less, so the lower bound of this comparison is an equivalent mutant
            // @pest-mutate-ignore: GreaterToGreaterOrEqual, DecrementInteger
            $data = $ttl > 0
                ? $this->cache->remember(EndpointCacheKey::for($definition, $route->originalParameters(), $this->generation->current($definition), $this->root->current()), $ttl, $build)
                : $build();
        } catch (EndpointAnswered $endpointAnswered) {
            return $this->markDeprecation($endpointAnswered->response, $definition);
        }

        // Wrap the data unless the endpoint answers it bare, and let clients keep a cached endpoint's response
        // as long as the server does
        $response = $definition->envelope ? EndpointResponse::envelope($definition->version, $data) : new JsonResponse($data);
        if ($ttl > 0) {
            $response->setPublic()->setMaxAge($ttl);
        }

        return $this->markDeprecation($response, $definition);
    }

    /**
     * The registered endpoint a route was mounted for.
     *
     * @param  Route  $route  The matched route.
     * @return EndpointDefinition The endpoint.
     *
     * @throws LogicException When the route names no registered endpoint.
     */
    private function definitionFor(Route $route): EndpointDefinition
    {
        $action = $route->getAction('clinical_api');
        $key = \is_array($action) && \is_string($action['key'] ?? null) ? $action['key'] : '';

        return $this->registry->find($key)
            ?? throw new LogicException("The route [{$route->uri()}] names the clinical API endpoint [{$key}], which is not registered. Clear the route cache if endpoints changed.");
    }

    /**
     * The data a handler returned, or the response it answered with thrown out.
     *
     * @param  mixed  $result  What the handler returned.
     * @return mixed The data to wrap and cache.
     *
     * @throws EndpointAnswered When the handler returned a response.
     */
    private function data(mixed $result): mixed
    {
        if ($result instanceof Response) {
            throw new EndpointAnswered($result);
        }

        return $result instanceof Arrayable ? $result->toArray() : $result;
    }

    /**
     * Add the `Deprecation` and `Sunset` headers to a deprecated endpoint's response.
     *
     * `Deprecation` is `@<Unix time>` when the definition gives the moment
     * (RFC 9745) and `true` when it only says the endpoint is deprecated;
     * `Sunset` is an HTTP date (RFC 8594).
     *
     * @param  Response  $response  The response.
     * @param  EndpointDefinition  $definition  The endpoint.
     * @return Response The response, with the headers when the endpoint is deprecated.
     */
    private function markDeprecation(Response $response, EndpointDefinition $definition): Response
    {
        if ($definition->deprecated === false) {
            return $response;
        }

        $response->headers->set('Deprecation', $definition->deprecated instanceof DateTimeInterface ? '@'.$definition->deprecated->getTimestamp() : 'true');

        if ($definition->sunset instanceof DateTimeInterface) {
            $response->headers->set('Sunset', DateTimeImmutable::createFromInterface($definition->sunset)->setTimezone(new DateTimeZone('UTC'))->format('D, d M Y H:i:s \G\M\T'));
        }

        return $response;
    }
}
