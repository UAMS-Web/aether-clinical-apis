<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc;

use Illuminate\Support\Collection;
use Statamic\Entries\Collection as EntryCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ProviderLayerListingComputedValues;
use UAMSWeb\Aether\People\ComputedFields\ProviderPeople\ProviderPeopleListingComputedValues;
use UAMSWeb\Aether\People\Support\PeopleCollection;

/**
 * Resolves the `people` entries exposable through the Find-a-Doc read API (UAMS-Web/uams-statamic-archive#1043).
 *
 * A "provider" in the API is a `people` entry eligible for a clinical-provider
 * profile (UAMS-Web/uams-statamic-archive#919) AND currently searchable - the exact predicate the public
 * directory and the FaD block apply
 * ({@see ProviderLayerListingComputedValues}). Enforcing both here is the API's
 * security boundary: an ineligible person, a separated/hidden provider, or an
 * unpublished entry is never returned, so a caller cannot reach a provider the
 * site itself would not list.
 */
final class FindADocProviderRepository
{
    /**
     * The collection that backs provider profiles.
     */
    private static function peopleCollection(): string
    {
        return PeopleCollection::handle();
    }

    /**
     * @param  ProviderLayerListingComputedValues  $layer  Provides the clinical eligibility predicate.
     * @param  ProviderPeopleListingComputedValues  $people  Provides the searchable predicate.
     */
    public function __construct(
        private readonly ProviderLayerListingComputedValues $layer,
        private readonly ProviderPeopleListingComputedValues $people
    ) {}

    /**
     * Every published `people` entry that is provider-eligible and searchable.
     *
     * @return Collection<int, Entry> The exposable providers
     */
    public function eligibleProviders(): Collection
    {
        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        // Leave the status to `isExposable()`, which the show applies too: Statamic's status query
        // fails when the collection does not exist, so a host without one would answer 500
        $query->where('collection', self::peopleCollection());

        /** @var Collection<int, Entry> $people */
        $people = $query->get();

        // A provider localized to several sites is one contract record, but each localization is an entry
        // with an id of its own, so group them by the entry they localize and keep one of each group
        return $people
            ->filter(fn (Entry $person): bool => $this->isExposable($person))
            ->groupBy(fn (Entry $person): string => self::rootId($person))
            ->map(fn (Collection $localizations, string $rootId): Entry => self::representative($localizations, $rootId))
            ->values();
    }

    /**
     * The id of the entry a person's entry localizes, or its own id when it localizes none.
     *
     * @param  Entry  $person  A `people` entry.
     * @return string The origin's id.
     */
    private static function rootId(Entry $person): string
    {
        // An entry's root is itself or another entry, and every saved entry has an id
        /** @var Entry $root */
        $root = $person->root();

        /** @var string */
        return $root->id();
    }

    /**
     * The entry the index answers for one provider: the origin when it is exposable, so the `id`
     * listed is the origin's, or else the first exposable localization.
     *
     * @param  Collection<int, Entry>  $localizations  The provider's exposable entries, the origin's among them if it is exposable.
     * @param  string  $rootId  The origin's id.
     * @return Entry The entry to answer.
     */
    private static function representative(Collection $localizations, string $rootId): Entry
    {
        return $localizations->first(fn (Entry $person): bool => $person->id() === $rootId) ?? $localizations->firstOrFail();
    }

    /**
     * A single exposable provider by entry id, or null when it does not exist,
     * is not a person, or fails the eligibility / searchable gate.
     */
    public function findEligible(string $id): ?Entry
    {
        $entry = EntryFacade::find($id);

        if (! $entry instanceof Entry) {
            return null;
        }

        /** @var ?EntryCollection $collection */
        $collection = $entry->collection();

        if ($collection === null || $collection->handle() !== self::peopleCollection()) {
            return null;
        }

        return $this->isExposable($entry) ? $entry : null;
    }

    /**
     * Whether the person is published and live, not "Editors Only", provider-eligible, and searchable.
     *
     * Live means the status the index queries, so a published entry whose date
     * keeps it private (scheduled or expired) is left out of the show as well.
     */
    private function isExposable(Entry $person): bool
    {
        return $person->status() === 'published'
            && $person->value('editors_only') !== true
            && $this->layer->computeClinicalProviderProfileEligibleQuery($person)
            && $this->people->computeSearchable($person);
    }
}
