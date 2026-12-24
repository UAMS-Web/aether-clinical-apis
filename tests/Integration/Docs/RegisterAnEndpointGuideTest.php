<?php

declare(strict_types=1);

use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\Testing\AssertsClinicalApiContract;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

uses(AssertsClinicalApiContract::class);

/**
 * The wiki guide's worked example, run from the page's own code: the handler
 * and the provider that registers it, as a host would load them.
 *
 * @command vendor/bin/pest tests/Integration/Docs/RegisterAnEndpointGuideTest.php
 */
beforeAll(function (): void {
    TestCase::$extraProviders = [guideExampleClasses()[1]];
});

afterAll(function (): void {
    TestCase::$extraProviders = [];
});

beforeEach(function (): void {
    guideSetUp();
    $this->snapshotDirectory = sys_get_temp_dir().'/guide-snapshots-'.uniqid('', true);
});

afterEach(function (): void {
    guideTearDown();
    app('files')->deleteDirectory($this->snapshotDirectory);
});

it('reads the four marked blocks of the guide: the handler, its provider, the versions provider and the v2 handler', function (): void {
    expect(guideExampleClasses())->toBe([
        'App\ClinicalApis\ListClinicLocations',
        'App\Providers\ClinicApiServiceProvider',
        'App\Providers\ClinicApiVersionsServiceProvider',
        'App\ClinicalApis\ListClinicLocationsV2',
    ]);
});

it('registers the endpoint the guide describes', function (): void {
    $definition = app(ClinicalApiRegistry::class)->find('clinics.locations.index');

    expect($definition?->uri())->toBe('v1/clinics/locations')
        ->and($definition?->cacheTtl)->toBe(600)
        ->and($definition?->watches)->toBe(['clinic_locations'])
        ->and($definition?->allowedKeys)->toBe(['id' => null, 'slug' => null, 'title' => null, 'city' => null]);
});

it('answers the published locations by title, in the envelope, cached for ten minutes', function (): void {
    guideLocation('b2', 'North Clinic', null);
    guideLocation('a1', 'Main Clinic', 'Little Rock');
    guideLocation('c3', 'Draft Clinic', 'Conway', published: false);

    $this->getJson('/api/v1/clinics/locations')
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=600, public')
        ->assertExactJson(['version' => 'v1', 'data' => [
            ['id' => 'a1', 'slug' => 'main-clinic', 'title' => 'Main Clinic', 'city' => 'Little Rock'],
            ['id' => 'b2', 'slug' => 'north-clinic', 'title' => 'North Clinic', 'city' => null],
        ]]);
});

it('answers a saved change at once, as the watched collection clears the cache', function (): void {
    guideLocation('a1', 'Main Clinic', 'Little Rock');
    $this->getJson('/api/v1/clinics/locations')->assertJsonCount(1, 'data');

    guideLocation('b2', 'North Clinic', 'Jonesboro');

    $this->getJson('/api/v1/clinics/locations')->assertJsonCount(2, 'data');
});

it('shows a contract test whose imports exist and whose syntax parses', function (): void {
    $source = guideContractTest();
    preg_match_all('/^use ([\w\\\\]+);/m', $source, $imports);

    // TOKEN_PARSE throws a ParseError on invalid syntax
    expect(token_get_all($source, TOKEN_PARSE))->not->toBeEmpty()
        ->and($imports[1])->toBe(['Tests\TestCase', AssertsClinicalApiContract::class])
        ->and(trait_exists($imports[1][1]))->toBeTrue();
});

it("runs the guide's contract test: it writes the snapshot and fails, then passes", function (): void {
    guideLocation('a1', 'Main Clinic', 'Little Rock');

    // The test method's body, with its snapshot directory pointed at this test's own
    $body = preg_replace('/\A.*?public function test_\w+\(\): void\R\s*\{\R(.*?)\R    \}\R\}\R?\z/s', '$1', guideContractTest());
    $body = str_replace('__DIR__', var_export($this->snapshotDirectory, true), mustBeString($body, 'the test body'));

    $run = fn (): mixed => eval($body);

    expect($body)->toContain('$this->assertClinicalApiAllowedKeys(')
        ->toContain('$this->assertClinicalApiMatchesSnapshot(')
        ->and($run)->toThrow('has been written')
        ->and(is_file($this->snapshotDirectory.'/snapshots/clinic-locations.json'))->toBeTrue();

    $run();
});
