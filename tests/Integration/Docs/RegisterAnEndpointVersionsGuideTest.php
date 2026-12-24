<?php

declare(strict_types=1);

use UAMSWeb\Aether\ClinicalApis\Testing\AssertsClinicalApiContract;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

uses(AssertsClinicalApiContract::class);

/**
 * The wiki guide's versioning example, run from the page's own code: `v1`
 * deprecated with a sunset, and `v2` beside it.
 *
 * @command vendor/bin/pest tests/Integration/Docs/RegisterAnEndpointVersionsGuideTest.php
 */
beforeAll(function (): void {
    TestCase::$extraProviders = [guideExampleClasses()[2]];
});

afterAll(function (): void {
    TestCase::$extraProviders = [];
});

beforeEach(function (): void {
    guideSetUp();
    guideLocation('a1', 'Main Clinic', 'Little Rock');
});

afterEach(function (): void {
    guideTearDown();
});

it('keeps answering v1, with the deprecation and sunset headers', function (): void {
    $this->getJson('/api/v1/clinics/locations')
        ->assertOk()
        ->assertHeader('Deprecation', '@'.new DateTimeImmutable('2027-01-04T00:00:00Z')->getTimestamp())
        ->assertHeader('Sunset', 'Thu, 01 Jul 2027 00:00:00 GMT')
        ->assertJsonPath('data.0.city', 'Little Rock');
});

it('answers v2 with the city inside an address, and no deprecation', function (): void {
    $response = $this->getJson('/api/v2/clinics/locations')
        ->assertOk()
        ->assertHeaderMissing('Deprecation')
        ->assertExactJson(['version' => 'v2', 'data' => [
            ['id' => 'a1', 'slug' => 'main-clinic', 'title' => 'Main Clinic', 'address' => ['city' => 'Little Rock']],
        ]]);

    $this->assertClinicalApiAllowedKeys($response, 'clinics.locations.index.v2');
});
