<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Feature\Support;

use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * The published practice location an eligible test provider needs.
 *
 * The clinical provider eligibility rules require at least one published
 * `clinical_locations` entry on the person. Call this from a test running on
 * {@see HostStacheTestCase}: it saves entries.
 *
 * Adapted from `Tests\Support\ClinicalProviderFixtures` in `UAMS-Web/uams-statamic`
 * (#54). Loaded with `require_once`, like the base class.
 */
final class ProviderLocationFixtures
{
    /**
     * Slug of the shared published location.
     */
    public const string PUBLISHED_LOCATION_SLUG = 'eligibility-published-location';

    /**
     * ID of a published `clinical_locations` entry, creating it and its
     * collection when absent. Repeat calls within one test return the same id.
     */
    public static function publishedLocationId(): string
    {
        if (Collection::find('clinical_locations') === null) {
            $collection = Collection::make('clinical_locations');
            $collection->title('Clinical Locations');
            $collection->save();
        }

        /** @var EntryQueryBuilder $query */
        $query = EntryFacade::query();
        $query->where('collection', 'clinical_locations');
        $query->where('slug', self::PUBLISHED_LOCATION_SLUG);

        $existing = $query->first();

        if ($existing instanceof Entry) {
            return (string) $existing->id();
        }

        /** @var Entry $location */
        $location = EntryFacade::make();
        $location->collection('clinical_locations');
        $location->slug(self::PUBLISHED_LOCATION_SLUG);
        $location->published(true);
        $location->data(['title' => 'Eligibility Published Location']);
        $location->saveQuietly();

        return (string) $location->id();
    }
}
