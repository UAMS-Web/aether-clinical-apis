<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\PendingCommand;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\Console\Commands\ListEndpointsCommand;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;

covers(ListEndpointsCommand::class, ServiceProvider::class);

/**
 * `clinical-apis:list` prints the registry: every endpoint the test host's
 * fixture provider registered, as a table or as JSON, optionally of one version.
 *
 * @command vendor/bin/pest tests/Integration/ListEndpointsCommandTest.php
 */

/**
 * Run `clinical-apis:list` with the given options, for its expectations.
 *
 * @param  array<string, mixed>  $options  The command's options.
 */
function listEndpoints(array $options = []): PendingCommand
{
    $command = test()->artisan('clinical-apis:list', $options);

    return $command instanceof PendingCommand ? $command : throw new LogicException('Artisan ran the command without expectations.');
}

/**
 * The command's `--json` output, decoded.
 *
 * @param  array<string, mixed>  $options  More options.
 * @return list<array<string, mixed>> One object per endpoint.
 */
function listEndpointsJson(array $options = []): array
{
    expect(Artisan::call('clinical-apis:list', ['--json' => true, ...$options]))->toBe(0);
    $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

    expect($decoded)->toBeArray()->toBeList();

    /** @var list<array<string, mixed>> $decoded */
    return $decoded;
}

/**
 * Replace the registry with one holding only the given definitions.
 */
function listEndpointsRegistry(EndpointDefinition ...$definitions): void
{
    $registry = new ClinicalApiRegistry(app(Repository::class));
    foreach ($definitions as $definition) {
        $registry->register($definition);
    }

    app()->instance(ClinicalApiRegistry::class, $registry);
}

it('lists every endpoint another provider registered, in a table with each column', function (): void {
    // The fixture provider's and the add-on's own Find a Doc endpoints
    expect(array_map(fn (EndpointDefinition $definition): string => $definition->set, app(ClinicalApiRegistry::class)->all()))
        ->toContain('fixture', 'find-a-doc');

    listEndpoints()
        ->expectsTable(
            ['Key', 'Set', 'Version', 'Method', 'Path', 'Cache (s)', 'Throttle (/min)', 'Deprecation'],
            array_map(fn (EndpointDefinition $definition): array => [
                $definition->key,
                $definition->set,
                $definition->version,
                'GET',
                '/'.$definition->servedPath('api'),
                (string) app(ClinicalApiRegistry::class)->cacheTtlFor($definition),
                (string) app(ClinicalApiRegistry::class)->throttleFor($definition),
                match ($definition->key) {
                    'fixture.retiring' => 'deprecated 2026-12-01T00:00:00+00:00, sunset 2027-06-30T18:00:00-05:00',
                    'fixture.deprecated' => 'deprecated',
                    default => 'current',
                },
            ], app(ClinicalApiRegistry::class)->all()),
        )
        ->assertExitCode(0);
});

it('prints each endpoint once as JSON, with the definition and the configured defaults resolved', function (): void {
    $rows = listEndpointsJson();
    $byKey = array_column($rows, null, 'key');

    expect(array_column($rows, 'key'))->toBe(array_map(fn (EndpointDefinition $definition): string => $definition->key, app(ClinicalApiRegistry::class)->all()))
        ->and($byKey['fixture.echo'])->toBe([
            'key' => 'fixture.echo',
            'set' => 'fixture',
            'version' => 'v1',
            'method' => 'GET',
            'path' => '/api/v1/fixture/echo/{id}',
            'cache_ttl' => 30,
            'throttle_per_minute' => 7,
            'deprecated' => false,
            'deprecated_at' => null,
            'sunset' => null,
            'watches' => [],
            'watches_taxonomies' => [],
            'description' => 'Echoes its id.',
        ])
        ->and([$byKey['fixture.defaults']['cache_ttl'], $byKey['fixture.defaults']['throttle_per_minute']])->toBe([config('clinical_apis.cache_ttl'), config('clinical_apis.rate_limit_per_minute')])
        ->and($byKey['fixture.cached']['watches'])->toBe(['fixture_watched'])
        ->and($byKey['fixture.cached']['watches_taxonomies'])->toBe(['fixture_terms'])
        ->and([$byKey['fixture.retiring']['deprecated'], $byKey['fixture.retiring']['deprecated_at'], $byKey['fixture.retiring']['sunset']])->toBe([true, '2026-12-01T00:00:00+00:00', '2027-06-30T18:00:00-05:00'])
        ->and([$byKey['fixture.deprecated']['deprecated'], $byKey['fixture.deprecated']['deprecated_at'], $byKey['fixture.deprecated']['sunset']])->toBe([true, null, null]);
});

it('prints the JSON indented, with slashes left unescaped', function (): void {
    Artisan::call('clinical-apis:list', ['--json' => true]);

    expect(Artisan::output())
        ->toContain("[\n    {\n        \"key\": \"fixture.echo\",")
        ->toContain('"path": "/api/v1/fixture/echo/{id}",');
});

it('shows only the endpoints of the version given with --api-version', function (): void {
    expect(array_column(listEndpointsJson(['--api-version' => 'v2']), 'key'))->toBe(['fixture.cached.v2']);

    listEndpoints(['--api-version' => 'v2'])
        ->expectsTable(
            ['Key', 'Set', 'Version', 'Method', 'Path', 'Cache (s)', 'Throttle (/min)', 'Deprecation'],
            [['fixture.cached.v2', 'fixture', 'v2', 'GET', '/api/v2/fixture/cached/{id}', '60', (string) config()->integer('clinical_apis.rate_limit_per_minute'), 'current']],
        )
        ->assertExitCode(0);
});

it('says so and succeeds when no endpoint is registered', function (): void {
    listEndpointsRegistry();

    // The message and nothing else: no empty table under it
    expect(Artisan::call('clinical-apis:list'))->toBe(0)
        ->and(trim(Artisan::output()))->toBe('No clinical API endpoints are registered.');
    expect(listEndpointsJson())->toBe([]);
});

it('says so and succeeds when no endpoint has the version given', function (): void {
    listEndpoints(['--api-version' => 'v9'])
        ->expectsOutput('No clinical API endpoints are registered for the version [v9].')
        ->assertExitCode(0);
    expect(listEndpointsJson(['--api-version' => 'v9']))->toBe([]);
});

it('refuses an empty --api-version', function (): void {
    listEndpoints(['--api-version' => ''])
        ->expectsOutput('The --api-version option needs a version, such as v1.')
        ->assertExitCode(1);
});

it('replaces invalid UTF-8 in a description rather than failing the JSON', function (): void {
    listEndpointsRegistry(new EndpointDefinition(key: 'bad.text', version: 'v1', set: 'bad', path: 'x', action: EchoController::class, description: "caf\xE9"));

    expect(listEndpointsJson()[0]['description'])->toBe('caf'.mb_chr(0xFFFD)); // The replacement character
});

it('writes the path without a prefix when none is configured', function (): void {
    config()->set('clinical_apis.route_prefix', '');
    listEndpointsRegistry(new EndpointDefinition(key: 'bare.root', version: 'v1', set: 'bare', path: '', action: EchoController::class));

    expect(listEndpointsJson()[0]['path'])->toBe('/v1/bare');

    // A configured prefix keeps one slash on each side, however it was written
    config()->set('clinical_apis.route_prefix', '/clinical/api/');
    expect(listEndpointsJson()[0]['path'])->toBe('/clinical/api/v1/bare');
});

it('prints a description holding console markup and backslashes in the JSON unchanged', function (): void {
    $description = 'Lists <info>active</info> providers, a\<b and c\>d </> "quoted"';
    listEndpointsRegistry(new EndpointDefinition(key: 'odd.text', version: 'v1', set: 'odd', path: 'x', action: EchoController::class, description: $description));

    expect(listEndpointsJson()[0]['description'])->toBe($description);
});
