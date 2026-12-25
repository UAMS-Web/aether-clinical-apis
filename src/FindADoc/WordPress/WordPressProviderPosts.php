<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocEndpoints;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocProviderRepository;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheKey;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheRoot;

/**
 * Every exposable provider's WordPress post object, newest first, as both
 * WordPress-shaped endpoints read them.
 *
 * The list is built once and kept for `find_a_doc_api.index_cache_ttl` seconds
 * under the index endpoint's cache key, so a page or a single post does not
 * rebuild every provider, and clearing the index endpoint's cache (a watched
 * entry saved, or the cache-clear command) makes the next request rebuild it.
 */
final class WordPressProviderPosts
{
    /**
     * Hold what finds the providers, builds their posts and keeps the list.
     *
     * @param  FindADocProviderRepository  $repository  Finds the exposable providers.
     * @param  WordPressProviderPost  $posts  Builds a provider's post object.
     * @param  ClinicalApiRegistry  $registry  Finds the index endpoint the list is kept under.
     * @param  Cache  $cache  The store `EndpointCacheStore` names.
     * @param  EndpointCacheGeneration  $generation  The index endpoint's cache generation.
     * @param  Config  $config  Gives the time to keep the list.
     */
    public function __construct(
        private readonly FindADocProviderRepository $repository,
        private readonly WordPressProviderPost $posts,
        private readonly ClinicalApiRegistry $registry,
        private readonly Cache $cache,
        private readonly EndpointCacheGeneration $generation,
        private readonly Config $config,
        private readonly EndpointCacheRoot $root,
    ) {}

    /**
     * Every exposable provider's post object, the newest first, as WordPress orders them.
     *
     * @return list<array<string, mixed>> The post objects.
     */
    public function all(): array
    {
        $ttl = FindADocEndpoints::indexCacheTtl($this->config);
        $definition = $this->registry->find(WordPressProviderEndpoints::INDEX);
        // A time of 0 keeps nothing: the store forgets a value put for 0 seconds
        if (! $definition instanceof EndpointDefinition) {
            return $this->build();
        }

        // The index endpoint caches nothing itself, so no key of its own can match this one; the
        // parameter keeps the key apart should the index ever cache its responses
        // @pest-mutate-ignore: RemoveArrayItem
        $key = EndpointCacheKey::for($definition, ['posts' => 'all'], $this->generation->current($definition), $this->root->current());

        /** @var list<array<string, mixed>> */
        return $this->cache->remember(
            $key,
            $ttl,
            fn (): array => $this->build(),
        );
    }

    /**
     * Build every exposable provider's post object, sorted by date, newest first, then by id.
     *
     * @return list<array<string, mixed>> The post objects.
     */
    private function build(): array
    {
        $posts = $this->repository->eligibleProviders()
            ->map(fn (Entry $person): array => $this->posts->toArray($person))
            ->all();

        usort($posts, fn (array $a, array $b): int => [$b['date_gmt'], $b['id']] <=> [$a['date_gmt'], $a['id']]);

        return $posts;
    }
}
