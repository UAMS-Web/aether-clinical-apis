<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc;

use Illuminate\Http\JsonResponse;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointResponse;

/**
 * `GET /api/{version}/find-a-doc/providers/{provider}`: one provider by entry id.
 *
 * Answers 404 for any id that is not an exposable provider (missing, not a
 * person, ineligible, or not searchable), so the endpoint can never disclose a
 * provider the public directory itself would hide. The payload is the same
 * allow-listed shape as the index.
 */
final class ProviderShowEndpoint
{
    /**
     * The message of the 404, unchanged from the endpoint `uams-web/aether-clinical` served.
     */
    public const string NOT_FOUND = 'Provider not found or not available.';

    /**
     * Hold the provider repository and the payload transformer.
     *
     * @param  FindADocProviderRepository  $repository  Finds the exposable provider.
     * @param  ProviderPayloadTransformer  $transformer  Builds its payload.
     */
    public function __construct(
        private readonly FindADocProviderRepository $repository,
        private readonly ProviderPayloadTransformer $transformer,
    ) {}

    /**
     * The provider's payload, or a 404 when the id is not an exposable provider.
     *
     * @param  string  $provider  The `{provider}` route parameter: an entry id.
     * @return array<string, mixed>|JsonResponse The payload, or the 404.
     */
    public function __invoke(string $provider): array|JsonResponse
    {
        $person = $this->repository->findEligible($provider);

        return $person instanceof Entry
            ? $this->transformer->toArray($person)
            : EndpointResponse::notFound(self::NOT_FOUND);
    }
}
