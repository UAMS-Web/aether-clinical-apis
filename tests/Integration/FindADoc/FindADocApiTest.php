<?php

declare(strict_types=1);

use Carbon\Carbon;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocEndpoints;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocProviderRepository;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderIndexEndpoint;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderPayloadTransformer;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderShowEndpoint;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;

covers(
    ServiceProvider::class,
    FindADocEndpoints::class,
    FindADocProviderRepository::class,
    ProviderPayloadTransformer::class,
    ProviderIndexEndpoint::class,
    ProviderShowEndpoint::class,
);

/**
 * The Find-a-Doc read API (UAMS-Web/uams-statamic-archive#1043): the versioned, read-only provider
 * endpoints the UAMS Health app consumes.
 *
 * The payload must stay byte-identical to the site's, so the response body is compared with a
 * golden fixture in `tests/Fixtures/FindADoc/`. The two load-bearing guarantees are that only
 * eligible, searchable providers are exposed and that the payload is an allow-list, so no
 * `people` private field leaks.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/FindADocApiTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
});

afterEach(function (): void {
    fadApiTearDown();
});

it('lists only eligible, searchable providers, versioned', function (): void {
    fadApiCast();

    $response = $this->getJson('/api/v1/find-a-doc/providers')->assertOk();

    expect($response->json('version'))->toBe('v1')
        ->and(collect(mustBeArray($response->json('data'), 'data'))->pluck('id')->all())->toBe(['prov-mccoy']);
});

it('serves the index and show payloads byte for byte as the golden fixtures', function (): void {
    fadApiCast();
    $fixtures = dirname(__DIR__, 2).'/Fixtures/FindADoc';

    expect(fadApiBody($this, '/api/v1/find-a-doc/providers'))->toBe(trim((string) file_get_contents($fixtures.'/index.json')))
        ->and(fadApiBody($this, '/api/v1/find-a-doc/providers/prov-mccoy'))->toBe(trim((string) file_get_contents($fixtures.'/show.json')));
});

it('emits exactly the allow-listed keys, the public NPI and gender, and none of the private fields', function (): void {
    fadApiCast();

    $body = fadApiBody($this, '/api/v1/find-a-doc/providers');
    $data = mustBeArray(json_decode($body, true, flags: JSON_THROW_ON_ERROR), 'the body');
    $provider = mustBeArray(mustBeArray($data['data'] ?? null, 'data')[0] ?? null, 'the first provider');

    expect(array_keys($provider))->toBe([
        'id', 'slug', 'url', 'name', 'credentials', 'clinical_title',
        'specialties', 'service_line', 'pronouns', 'gender', 'npi', 'languages', 'patient_types', 'appointments',
        'portal', 'is_resident', 'portrait', 'biography', 'clinical_focus', 'media', 'education', 'boards',
        'associations', 'academic', 'research', 'locations', 'expertise', 'conditions', 'treatments', 'regions',
    ])
        ->and($provider['npi'])->toBe('1234567890')
        ->and($provider['gender'])->toBe('Male')
        ->and(array_keys(mustBeArray($provider['name'], 'name')))->toBe(['full', 'full_with_credentials', 'short_with_prefix', 'prefix'])
        ->and(array_keys(mustBeArray($provider['appointments'], 'appointments')))->toBe(['accepting_new_patients', 'referral_required', 'eligible', 'second_opinion', 'primary_care'])
        ->and(array_keys(mustBeArray($provider['portrait'], 'portrait')))->toBe(['headshot', 'wide'])
        ->and($provider)->not->toHaveKeys(['epic_ser_id', 'uams_workday_id', 'email', 'telephone', 'fax']);

    foreach (['EPIC-42', 'WD-7', 'mccoy@uams.edu', '501-555-0100'] as $private) {
        expect($body)->not->toContain($private);
    }
});

it('serves one eligible provider by id with the same payload as the index', function (): void {
    fadApiCast();

    $index = mustBeArray($this->getJson('/api/v1/find-a-doc/providers')->json('data'), 'data');
    $show = $this->getJson('/api/v1/find-a-doc/providers/prov-mccoy')->assertOk();

    expect($show->json('version'))->toBe('v1')
        ->and($show->json('data'))->toBe($index[0])
        ->and($show->json('data.name.full'))->toBe('Leonard McCoy');
});

it('404s show for an ineligible, a not searchable, an unpublished, a non-person and an unknown provider', function (): void {
    fadApiCast();
    $draft = fadApiPerson('prov-draft', 'draft-person', 'Draft', 'Person');
    $draft->published(false);
    $draft->saveQuietly();

    foreach (['prov-chekov', 'prov-sulu', 'prov-draft', 'spec-cardiology', 'loc-published', 'does-not-exist'] as $id) {
        $this->getJson('/api/v1/find-a-doc/providers/'.$id)->assertNotFound();
    }
});

it('leaves an unpublished person out of the list', function (): void {
    fadApiCast();
    $draft = fadApiPerson('prov-draft', 'draft-person', 'Draft', 'Person');
    $draft->published(false);
    $draft->saveQuietly();

    expect(app(FindADocProviderRepository::class)->eligibleProviders()->map(fn (EntryInstance $e) => $e->id())->all())
        ->toBe(['prov-mccoy']);
});

it('leaves an "Editors Only" person out of the list and 404s their show', function (): void {
    fadApiCast();
    fadApiPerson('prov-uhura', 'nyota-uhura', 'Nyota', 'Uhura', ['editors_only' => true]);

    expect(app(FindADocProviderRepository::class)->eligibleProviders()->map(fn (EntryInstance $e) => $e->id())->all())
        ->toBe(['prov-mccoy']);

    $this->getJson('/api/v1/find-a-doc/providers/prov-uhura')->assertNotFound();
});

it('exposes only people, however eligible an entry of another collection looks', function (): void {
    fadApiCast();

    // An entry of another collection that carries every field that makes a person eligible
    $impostor = new EntryInstance;
    $impostor->collection('clinical_specializations');
    $impostor->locale('default');
    $impostor->id('prov-impostor');
    $impostor->slug('impostor');
    $impostor->published(true);
    $impostor->data([...fadApiBaseFields(), 'title' => 'Impostor', 'credentials' => ['md']]);
    $impostor->saveQuietly();

    $ids = app(FindADocProviderRepository::class)->eligibleProviders()->map(fn (EntryInstance $e) => $e->id())->all();

    expect($ids)->toBe(['prov-mccoy'])
        ->and(app(FindADocProviderRepository::class)->findEligible('prov-impostor'))->toBeNull();
    $this->getJson('/api/v1/find-a-doc/providers/prov-impostor')->assertNotFound();
});

it('leaves out a published person whose date has not come, in a collection that keeps future entries private', function (): void {
    $people = CollectionFacade::make('people');
    $people->title('People');
    $people->dated(true);
    $people->futureDateBehavior('private');
    $people->save();

    $scheduled = fadApiPerson('prov-scheduled', 'scheduled-person', 'Scheduled', 'Person');
    $scheduled->date(Carbon::tomorrow());
    $scheduled->saveQuietly();

    $current = fadApiPerson('prov-current', 'current-person', 'Current', 'Person');
    $current->date(Carbon::yesterday());
    $current->saveQuietly();

    expect($scheduled->published())->toBeTrue()
        ->and($scheduled->status())->toBe('scheduled')
        ->and(app(FindADocProviderRepository::class)->eligibleProviders()->map(fn (EntryInstance $e) => $e->id())->all())->toBe(['prov-current']);
});

it('404s show for a published person whose date has not come or has passed, in a collection that keeps those entries private', function (string $behavior, string $id, string $status): void {
    $people = CollectionFacade::make('people');
    $people->title('People');
    $people->dated(true);
    $people->futureDateBehavior('private');
    $people->pastDateBehavior('private');
    $people->save();

    $person = fadApiPerson($id, $id, 'Dated', 'Person');
    $person->date($behavior === 'future' ? Carbon::tomorrow() : Carbon::yesterday());
    $person->saveQuietly();

    expect($person->published())->toBeTrue()
        ->and($person->status())->toBe($status)
        ->and(app(FindADocProviderRepository::class)->findEligible($id))->toBeNull();
    $this->getJson('/api/v1/find-a-doc/providers/'.$id)->assertNotFound();
})->with([
    'scheduled' => ['future', 'prov-scheduled', 'scheduled'],
    'expired' => ['past', 'prov-expired', 'expired'],
]);

it('answers an empty index and a 404 show when the host has no people collection', function (): void {
    CollectionFacade::find('people')?->delete();

    expect(CollectionFacade::find('people'))->toBeNull()
        ->and($this->getJson('/api/v1/find-a-doc/providers')->assertOk()->json())->toBe(['version' => 'v1', 'data' => []]);
    $this->getJson('/api/v1/find-a-doc/providers/prov-mccoy')->assertNotFound();
});

it('lists each eligible person once', function (): void {
    fadApiCast();
    fadApiPerson('prov-kirk', 'james-kirk', 'James', 'Kirk');

    $ids = app(FindADocProviderRepository::class)->eligibleProviders()->map(fn (EntryInstance $e) => $e->id())->all();

    expect($ids)->toEqualCanonicalizing(['prov-kirk', 'prov-mccoy']);
});

it('keeps `specialties` as the slugs in stored order, dropping an id that is not a specialization', function (): void {
    $other = new EntryInstance;
    $other->collection('people');
    $other->id('prov-other');
    $other->slug('christine-chapel');
    $other->published(true);
    $other->data(['title' => 'Christine Chapel']);
    $other->saveQuietly();

    fadApiPerson('prov-scott', 'montgomery-scott', 'Montgomery', 'Scott', [
        'clinical_specializations' => [
            fadApiSpecialization('thoracic-surgeon', 'Thoracic Surgeon'),
            'cardiology',
            'prov-other',
            fadApiSpecialization('congenital-heart-surgeon', 'Congenital Heart Surgeon'),
        ],
    ]);

    $body = fadApiBody($this, '/api/v1/find-a-doc/providers/prov-scott');

    expect($body)->toContain('"specialties":["thoracic-surgeon","congenital-heart-surgeon"]');
});

it('emits null for an empty text and a false for a missing flag', function (): void {
    fadApiPerson('prov-bare', 'bare-person', 'Bare', 'Person', ['service_line' => '']);

    $payload = mustBeArray($this->getJson('/api/v1/find-a-doc/providers/prov-bare')->assertOk()->json('data'), 'data');

    expect($payload['credentials'])->toBe(['md'])
        ->and($payload['clinical_title'])->toBeNull()
        ->and($payload['service_line'])->toBe([])
        ->and($payload['pronouns'])->toBeNull()
        ->and($payload['specialties'])->toBe([])
        ->and($payload['appointments'])->toBe(['accepting_new_patients' => false, 'referral_required' => false, 'eligible' => false, 'second_opinion' => false, 'primary_care' => false])
        ->and($payload['portrait'])->toBe(['headshot' => null, 'wide' => null]);
});

it('emits null for a name, a pronoun and a portrait that are empty or not text, and drops empty and non-text list items', function (): void {
    fadApiPerson('prov-blank', 'blank-person', 'Blank', 'Person', [
        'title' => '',
        'person_name' => [
            'first_name' => ['text' => '', 'phonetic_text' => ''],
            'no_middle_name' => true,
            'no_nickname' => true,
            'last_name' => ['text' => '', 'phonetic_text' => ''],
            'no_generational_suffix' => true,
            'display_format' => null,
        ],
        'pronouns' => '',
        'portrait' => 5,
        'portrait_wide' => '',
        'service_line' => ['heart', '', 5, null, ['nested']],
    ]);

    $payload = mustBeArray($this->getJson('/api/v1/find-a-doc/providers/prov-blank')->assertOk()->json('data'), 'data');

    expect($payload['pronouns'])->toBeNull()
        ->and($payload['portrait'])->toBe(['headshot' => null, 'wide' => null])
        ->and($payload['service_line'])->toBe(['heart'])
        ->and(mustBeArray($payload['name'], 'name')['full'])->toBeNull();
});

it('drops a specialization with no usable slug', function (): void {
    $noSlug = new EntryInstance;
    $noSlug->collection('clinical_specializations');
    $noSlug->locale('default');
    $noSlug->id('spec-no-slug');
    $noSlug->published(true);
    $noSlug->data(['title' => 'No Slug']);
    $noSlug->saveQuietly();

    fadApiPerson('prov-spec', 'spec-person', 'Spec', 'Person', ['clinical_specializations' => ['spec-no-slug']]);

    expect($this->getJson('/api/v1/find-a-doc/providers/prov-spec')->assertOk()->json('data.specialties'))->toBe([]);
});

it('coerces a stored boolean string to a strict bool and a single string to a list', function (): void {
    fadApiPerson('prov-str', 'string-person', 'String', 'Person', ['accepting_patients_query' => 'true', 'referral_required' => '1', 'service_line' => 'heart']);

    $payload = mustBeArray($this->getJson('/api/v1/find-a-doc/providers/prov-str')->assertOk()->json('data'), 'data');

    expect($payload['appointments'])->toBe(['accepting_new_patients' => true, 'referral_required' => true, 'eligible' => false, 'second_opinion' => false, 'primary_care' => false])
        ->and($payload['service_line'])->toBe(['heart']);
});
