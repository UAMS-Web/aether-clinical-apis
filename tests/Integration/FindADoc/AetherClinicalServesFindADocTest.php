<?php

declare(strict_types=1);

use Illuminate\Routing\Router;
use UAMSWeb\Aether\Clinical\Http\Controllers\Api\V1\FindADoc\ProviderIndexController;
use UAMSWeb\Aether\Clinical\Http\Controllers\Api\V1\FindADoc\ProviderShowController;
use UAMSWeb\Aether\Clinical\ServiceProvider as ClinicalServiceProvider;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocEndpoints;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

covers(FindADocEndpoints::class, ServiceProvider::class);

/**
 * While `uams-web/aether-clinical` still serves the Find a Doc provider routes,
 * the add-on registers nothing for the set, so each path keeps one route.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/AetherClinicalServesFindADocTest.php
 */
beforeAll(function (): void {
    TestCase::$extraProviders = [ClinicalServiceProvider::class];
});

afterAll(function (): void {
    TestCase::$extraProviders = [];
});

it('runs with the provider of `uams-web/aether-clinical` loaded, which still ships its Find a Doc controllers', function (): void {
    expect(app()->getLoadedProviders())->toHaveKey(FindADocEndpoints::AETHER_CLINICAL_PROVIDER)
        ->and(class_exists(FindADocEndpoints::AETHER_CLINICAL_CONTROLLER))->toBeTrue();
});

it('registers no Find a Doc endpoint', function (): void {
    $keys = array_map(fn (EndpointDefinition $definition): string => $definition->key, app(ClinicalApiRegistry::class)->all());

    expect($keys)->not->toBeEmpty()
        ->each->not->toStartWith('find-a-doc.');
});

// A second route of one method and URI replaces the first, so this shows only which add-on answers each
// path; that the add-on registered nothing to be replaced is the test above
it("leaves each path answered by `uams-web/aether-clinical`'s controller", function (string $path, string $controller): void {
    $routes = collect(app(Router::class)->getRoutes()->getRoutes())
        ->filter(fn ($route): bool => $route->uri() === $path);

    expect($routes)->toHaveCount(1)
        ->and($routes->first()?->getActionName())->toBe($controller);
})->with([
    'the index' => ['api/v1/find-a-doc/providers', ProviderIndexController::class],
    'the show' => ['api/v1/find-a-doc/providers/{provider}', ProviderShowController::class],
]);
