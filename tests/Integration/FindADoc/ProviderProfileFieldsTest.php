<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderPayloadTransformer;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderProfileValues;
use UAMSWeb\Aether\People\Support\RoleTitleValue;

covers(ProviderPayloadTransformer::class, ProviderProfileValues::class);

/**
 * The public profile fields `v1` serves since #52, each read the way the
 * WordPress-shaped payload reads it: a provider with every field filled (the
 * same provider the WordPress values test uses, so the two payloads are held
 * to one reading), a provider with nothing filled, a resident, and the two
 * shapes a computed region arrives in.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/ProviderProfileFieldsTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
});

afterEach(function (): void {
    fadApiTearDown();
});

/**
 * The `v1` payload for an entry, keeping only the keys #52 added.
 *
 * @return array<string, mixed>
 */
function profileFields(EntryInstance $person): array
{
    $payload = app(ProviderPayloadTransformer::class)->toArray($person);

    return array_intersect_key($payload, array_flip([
        'languages', 'patient_types', 'appointments', 'portal', 'biography', 'clinical_focus', 'media',
        'education', 'boards', 'associations', 'academic', 'research', 'locations', 'expertise',
        'conditions', 'treatments', 'regions',
    ]));
}

/**
 * `appointments.eligible` for the fully filled provider with the given fields changed.
 *
 * @param  array<string, mixed>  $fields
 */
function profileEligible(array $fields): mixed
{
    return mustBeArray(profileFields(wpChapel($fields))['appointments'], 'appointments')['eligible'];
}

it('serves every public profile field of a provider with every field filled', function (): void {
    $composed = RoleTitleValue::composeFromMixed(['mode' => 'structured', 'configuration' => 'faculty', 'role' => 'professor']);

    expect($composed)->not->toBe('')
        ->and(profileFields(wpChapel(['primary_care_query' => '1'])))->toBe([
            'languages' => [['code' => 'fr', 'name' => 'French'], ['code' => 'zz-unknown', 'name' => 'zz-unknown']],
            'patient_types' => [
                ['id' => 'pt-child', 'slug' => 'pt-child', 'title' => 'Children', 'url' => null],
                ['id' => 'pt-untitled', 'slug' => 'pt-untitled', 'title' => null, 'url' => null],
                ['id' => 'pt-teen', 'slug' => 'pt-teen', 'title' => 'Teens', 'url' => null],
            ],
            'appointments' => [
                'accepting_new_patients' => false,
                'referral_required' => true,
                'eligible' => false,
                'second_opinion' => false,
                'primary_care' => true,
            ],
            'portal' => ['name' => 'Portal Without a Site', 'url' => null],
            'biography' => [
                'clinical_short' => '<p>Short bio</p>',
                'clinical' => '<p>Long bio</p>',
                'academic' => '<p>Academic</p>',
                'research' => null,
            ],
            'clinical_focus' => '<p>One</p><p>Two</p>',
            'media' => ['video_url' => null, 'podcast_guest_name' => null],
            'education' => [
                ['type' => 'graduate_education', 'school' => 'State University', 'degree' => 'unknown-degree', 'specialty' => 'Nursing Science', 'description' => null],
                ['type' => 'medical_fellowship', 'school' => 'Free Hospital', 'degree' => 'MSN', 'specialty' => 'Oncology, Hematology', 'description' => 'Chief fellow'],
                ['type' => 'medical_internship', 'school' => null, 'degree' => null, 'specialty' => 'Surgery', 'description' => null],
            ],
            'boards' => ['ACLS', 'BLS'],
            'associations' => ['ANA'],
            'academic' => [
                'appointments' => [['department' => 'Nursing', 'title' => 'Assistant Professor']],
                'leadership_roles' => [['department' => null, 'title' => 'Vice Chair'], ['department' => null, 'title' => $composed]],
            ],
            'research' => [
                'interests' => 'Vaccines',
                'profile_url' => 'https://profiles.example.org/chapel',
                'publications' => ['Chapel C. First.', 'Chapel C. Second.'],
                'pubmed_author_id' => '7',
            ],
            'locations' => [['id' => 'loc-lab', 'slug' => 'loc-lab', 'title' => 'Lab', 'url' => null]],
            'expertise' => [],
            'conditions' => [['id' => 'cond-z', 'slug' => 'cond-z', 'title' => 'Zoster', 'url' => null]],
            'treatments' => [],
            'regions' => [],
        ]);
});

it('serves the empty values of a provider with nothing filled', function (): void {
    $person = new EntryInstance;
    $person->collection('people');
    $person->id('prov-blank');
    $person->slug('blank');
    $person->data(['title' => 'Blank']);

    expect(profileFields($person))->toBe([
        'languages' => [],
        'patient_types' => [],
        'appointments' => [
            'accepting_new_patients' => false,
            'referral_required' => false,
            'eligible' => false,
            'second_opinion' => false,
            'primary_care' => false,
        ],
        'portal' => null,
        'biography' => ['clinical_short' => null, 'clinical' => null, 'academic' => null, 'research' => null],
        'clinical_focus' => null,
        'media' => ['video_url' => null, 'podcast_guest_name' => null],
        'education' => [],
        'boards' => [],
        'associations' => [],
        'academic' => ['appointments' => [], 'leadership_roles' => []],
        'research' => ['interests' => null, 'profile_url' => null, 'publications' => [], 'pubmed_author_id' => null],
        'locations' => [],
        'expertise' => [],
        'conditions' => [],
        'treatments' => [],
        'regions' => [],
    ]);
});

it("serves the standard provider's filled fields, the portal and its website included", function (): void {
    wpCast();

    $fields = profileFields(wpMccoy());
    $appointments = mustBeArray($fields['appointments'], 'appointments');
    $titles = fn (string $key): array => array_column(mustBeArray($fields[$key], $key), 'title');

    expect($fields['portal'])->toBe(['name' => 'MyChart', 'url' => 'https://mychart.example.org'])
        ->and($appointments['eligible'])->toBeTrue()
        ->and($appointments['second_opinion'])->toBeTrue()
        ->and($fields['media'])->toBe(['video_url' => 'https://www.youtube.com/watch?v=x', 'podcast_guest_name' => "Leonard 'Bones' McCoy"])
        ->and($fields['languages'])->toBe([['code' => 'en', 'name' => 'English'], ['code' => 'es', 'name' => 'Spanish, Castilian']])
        ->and($titles('conditions'))->toBe(['Bradycardia', 'Arrhythmia'])
        ->and($titles('treatments'))->toBe(['Ablation'])
        ->and($titles('expertise'))->toBe(['Electrophysiology'])
        ->and(array_column(mustBeArray($fields['locations'], 'locations'), 'id'))->toBe(['loc-heart', fadApiLocationId()]);
});

it('closes appointments to a resident, whatever is stored', function (): void {
    expect(profileEligible(['trainee_type' => 'resident', 'appointments_query' => true]))->toBeFalse()
        ->and(profileEligible(['appointments_query' => true]))->toBeTrue();
});

it('leaves out an unpublished or "Editors Only" linked entry', function (): void {
    $draft = wpEntry('clinical_conditions', 'cond-draft', ['title' => 'Draft']);
    $hidden = wpEntry('clinical_conditions', 'cond-hidden', ['title' => 'Hidden', 'editors_only' => true]);
    $unpublished = wpFind($draft);
    $unpublished->published(false);
    $unpublished->saveQuietly();

    expect(profileFields(wpChapel(['conditions' => [$draft, $hidden, wpEntry('clinical_conditions', 'cond-live', ['title' => 'Live'])]]))['conditions'])
        ->toBe([['id' => 'cond-live', 'slug' => 'cond-live', 'title' => 'Live', 'url' => null]]);
});

it('serves each region slug once, from either shape a location stores it in', function (): void {
    CollectionFacade::computed('people', 'regions', fn (): array => ['central', ['northwest'], 'central', ['', 7], 'south']);

    expect(profileFields(wpChapel())['regions'])->toBe(['central', 'northwest', 'south']);
});

it('serves no regions when the computed value is not a list', function (mixed $computed): void {
    CollectionFacade::computed('people', 'regions', fn (): mixed => $computed);

    expect(profileFields(wpChapel())['regions'])->toBe([]);
})->with([
    'null' => [null],
    'a string' => ['central'],
]);
