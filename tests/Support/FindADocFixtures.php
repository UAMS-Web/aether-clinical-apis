<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheKey;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

/**
 * The Find a Doc fixtures the provider endpoint tests share: a `people` and a
 * `clinical_specializations` collection under a Stache directory of the test's
 * own, and the people, locations and specializations saved into them.
 */

/**
 * Point the Stache at a new directory and make the collections the endpoints read.
 */
function fadApiSetUp(): void
{
    Cache::flush();

    // Save the entries under a directory of this test's own, so no worker reads another's
    $directory = fadApiStacheDirectory(fresh: true);
    Stache::stores()->each(fn ($store) => $store->directory($directory.'/'.$store->key()));

    // Judge eligibility by the rules `uams-web/aether-clinical` ships, which its provider merges in a host
    config()->set('clinical_provider_profile', require dirname(__DIR__, 2).'/vendor/uams-web/aether-clinical/config/clinical_provider_profile.php');

    $people = CollectionFacade::make('people');
    $people->title('People');
    $people->save();

    // A structured collection since UAMS-Web/uams-statamic-archive#2596; people store its entry ids
    $specializations = CollectionFacade::make('clinical_specializations');
    $specializations->title('Clinical Specializations');
    $specializations->sites(['default']);
    $specializations->structureContents(['root' => false]);
    $specializations->save();
}

/**
 * Remove the test's Stache directory.
 */
function fadApiTearDown(): void
{
    app('files')->deleteDirectory(fadApiStacheDirectory());
}

/**
 * The directory this test saves entries under, made new when asked.
 */
function fadApiStacheDirectory(bool $fresh = false): string
{
    static $directory = '';

    if ($fresh || $directory === '') {
        $directory = sys_get_temp_dir().'/fad-api-'.uniqid('', true);
    }

    return $directory;
}

/**
 * Persist a `clinical_specializations` entry and return its id.
 */
function fadApiSpecialization(string $slug, string $title, ?string $id = null): string
{
    $entry = new EntryInstance;
    $entry->collection('clinical_specializations');
    $entry->locale('default');
    $entry->slug($slug);
    $entry->published(true);
    $entry->data(['title' => $title]);

    if ($id !== null) {
        $entry->id($id);
    }

    $entry->saveQuietly();

    return mustBeString($entry->id(), 'the specialization id');
}

/**
 * The id of a published practice location, which every eligible person links to.
 */
function fadApiLocationId(): string
{
    if (CollectionFacade::find('clinical_locations') === null) {
        $collection = CollectionFacade::make('clinical_locations');
        $collection->title('Clinical Locations');
        $collection->save();
    }

    $location = new EntryInstance;
    $location->collection('clinical_locations');
    $location->id('loc-published');
    $location->slug('eligibility-published-location');
    $location->published(true);
    $location->data(['title' => 'Eligibility Published Location']);
    $location->saveQuietly();

    return 'loc-published';
}

/**
 * The people fields where every clinical provider eligibility base rule passes.
 *
 * @return array<string, mixed>
 */
function fadApiBaseFields(): array
{
    return [
        'uams_worker_query' => true,
        'uams_worker_subtype' => 'employee',
        'uams_employee_subtype' => 'regular',
        'trainee_type' => 'none',
        'clinical_role_query' => true,
        'direct_patient_care_query' => true,
        'clinical_locations' => [fadApiLocationId()],
    ];
}

/**
 * Persist a people entry that is eligible by default, with a structured name.
 *
 * @param  array<string, mixed>  $fields  Overrides and extra fields.
 */
function fadApiPerson(string $id, string $slug, string $first, string $last, array $fields = []): EntryInstance
{
    $entry = new EntryInstance;
    $entry->collection('people');
    $entry->id($id);
    $entry->slug($slug);
    $entry->published(true);
    $entry->data([
        ...fadApiBaseFields(),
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
 * The standard cast: an eligible provider carrying private and clinical fields, an ineligible
 * resident, and an actively separated (not searchable) provider.
 */
function fadApiCast(): void
{
    fadApiPerson('prov-mccoy', 'leonard-mccoy', 'Leonard', 'McCoy', [
        'clinical_specializations' => [fadApiSpecialization('cardiology', 'Cardiology', 'spec-cardiology')],
        'service_line' => ['heart'],
        'pronouns' => 'he-him',
        'accepting_patients_query' => true,
        'referral_required' => false,
        'portrait' => 'portraits/mccoy-3x4.jpg',
        'portrait_wide' => 'portraits/mccoy-16x9.jpg',
        // Public fields (#45), then private fields that must never leave the API
        'npi' => '1234567890',
        'gender' => 'Male',
        'epic_ser_id' => 'EPIC-42',
        'uams_workday_id' => ['workday_universal_id' => 'WD-7'],
        'email' => 'mccoy@uams.edu',
        'telephone' => '501-555-0100',
    ]);

    fadApiPerson('prov-chekov', 'pavel-chekov', 'Pavel', 'Chekov', ['trainee_type' => 'resident']);

    fadApiPerson('prov-sulu', 'hikaru-sulu', 'Hikaru', 'Sulu', [
        'clinical_separated_query' => true,
        'separated_start_date' => Carbon::yesterday()->toDateString(),
        'separated_end_date' => Carbon::tomorrow()->toDateString(),
    ]);
}

/**
 * The response body of a GET, as the bytes the app receives.
 *
 * @param  TestCase  $case  The running test, which makes the request.
 * @param  string  $uri  The path to request.
 */
function fadApiBody(TestCase $case, string $uri): string
{
    return mustBeString($case->getJson($uri)->assertOk()->getContent(), 'the response body');
}

/**
 * The cache key the registry stores the provider index under.
 */
function fadApiIndexCacheKey(): string
{
    $definition = app(ClinicalApiRegistry::class)->find('find-a-doc.providers.index') ?? throw new RuntimeException('The index is not registered.');

    return EndpointCacheKey::for($definition, [], app(EndpointCacheGeneration::class)->current($definition), 'http://localhost');
}
