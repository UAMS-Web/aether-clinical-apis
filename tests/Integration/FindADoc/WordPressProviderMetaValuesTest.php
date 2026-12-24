<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryInstance;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressPostId;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderMeta;
use UAMSWeb\Aether\People\Support\RoleTitleValue;

covers(WordPressProviderMeta::class);

/**
 * Every `provider_meta` value the WordPress-shaped set builds (#44), compared
 * whole: a provider with every field filled, a resident, a provider with
 * nothing filled, and the location variants WordPress words differently.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/WordPressProviderMetaValuesTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
});

afterEach(function (): void {
    fadApiTearDown();
});

it('builds every value of a provider with every field filled', function (): void {
    $meta = wpMeta(wpChapel());
    $composed = RoleTitleValue::composeFromMixed(['mode' => 'structured', 'configuration' => 'faculty', 'role' => 'professor']);

    expect($composed)->not->toBe('')
        ->and($meta)->toBe([
            'physician_first_name' => 'Christine',
            'physician_middle_name' => 'Anne',
            'physician_last_name' => 'Chapel',
            'physician_full_name' => 'Christine Anne Chapel&nbsp;III, RN, PhD',
            'physician_title' => 'Nurse Practitioner',
            'physician_service_line' => 'Research',
            'physician_clinical_bio' => '<p>Long bio</p>',
            'physician_short_clinical_bio' => '<p>Short bio</p>',
            'physician_gender' => 'female',
            'physician_accepting_new_patients' => '0',
            'physician_second_opinion' => null,
            'physician_patient_types' => 'Children, Teens',
            'physician_npi' => '1987654321',
            'physician_youtube_link' => '',
            'physician_hidden' => true,
            'provider_podcast' => WordPressProviderMeta::podcast(''),
            'physician_languages' => 'French, zz-unknown',
            'physician_eligible_appointments' => '0',
            'physician_thumbnail' => null,
            'physician_photo' => null,
            'physician_referral_required' => '1',
            'physician_portal' => ['name' => 'Portal Without a Site', 'content' => '', 'url' => null],
            'physician_clinical_focus' => '<p>One</p><p>Two</p>',
            'physician_academic_bio' => '<p>Academic</p>',
            'physician_education' => [
                ['type' => 'Graduate Education', 'school' => 'State University', 'degree' => 'unknown-degree', 'specialty' => 'Nursing Science', 'description' => ''],
                ['type' => 'Fellowship', 'school' => 'Free Hospital', 'degree' => 'MSN', 'specialty' => 'Oncology, Hematology', 'description' => 'Chief fellow'],
                ['type' => 'Internship', 'school' => '', 'degree' => '', 'specialty' => 'Surgery', 'description' => ''],
            ],
            'physician_faculty_appointment' => [['department' => 'Nursing', 'title' => 'Assistant Professor']],
            'physician_academic_admin_role' => [['department' => '', 'title' => 'Vice Chair'], ['department' => '', 'title' => $composed]],
            'physician_residency_program' => '',
            'physician_boards' => 'ACLS,BLS',
            'physician_associations' => 'ANA',
            'physician_locations' => [
                WordPressPostId::derive('loc-lab') => [
                    'link' => '',
                    'title' => 'Lab',
                    'slug' => 'loc-lab',
                    'locations_phone_title' => 'Clinic Phone Number',
                    'location_clinic_phone' => '501-555-0120',
                    'location_phone_text' => 'Appointment Phone Numbers',
                    'location_new_appointments_phone' => '501-555-0121',
                    'location_new_appointments_phonetext' => 'New Patients',
                    'location_return_appointments_phone' => '',
                    'location_return_appointments_phone_text' => '',
                    'location_lat' => 34.5,
                    'location_lng' => -92.25,
                    'location_directions' => '<a class="btn btn-outline-primary" href="https://www.google.com/maps/dir/Current+Location/34.5,-92.25" target="_blank" aria-label="Get Directions to Lab">Get Directions</a>',
                ],
            ],
            'physician_conditions' => [WordPressPostId::derive('cond-z') => ['link' => '', 'title' => 'Zoster', 'slug' => 'cond-z']],
            'physician_conditions_list' => 'Zoster',
            'physician_treatments_list' => '',
            'physician_expertise_list' => '',
            'physician_research_bio' => '',
            'physician_research_interests' => 'Vaccines',
            'physician_research_profiles_link' => 'https://profiles.example.org/chapel',
            'physician_pubmed' => [1 => ['information' => 'Chapel C. First.'], 2 => ['information' => 'Chapel C. Second.']],
            'physician_pubmed_author_id' => '7',
            'physician_pubmed_count' => '12',
        ]);
});

it('gives a provider with nothing filled the empty values WordPress gives', function (): void {
    $bare = new EntryInstance;
    $bare->collection('people');
    $bare->id('prov-bare');
    $bare->data(['title' => 'Bare', 'gender' => '']);

    expect(wpMeta($bare))->toBe([
        'physician_first_name' => '',
        'physician_middle_name' => '',
        'physician_last_name' => '',
        'physician_full_name' => ' ',
        'physician_title' => '',
        'physician_service_line' => '',
        'physician_clinical_bio' => '',
        'physician_short_clinical_bio' => '',
        'physician_gender' => null,
        'physician_accepting_new_patients' => '',
        'physician_second_opinion' => null,
        'physician_patient_types' => '',
        'physician_npi' => '',
        'physician_youtube_link' => '',
        'physician_hidden' => false,
        'provider_podcast' => WordPressProviderMeta::podcast(''),
        'physician_languages' => '',
        'physician_eligible_appointments' => null,
        'physician_thumbnail' => null,
        'physician_photo' => null,
        'physician_referral_required' => null,
        'physician_portal' => ['name' => '', 'content' => '', 'url' => null],
        'physician_clinical_focus' => '',
        'physician_academic_bio' => '',
        'physician_residency_program' => '',
        'physician_boards' => '',
        'physician_associations' => '',
        'physician_conditions_list' => '',
        'physician_treatments_list' => '',
        'physician_expertise_list' => '',
        'physician_research_bio' => '',
        'physician_research_interests' => '',
        'physician_research_profiles_link' => '',
        'physician_pubmed_author_id' => '',
        'physician_pubmed_count' => WordPressProviderMeta::DEFAULT_PUBMED_COUNT,
    ]);
});

it('titles a resident, closes appointments, and names the residency program', function (bool $chief, string $program): void {
    $resident = wpChapel([
        'trainee_type' => 'resident',
        'resident_academic_department' => ['missing-dept', wpEntry('departments', 'dept-medicine', ['title' => 'Medicine']), wpEntry('departments', 'dept-surgery', ['title' => 'Surgery'])],
        'resident_academic_year' => ['missing-year', wpTerm('residency_years', 'pgy-2', 'PGY-2'), wpTerm('residency_years', 'pgy-3', 'PGY-3')],
        'resident_chief_query' => $chief,
    ]);

    expect(wpMeta($resident))->toMatchArray([
        'physician_title' => WordPressProviderMeta::RESIDENT_TITLE,
        'physician_eligible_appointments' => 0,
        'physician_residency_program' => $program,
    ]);
})->with([
    'a resident in a year' => [false, 'Medicine, PGY-2'],
    'a chief resident' => [true, 'Medicine, Chief Resident'],
]);

it('names the residency program with neither a department nor a year', function (): void {
    $resident = wpChapel(['trainee_type' => 'resident', 'resident_academic_department' => [], 'resident_academic_year' => [], 'resident_chief_query' => false]);

    expect(wpMeta($resident)['physician_residency_program'])->toBe(', ');
});

it('reads the portal from the first location only', function (): void {
    wpChapel();
    wpEntry('clinical_locations', 'loc-no-portal', ['title' => 'No Portal']);
    $person = wpChapel(['clinical_locations' => ['loc-no-portal', 'loc-lab']]);

    expect(wpMeta($person)['physician_portal'])->toBe(['name' => '', 'content' => '', 'url' => null]);
});

/**
 * @param  array<string, mixed>  $location  The location's data.
 * @param  array<string, mixed>  $expected  The values after the shared ones.
 */
it('words a location without separate appointment numbers, and leaves out the pin of a mobile unit or a location without both coordinates', function (array $location, array $expected): void {
    wpEntry('clinical_locations', 'loc-variant', ['title' => 'Variant', ...array_filter($location, is_string(...), ARRAY_FILTER_USE_KEY)]);

    $meta = wpMeta(wpChapel(['clinical_locations' => ['loc-variant']]));

    expect(mustBeArray($meta['physician_locations'] ?? null, 'locations')[WordPressPostId::derive('loc-variant')] ?? null)->toBe([
        'link' => '',
        'title' => 'Variant',
        'slug' => 'loc-variant',
        'locations_phone_title' => 'Clinic Phone Number',
        'location_clinic_phone' => '',
        'location_phone_text' => 'Appointment Phone Number',
        'location_new_appointments_phone' => '',
        'location_new_appointments_phonetext' => 'New and Returning Patients',
        'location_return_appointments_phone' => '',
        'location_return_appointments_phone_text' => '',
        ...$expected,
    ]);
})->with([
    'one number for new and returning patients, and a pin' => [
        ['phone_appointment_query' => false, 'phone_appointment_new' => '+15015550131', 'phone_appointment_return_query' => true, 'phone_appointment_return' => '+15015550132', 'map' => ['lat' => 1.5, 'lng' => 2.5], 'is_mobile_unit' => false],
        [
            'location_lat' => 1.5,
            'location_lng' => 2.5,
            'location_directions' => '<a class="btn btn-outline-primary" href="https://www.google.com/maps/dir/Current+Location/1.5,2.5" target="_blank" aria-label="Get Directions to Variant">Get Directions</a>',
        ],
    ],
    'a mobile unit' => [['map' => ['lat' => 1.5, 'lng' => 2.5], 'is_mobile_unit' => true], []],
    'a map with no latitude' => [['map' => ['lng' => 2.5]], []],
    'a map with no longitude' => [['map' => ['lat' => 1.5]], []],
    'a map that is not a pin' => [['map' => 'somewhere'], []],
]);

it('counts publications only from a whole number', function (mixed $stored, string $count): void {
    expect(wpMeta(wpChapel(['research_publication_display_count' => $stored]))['physician_pubmed_count'])->toBe($count);
})->with([
    'a number' => [8, '8'],
    'digits' => ['8', '8'],
    'not digits' => ['eight', WordPressProviderMeta::DEFAULT_PUBMED_COUNT],
    'a list' => [[['8']], WordPressProviderMeta::DEFAULT_PUBMED_COUNT],
]);

it('reads a clinical title from a specialization with no occupation title, and none from no specialization', function (): void {
    $titled = wpEntry('clinical_specializations', 'spec-plain', ['title' => 'Plain Title']);

    expect(wpMeta(wpChapel(['clinical_specializations' => [$titled]]))['physician_title'])->toBe('Plain Title')
        ->and(wpMeta(wpChapel(['clinical_specializations' => ['missing-specialization']]))['physician_title'])->toBe('');
});
