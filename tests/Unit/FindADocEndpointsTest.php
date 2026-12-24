<?php

declare(strict_types=1);

use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocEndpoints;

covers(FindADocEndpoints::class);

/**
 * When the add-on leaves the Find a Doc set to `uams-web/aether-clinical`.
 *
 * @command vendor/bin/pest tests/Unit/FindADocEndpointsTest.php
 */
it('leaves the set to `uams-web/aether-clinical` only while its provider is loaded and still ships the controllers', function (string $provider, bool $loaded, bool $shipped, bool $served): void {
    $loadedProviders = $provider === '' ? [] : [$provider => $loaded];

    expect(FindADocEndpoints::servedByAetherClinical($loadedProviders, $shipped))->toBe($served);
})->with([
    'loaded, controllers shipped' => [FindADocEndpoints::AETHER_CLINICAL_PROVIDER, true, true, true],
    'loaded, controllers removed' => [FindADocEndpoints::AETHER_CLINICAL_PROVIDER, true, false, false],
    'not loaded, controllers shipped' => ['Other\\ServiceProvider', true, true, false],
    'marked not loaded' => [FindADocEndpoints::AETHER_CLINICAL_PROVIDER, false, true, false],
    'nothing loaded' => ['', false, true, false],
]);

it('names the provider and controller of `uams-web/aether-clinical` that exist today', function (): void {
    expect(class_exists(FindADocEndpoints::AETHER_CLINICAL_PROVIDER))->toBeTrue()
        ->and(class_exists(FindADocEndpoints::AETHER_CLINICAL_CONTROLLER))->toBeTrue();
});
