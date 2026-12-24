<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * One read-only endpoint the registry mounts.
 *
 * The endpoint is served at `{prefix}/{version}/{set}/{path}`, where the prefix
 * comes from `clinical_apis.route_prefix`. A throttle or cache time left null
 * inherits the configured default when the registry resolves it.
 */
final readonly class EndpointDefinition
{
    /**
     * The HTTP method, upper-cased.
     */
    public string $method;

    /**
     * The path below the set, without leading or trailing slashes; empty for the set's root.
     */
    public string $path;

    /**
     * The handles of the collections the endpoint reads, each once, in the order given.
     *
     * @var list<string>
     */
    public array $watches;

    /**
     * Describe an endpoint.
     *
     * @param  string  $key  A unique key, also the route name's suffix, such as `find-a-doc.providers.index`.
     * @param  string  $version  The API version segment, such as `v1`.
     * @param  string  $set  The endpoint set segment, such as `find-a-doc`.
     * @param  string  $path  The path below the set, such as `providers/{provider}`.
     * @param  class-string  $action  The invokable controller that answers the endpoint.
     * @param  string  $description  A short description of what the endpoint returns.
     * @param  string  $method  The HTTP method; the registry accepts only `GET`.
     * @param  ?int  $throttlePerMinute  Requests a client may make each minute, or null for the configured default.
     * @param  ?int  $cacheTtl  Seconds a response is cached, or null for the configured default.
     * @param  DateTimeInterface|bool  $deprecated  False while current; true, or the moment it was deprecated, once deprecated.
     * @param  ?DateTimeInterface  $sunset  When a deprecated endpoint stops answering, if that is known.
     * @param  array<array-key, mixed>  $watches  The handles of the collections the endpoint reads; saving, deleting or reaching the scheduled date of one of their entries clears its cached responses.
     *
     * @throws InvalidArgumentException When a segment, the action, the throttle, the cache time or a watched handle is not usable, or a sunset is set on an endpoint that is not deprecated.
     */
    public function __construct(
        public string $key,
        public string $version,
        public string $set,
        string $path,
        public string $action,
        public string $description = '',
        string $method = 'GET',
        public ?int $throttlePerMinute = null,
        public ?int $cacheTtl = null,
        public DateTimeInterface|bool $deprecated = false,
        public ?DateTimeInterface $sunset = null,
        array $watches = [],
    ) {
        // Refuse a key that cannot name a route
        if (trim($key) === '') {
            throw new InvalidArgumentException('A clinical API endpoint needs a non-empty key.');
        }

        // Refuse a version or set that is not one URL segment
        foreach (['version' => $version, 'set' => $set] as $name => $segment) {
            if (preg_match('/^[A-Za-z0-9._-]+$/', $segment) !== 1) {
                throw new InvalidArgumentException("The clinical API endpoint [{$key}] has the {$name} [{$segment}], which is not a single URL segment.");
            }
        }

        // Refuse an action that is not a class the container can build
        if (! class_exists($action)) {
            throw new InvalidArgumentException("The clinical API endpoint [{$key}] names the action [{$action}], which is not a class.");
        }

        // Refuse a throttle below one request or a negative cache time
        if ($throttlePerMinute !== null && $throttlePerMinute < 1) {
            throw new InvalidArgumentException("The clinical API endpoint [{$key}] has the throttle [{$throttlePerMinute}]; it must be at least 1 request a minute.");
        }

        if ($cacheTtl !== null && $cacheTtl < 0) {
            throw new InvalidArgumentException("The clinical API endpoint [{$key}] has the cache time [{$cacheTtl}]; it must be 0 or more seconds.");
        }

        // Refuse a sunset on an endpoint that is not deprecated
        if ($sunset instanceof DateTimeInterface && $deprecated === false) {
            throw new InvalidArgumentException("The clinical API endpoint [{$key}] has a sunset date but is not deprecated; deprecate it too.");
        }

        // Refuse a watched collection that is not a handle by Statamic's own rule, and keep each handle once
        $handles = [];
        foreach ($watches as $handle) {
            if (! \is_string($handle) || preg_match('/^[a-zA-Z][a-zA-Z0-9]*(?:_?[a-zA-Z0-9])*$/', $handle) !== 1) {
                $named = \is_string($handle) ? $handle : get_debug_type($handle);

                throw new InvalidArgumentException("The clinical API endpoint [{$key}] watches [{$named}], which is not a collection handle.");
            }

            // A handle starts with a letter, so it is never a numeric string and a loose comparison matches exactly
            // the handles a strict one does: the strict flag's mutant is equivalent
            // @pest-mutate-ignore: TrueToFalse
            if (! \in_array($handle, $handles, true)) {
                $handles[] = $handle;
            }
        }

        // Normalize the method, the path and the watched collections
        $this->method = strtoupper($method);
        $this->path = trim($path, '/');
        $this->watches = $handles;
    }

    /**
     * The URI below the configured prefix: `{version}/{set}` and the path, if any.
     *
     * @return string The URI, without leading or trailing slashes.
     */
    public function uri(): string
    {
        return $this->path === '' ? "{$this->version}/{$this->set}" : "{$this->version}/{$this->set}/{$this->path}";
    }

    /**
     * The method and URI with every route parameter's name blanked, so two
     * definitions Laravel would match alike compare equal.
     *
     * @return string The method, a space and the URI, such as `GET v1/set/items/{}`.
     */
    public function signature(): string
    {
        return $this->method.' '.preg_replace('/\{[^}]*\}/', '{}', $this->uri());
    }

    /**
     * Name the endpoint for an error message: its key, method and URI.
     *
     * @return string The endpoint named, such as `[a.index] GET v1/set/items`.
     */
    public function describe(): string
    {
        return "[{$this->key}] {$this->method} {$this->uri()}";
    }
}
