<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc;

use Statamic\Entries\Entry;

/**
 * `GET /api/{version}/find-a-doc/providers`: every exposable provider.
 *
 * Returns the data only; the registry wraps it as `{"version", "data"}` and
 * caches it for `find_a_doc_api.index_cache_ttl` seconds.
 */
final class ProviderIndexEndpoint
{
    /**
     * Hold the provider repository and the payload transformer.
     *
     * @param  FindADocProviderRepository  $repository  Finds the exposable providers.
     * @param  ProviderPayloadTransformer  $transformer  Builds each provider's payload.
     */
    public function __construct(
        private readonly FindADocProviderRepository $repository,
        private readonly ProviderPayloadTransformer $transformer,
    ) {}

    /**
     * The payload of every exposable provider.
     *
     * @return array<int, array<string, mixed>> The providers, in the repository's order.
     */
    public function __invoke(): array
    {
        return $this->repository->eligibleProviders()
            ->map(fn (Entry $person): array => $this->transformer->toArray($person))
            ->all();
    }
}
