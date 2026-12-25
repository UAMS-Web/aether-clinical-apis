<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\ClinicalApis\Tests\Feature\Support\HostStacheTestCase;
use UAMSWeb\Aether\ClinicalApis\Tests\Feature\Support\ProviderLocationFixtures;

use function Pest\Laravel\getJson;

// A host does not autoload this package's `autoload-dev`, so the support files load by path.
require_once __DIR__.'/../Support/HostStacheTestCase.php';
require_once __DIR__.'/../Support/ProviderLocationFixtures.php';
require_once __DIR__.'/../../Support/TypeNarrowing.php';

/**
 * Coverage for the Find-a-Doc read API (UAMS-Web/uams-statamic-archive#1043): the versioned, read-only provider
 * endpoints that mirror the WordPress `provider_meta` payload for the "UAMS
 * Health" app.
 *
 * The two load-bearing guarantees are asserted here against real, isolated-Stache
 * `people` fixtures (the Star-Trek cast encodes the eligibility cases):
 *   1. Only eligible + searchable providers are exposed: an ineligible (resident)
 *      or a not-searchable (actively separated) person is absent from the index
 *      and 404s on show, so the API can't reach a provider the site would hide.
 *   2. The payload is an allow-list: a private field set on the entry (`email`,
 *      `telephone`, `epic_ser_id`, `uams_workday_id`) never appears; the public
 *      `npi` and `gender` do (#45).
 *
 * Host-bound: it boots the host application through the host's `Tests\TestCase`, so it runs
 * from the root of any Statamic host that installs this add-on and Pest, as `docs/DEVELOPMENT.md`
 * describes. Everything else it needs ships in `tests/Feature/Support` (#54). Ported from
 * `UAMS-Web/uams-statamic`'s `tests/Feature/Api/V1/FindADoc/ProviderApiTest.php`, which keeps the
 * test of that host's own `content:split-person-names` command.
 *
 * @command vendor/bin/pest vendor/uams-web/aether-clinical-apis/tests/Feature/FindADoc/ProviderApiTest.php
 */
uses(HostStacheTestCase::class);

beforeEach(function (): void {
    // NOT `Cache::flush()`. This suite is Stache-isolated, and a bare flush
    // empties the worker's SHARED store, seeded Stache index included. What
    // rebuilds in its place is starved rather than absent (one entry per
    // collection, cached as authoritative), so every later test in this process
    // ran against a crippled Stache while the band stayed green (UAMS-Web/uams-statamic-archive#1994).
    $this->flushIsolatedCache();
    $people = CollectionFacade::make('people');
    $people->title('People');
    $people->save();

    // A structured collection on `default` since UAMS-Web/uams-statamic-archive#2596; people store its entry ids.
    $specializations = CollectionFacade::make('clinical_specializations');
    $specializations->title('Clinical Specializations');
    $specializations->sites(['default']);
    $specializations->structureContents(['root' => false]);
    $specializations->save();
});

/**
 * Persist a `clinical_specializations` entry and return its id.
 */
function hostFadApiSpecialization(string $slug, string $title): string
{
    /** @var EntryInstance $entry */
    $entry = Entry::make();
    $entry->collection('clinical_specializations');
    $entry->locale('default');
    $entry->slug($slug);
    $entry->published(true);
    $entry->data(['title' => $title]);
    $entry->saveQuietly();

    return mustBeString($entry->id(), 'the specialization id');
}

/**
 * The minimum people field set where every clinical-provider eligibility base
 * rule passes (mirrors config/clinical_provider_profile.php `base`).
 *
 * @return array<string, mixed>
 */
function hostFadApiBaseFields(): array
{
    return [
        'uams_worker_query' => true,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none',
        'clinical_role_query' => true,
        'direct_patient_care_query' => true,
        'clinical_locations' => [ProviderLocationFixtures::publishedLocationId()],
    ];
}

/**
 * Persist a people entry that is eligible by default (with a structured name);
 * overrides make it ineligible / not searchable or add payload/PII fields.
 *
 * @param  array<string, mixed>  $fields
 */
function hostFadApiPerson(string $slug, string $first, string $last, array $fields = []): EntryInstance
{
    /** @var EntryInstance $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->slug($slug);
    $entry->published(true);
    $entry->data([
        ...hostFadApiBaseFields(),
        'title' => $first.' '.$last,
        'credentials' => ['md'],
        'person_name' => [
            'first_name' => ['text' => $first, 'phonetic_text' => ''],
            'no_middle_name' => true,
            'middle_name' => ['text' => '', 'phonetic_text' => ''],
            'no_nickname' => true,
            'nickname' => ['text' => '', 'phonetic_text' => ''],
            'last_name' => ['text' => $last, 'phonetic_text' => ''],
            'no_generational_suffix' => true,
            'generational_suffix' => null,
            'display_format' => null,
        ],
        ...$fields,
    ]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * Whether this add-on, rather than another, answers the provider index route.
 *
 * `uams-web/aether-clinical` up to v0.18.0 registers its own controllers on
 * the same `/api/v1/find-a-doc/providers` paths, and they win, so in a host
 * that installs it every route test here exercises that add-on's payload, not
 * this one's. Removing them is UAMS-Web/aether-clinical#307. The allow-list
 * test, whose keys only this add-on serves, is skipped while that holds.
 */
function hostFadApiAddonServesProviders(): bool
{
    $route = app('router')->getRoutes()->match(request()->create('/api/v1/find-a-doc/providers'));

    return str_starts_with((string) $route->getActionName(), 'UAMSWeb\\Aether\\ClinicalApis\\');
}

/**
 * Build the standard cast: an eligible provider carrying PII + clinical fields, an
 * ineligible resident, and an actively-separated (not searchable) provider.
 *
 * @return array{mccoy: EntryInstance, chekov: EntryInstance, sulu: EntryInstance}
 */
function hostFadApiCast(): array
{
    $mccoy = hostFadApiPerson('leonard-mccoy', 'Leonard', 'McCoy', [
        'clinical_specializations' => [hostFadApiSpecialization('cardiology', 'Cardiology')],
        'service_line' => ['heart'],
        'pronouns' => 'he-him',
        'accepting_patients_query' => true,
        'referral_required' => false,
        'portrait' => 'portraits/mccoy-3x4.jpg',
        'portrait_wide' => 'portraits/mccoy-16x9.jpg',
        // PII that must never leave the API:
        'npi' => '1234567890',
        'epic_ser_id' => 'EPIC-42',
        'uams_workday_id' => ['workday_universal_id' => 'WD-7'],
        'email' => 'mccoy@uams.edu',
        'telephone' => '501-555-0100',
        'gender' => 'Male',
    ]);

    $chekov = hostFadApiPerson('pavel-chekov', 'Pavel', 'Chekov', ['trainee_type' => 'resident']);

    $sulu = hostFadApiPerson('hikaru-sulu', 'Hikaru', 'Sulu', [
        'clinical_separated_query' => true,
        'separated_start_date' => Carbon::yesterday()->toDateString(),
        'separated_end_date' => Carbon::tomorrow()->toDateString(),
    ]);

    return ['mccoy' => $mccoy, 'chekov' => $chekov, 'sulu' => $sulu];
}

it('lists only eligible, searchable providers, versioned', function (): void {
    ['mccoy' => $mccoy, 'chekov' => $chekov, 'sulu' => $sulu] = hostFadApiCast();

    $response = getJson('/api/v1/find-a-doc/providers');

    $response->assertOk();
    $response->assertJsonPath('version', 'v1');

    /** @var array<int, array<string, mixed>> $providerData */
    $providerData = $response->json('data');
    $ids = collect($providerData)->pluck('id')->all();

    expect($ids)
        ->toContain($mccoy->id())
        ->and($ids)->not->toContain($chekov->id())   // ineligible (resident)
        ->and($ids)->not->toContain($sulu->id());    // eligible but not searchable (separated)
});

it('never exposes people PII in the provider payload', function (): void {
    hostFadApiCast();

    $response = getJson('/api/v1/find-a-doc/providers');
    $response->assertOk();

    // No PII value survives anywhere in the serialized body.
    $body = (string) $response->getContent();
    expect($body)
        ->not->toContain('EPIC-42')                     // epic_ser_id
        ->and($body)->not->toContain('WD-7')            // uams_workday_id
        ->and($body)->not->toContain('mccoy@uams.edu')  // email
        ->and($body)->not->toContain('501-555-0100');   // telephone

    // The payload is a strict allow-list: no PII keys, exactly the known keys.
    /** @var array<int, array<string, mixed>> $allowListData */
    $allowListData = $response->json('data');
    /** @var array<string, mixed> $mccoyPayload */
    $mccoyPayload = collect($allowListData)->firstWhere('name.full', 'Leonard McCoy');
    expect($mccoyPayload)->not->toBeNull();
    expect(array_keys($mccoyPayload))->toEqualCanonicalizing([
        'id', 'slug', 'url', 'name', 'credentials', 'clinical_title',
        'specialties', 'service_line', 'pronouns', 'gender', 'npi', 'appointments', 'is_resident', 'portrait',
    ]);
    expect($mccoyPayload)->not->toHaveKeys(['epic_ser_id', 'uams_workday_id', 'email', 'telephone']);
})->skip(
    fn (): bool => ! hostFadApiAddonServesProviders(),
    'Another add-on serves /api/v1/find-a-doc/providers in this host, so the payload is not this add-on\'s (UAMS-Web/aether-clinical#307).',
);

it('emits the provider display fields from the shared computed values', function (): void {
    hostFadApiCast();

    /** @var array<int, array<string, mixed>> $displayData */
    $displayData = getJson('/api/v1/find-a-doc/providers')->json('data');
    /** @var array{name: array<string, mixed>, credentials: mixed, specialties: mixed, appointments: array<string, mixed>, is_resident: mixed, portrait: array<string, mixed>} $mccoy */
    $mccoy = collect($displayData)->firstWhere('name.full', 'Leonard McCoy');

    expect($mccoy['name']['full'])->toBe('Leonard McCoy');
    expect($mccoy['name']['full_with_credentials'])->toContain('McCoy');
    expect($mccoy['credentials'])->toBe(['md']);
    expect($mccoy['specialties'])->toBe(['cardiology']);
    expect($mccoy['appointments']['accepting_new_patients'])->toBeTrue();
    expect($mccoy['appointments']['referral_required'])->toBeFalse();
    expect($mccoy['is_resident'])->toBeFalse();
    expect($mccoy['portrait']['headshot'])->toBe('portraits/mccoy-3x4.jpg');
});

it('keeps `specialties` as the specialization slugs, in stored order, now that the field stores entry ids (#2596)', function (): void {
    // The field stored term slugs before UAMS-Web/uams-statamic-archive#2596 and stores entry ids after it. The API has
    // always emitted the slugs, and the mobile app consumes them, so the payload maps each
    // id back to its entry's slug. An id that resolves to nothing in the collection (a
    // deleted entry, a left-over term slug) is dropped rather than leaked as an id.
    /** @var EntryInstance $other */
    $other = Entry::make();
    $other->collection('people');
    $other->slug('christine-chapel');
    $other->published(true);
    $other->data(['title' => 'Christine Chapel']);
    $other->saveQuietly();

    $scott = hostFadApiPerson('montgomery-scott', 'Montgomery', 'Scott', [
        'clinical_specializations' => [
            hostFadApiSpecialization('thoracic-surgeon', 'Thoracic Surgeon'),
            'cardiology',
            $other->id(),
            hostFadApiSpecialization('congenital-heart-surgeon', 'Congenital Heart Surgeon'),
        ],
    ]);

    // The show endpoint, which is not cached: the index's response is cached under one key
    // for the whole suite, so a provider no other test builds would read a stale listing.
    $response = getJson('/api/v1/find-a-doc/providers/'.mustBeString($scott->id(), 'the provider id'))->assertOk();

    expect($response->json('data.specialties'))->toBe(['thoracic-surgeon', 'congenital-heart-surgeon'])
        // Byte-level: the same JSON a slug-storing field produced for these two.
        ->and(mustBeString($response->getContent(), 'the response body'))->toContain('"specialties":["thoracic-surgeon","congenital-heart-surgeon"]');
});

it('serves a single eligible provider by id', function (): void {
    ['mccoy' => $mccoy] = hostFadApiCast();

    /** @var string $mccoyId */
    $mccoyId = $mccoy->id();
    getJson('/api/v1/find-a-doc/providers/'.$mccoyId)
        ->assertOk()
        ->assertJsonPath('version', 'v1')
        ->assertJsonPath('data.id', $mccoyId)
        ->assertJsonPath('data.name.full', 'Leonard McCoy');
});

it('404s show for an ineligible, a not-searchable, and an unknown provider', function (): void {
    ['chekov' => $chekov, 'sulu' => $sulu] = hostFadApiCast();

    /** @var string $chekovId */
    $chekovId = $chekov->id();
    /** @var string $suluId */
    $suluId = $sulu->id();
    getJson('/api/v1/find-a-doc/providers/'.$chekovId)->assertNotFound(); // resident
    getJson('/api/v1/find-a-doc/providers/'.$suluId)->assertNotFound();   // separated
    getJson('/api/v1/find-a-doc/providers/does-not-exist')->assertNotFound();
});

it('exposes the provider endpoints as read-only (GET only)', function (): void {
    $providerRoutes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_contains($route->uri(), 'find-a-doc/providers'));

    expect($providerRoutes)->not->toBeEmpty();

    $providerRoutes->each(function ($route): void {
        $methods = $route->methods();
        expect($methods)
            ->not->toContain('POST')
            ->and($methods)->not->toContain('PUT')
            ->and($methods)->not->toContain('PATCH')
            ->and($methods)->not->toContain('DELETE');
    });
});
