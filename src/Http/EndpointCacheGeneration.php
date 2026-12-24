<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http;

use Illuminate\Contracts\Cache\Repository as Cache;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * Each endpoint's cache generation: a token that is part of every cache key
 * the endpoint's responses are kept under.
 *
 * Clearing an endpoint's cache replaces its token, so every response cached
 * before is no longer read and lapses at its own cache time. This needs
 * nothing from the store beyond `get` and `forever`, so it works with every
 * Laravel cache store, the file and database stores included, which cannot tag.
 */
final class EndpointCacheGeneration
{
    /**
     * Hold the cache the tokens and the responses are kept in.
     *
     * @param  Cache  $cache  The application's default cache store.
     */
    public function __construct(private readonly Cache $cache) {}

    /**
     * The endpoint's current token, made and kept the first time it is asked for.
     *
     * A token the store lost, by eviction or a flush, is replaced by a new one
     * rather than by an earlier value, so losing it can only clear the
     * endpoint's cached responses, never bring an older one back.
     *
     * @param  EndpointDefinition  $definition  The endpoint.
     * @return string The token, 32 hexadecimal characters.
     */
    public function current(EndpointDefinition $definition): string
    {
        $token = $this->cache->get(self::keyFor($definition));
        if (\is_string($token) && $token !== '') {
            return $token;
        }

        return $this->clear($definition);
    }

    /**
     * Clear the endpoint's cached responses by giving it a new token.
     *
     * The token is random rather than counted, so no token is ever given twice.
     *
     * @param  EndpointDefinition  $definition  The endpoint.
     * @return string The new token.
     */
    public function clear(EndpointDefinition $definition): string
    {
        $token = bin2hex(random_bytes(16));
        $this->cache->forever(self::keyFor($definition), $token);

        return $token;
    }

    /**
     * The key the endpoint's token is kept under.
     *
     * @param  EndpointDefinition  $definition  The endpoint.
     * @return string The key, such as `clinical_apis:generation:find-a-doc.providers.index`.
     */
    public static function keyFor(EndpointDefinition $definition): string
    {
        return "clinical_apis:generation:{$definition->key}";
    }
}
