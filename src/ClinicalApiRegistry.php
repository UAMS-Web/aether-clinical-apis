<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Contracts\Config\Repository;
use UAMSWeb\Aether\ClinicalApis\Exceptions\EndpointRegistrationException;

/**
 * The registry of read-only clinical API endpoints.
 *
 * Any service provider registers its definitions from its `register()` method.
 * The add-on mounts them while it boots, ahead of the host's own routes, and then
 * closes the registry: a definition registered later would never be served, so it
 * is refused rather than ignored.
 *
 * The class is a container singleton by its attribute, so a provider that
 * registers before this add-on's provider has bound it still fills the one
 * registry the routes are mounted from.
 */
#[Singleton]
final class ClinicalApiRegistry
{
    /**
     * The registered definitions, by key, in registration order.
     *
     * @var array<string, EndpointDefinition>
     */
    private array $definitions = [];

    /**
     * Whether the definitions have been mounted, after which none may be added.
     */
    // PCOV maps no executed line to a property default, so Pest reports this mutant uncovered,
    // though every registration test fails with it: a registry starting closed refuses everything.
    // @pest-mutate-ignore: FalseToTrue
    private bool $closed = false;

    /**
     * Hold the configuration the throttle and cache defaults come from.
     *
     * @param  Repository  $config  The application's configuration.
     */
    public function __construct(private readonly Repository $config) {}

    /**
     * Register an endpoint.
     *
     * @param  EndpointDefinition  $definition  The endpoint to serve.
     *
     * @throws EndpointRegistrationException When the method is not GET, the key or the method and path is taken, or the routes are already mounted.
     */
    public function register(EndpointDefinition $definition): void
    {
        // Refuse a definition that would never be mounted
        if ($this->closed) {
            throw EndpointRegistrationException::afterMount($definition);
        }

        // Keep the registry read-only
        if ($definition->method !== 'GET') {
            throw EndpointRegistrationException::notReadOnly($definition);
        }

        // Refuse a key or a method and path another definition holds
        foreach ($this->definitions as $existing) {
            if ($existing->key === $definition->key) {
                throw EndpointRegistrationException::duplicateKey($existing, $definition);
            }

            if ($existing->signature() === $definition->signature()) {
                throw EndpointRegistrationException::duplicateRoute($existing, $definition);
            }
        }

        $this->definitions[$definition->key] = $definition;
    }

    /**
     * Refuse two definitions served at the same method and path below the prefix.
     *
     * `register()` compares definitions without the prefix, which a provider
     * registering before this add-on cannot read yet, so an endpoint whose own
     * route equals another's prefixed path passes it. The mounter calls this
     * once every provider has registered, before any route is added, as Laravel
     * would otherwise keep only the later of the two.
     *
     * @throws EndpointRegistrationException When two definitions are served at the same method and path.
     */
    public function refuseDuplicateServedPaths(): void
    {
        $prefix = $this->prefix();
        $seen = [];
        foreach ($this->definitions as $definition) {
            $signature = $definition->servedSignature($prefix);
            if (isset($seen[$signature])) {
                throw EndpointRegistrationException::duplicateRoute($seen[$signature], $definition);
            }

            $seen[$signature] = $definition;
        }
    }

    /**
     * Every registered definition, in registration order.
     *
     * @return list<EndpointDefinition> The definitions.
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }

    /**
     * The definition registered under a key.
     *
     * @param  string  $key  The endpoint's key.
     * @return ?EndpointDefinition The definition, or null when none has the key.
     */
    public function find(string $key): ?EndpointDefinition
    {
        return $this->definitions[$key] ?? null;
    }

    /**
     * Refuse every later registration, once the definitions are mounted.
     */
    public function close(): void
    {
        $this->closed = true;
    }

    /**
     * The requests a client may make each minute: the definition's own, or the configured default.
     *
     * @param  EndpointDefinition  $definition  The endpoint.
     * @return int The requests allowed each minute.
     */
    public function throttleFor(EndpointDefinition $definition): int
    {
        return $definition->throttlePerMinute ?? $this->config->integer('clinical_apis.rate_limit_per_minute');
    }

    /**
     * The seconds a response is cached: the definition's own, or the configured default.
     *
     * @param  EndpointDefinition  $definition  The endpoint.
     * @return int The cache time in seconds; 0 turns caching off.
     */
    public function cacheTtlFor(EndpointDefinition $definition): int
    {
        return $definition->cacheTtl ?? $this->config->integer('clinical_apis.cache_ttl');
    }

    /**
     * The URL prefix every endpoint is served under, without slashes.
     *
     * @return string The prefix, such as `api`.
     */
    public function prefix(): string
    {
        return trim($this->config->string('clinical_apis.route_prefix'), '/');
    }
}
