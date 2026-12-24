<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Statamic\Entries\Collection as EntryCollection;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocProviderRepository;

covers(FindADocProviderRepository::class);

/**
 * A provider localized to several sites is one record of the index, under the
 * origin entry's id, which the show answers.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/LocalizedProviderTest.php
 */
beforeEach(function (): void {
    config()->set('statamic.editions.pro', true);
    Site::setSites([
        'default' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'es' => ['name' => 'Spanish', 'url' => '/es/', 'locale' => 'es_US'],
    ]);
    fadApiSetUp();
    $people = CollectionFacade::find('people');
    if (! $people instanceof EntryCollection) {
        throw new RuntimeException('The people collection was not made.');
    }

    $people->sites(['default', 'es']);
    $people->save();
});

afterEach(function (): void {
    fadApiTearDown();
});

/**
 * Save a localization of a person to the Spanish site, holding its own copy of the origin's fields.
 *
 * Eligibility reads each field with `get()`, which does not fall back to the origin, so only a
 * localization holding the fields itself (as an imported or copied one does) can be listed at all.
 *
 * @param  array<string, mixed>  $fields  Fields that differ from the origin's.
 */
function fadApiLocalize(EntryInstance $origin, bool $published = true, array $fields = []): EntryInstance
{
    $localization = $origin->makeLocalization('es');
    if (! $localization instanceof EntryInstance) {
        throw new RuntimeException('Statamic made no localization.');
    }

    $data = $origin->data();
    if (! $data instanceof Collection) {
        throw new RuntimeException('The origin holds no data.');
    }

    $localization->published($published);
    $localization->data([...$data->all(), ...$fields]);
    $localization->saveQuietly();

    return $localization;
}

/**
 * The ids the index answers.
 *
 * @return list<mixed> The ids, in the index's order.
 */
function fadApiIndexIds(): array
{
    $data = test()->getJson('/api/v1/find-a-doc/providers')->assertOk()->json('data');

    return array_column(is_array($data) ? $data : [], 'id');
}

it("lists a provider localized to a second site once, under the origin entry's id, which the show answers", function (): void {
    $origin = fadApiPerson('p1', 'jane-doe', 'Jane', 'Doe');
    $localization = fadApiLocalize($origin);
    fadApiPerson('p2', 'john-roe', 'John', 'Roe');

    expect($localization->id())->not->toBe('p1')
        ->and(fadApiIndexIds())->toEqualCanonicalizing(['p1', 'p2']);

    $this->getJson('/api/v1/find-a-doc/providers/p1')->assertOk()->assertJsonPath('data.id', 'p1');
});

it('lists the localization when only it is exposable, under its own id, which the show answers', function (): void {
    $origin = fadApiPerson('p1', 'jane-doe', 'Jane', 'Doe', ['editors_only' => true]);
    $localization = fadApiLocalize($origin, fields: ['editors_only' => false]);

    expect(fadApiIndexIds())->toBe([$localization->id()]);

    $this->getJson('/api/v1/find-a-doc/providers/'.mustBeString($localization->id(), 'the localization id'))->assertOk();
});

it('lists the origin, not the localization, when the localization comes first in the store', function (): void {
    // Copy a person's fields from a draft, then save the localization before the origin it names exists
    $draft = fadApiPerson('draft', 'jane-doe', 'Jane', 'Doe');
    $fields = $draft->data();
    $draft->deleteQuietly();
    if (! $fields instanceof Collection) {
        throw new RuntimeException('The draft holds no data.');
    }

    $localization = new EntryInstance;
    $localization->collection('people');
    $localization->locale('es');
    $localization->origin('p1');
    $localization->slug('jane-doe');
    $localization->published(true);
    $localization->data($fields->all());
    $localization->saveQuietly();
    fadApiPerson('p1', 'jane-doe', 'Jane', 'Doe');

    // The order the index reads the people in, as the repository queries them
    /** @var EntryQueryBuilder $query */
    $query = Entry::query();
    $query->where('collection', 'people');
    /** @var Collection<int, EntryInstance> $people */
    $people = $query->get();
    $stored = $people->map(fn (EntryInstance $entry): mixed => $entry->id())->all();

    expect($stored)->toBe([$localization->id(), 'p1'])
        ->and(fadApiIndexIds())->toBe(['p1']);
});
