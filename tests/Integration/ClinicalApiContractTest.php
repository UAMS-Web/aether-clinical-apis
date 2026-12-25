<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Testing\AssertsClinicalApiContract;
use UAMSWeb\Aether\ClinicalApis\Testing\ContractShape;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;

uses(AssertsClinicalApiContract::class);

covers(AssertsClinicalApiContract::class, ContractShape::class);

/**
 * The contract assertions as a host's test uses them: `use` the trait, request
 * an endpoint, assert its keys and its shape.
 *
 * The test host's `fixture.echo` endpoint declares `allowedKeys: ['echo']`.
 * A failed assertion is read by its message, as PHPUnit's failure classes are internal.
 *
 * @command vendor/bin/pest tests/Integration/ClinicalApiContractTest.php
 */
beforeEach(function (): void {
    $this->snapshotDirectory = sys_get_temp_dir().'/clinical-apis-snapshots-'.uniqid('', true);
});

afterEach(function (): void {
    app('files')->deleteDirectory($this->snapshotDirectory);
});

it('passes a response holding only the keys its registered endpoint declares', function (): void {
    $this->assertClinicalApiAllowedKeys($this->getJson('/api/v1/fixture/echo/a'), 'fixture.echo');
});

it('passes a payload checked against a definition or a declared list', function (): void {
    $definition = new EndpointDefinition(key: 'x.y', version: 'v1', set: 'x', path: '', action: EchoController::class, allowedKeys: ['id', 'tags']);

    $this->assertClinicalApiAllowedKeys(['id' => 1, 'tags' => ['a']], $definition);
    $this->assertClinicalApiAllowedKeys([['id' => 1], ['id' => 2]], ['id']);
});

it('fails an undeclared key, naming its path', function (): void {
    expect(fn () => $this->assertClinicalApiAllowedKeys(['id' => 1, 'locations' => [['city' => 'A', 'hours' => '5']]], ['id', 'locations' => ['city']]))
        ->toThrow('The clinical API payload holds keys its endpoint does not declare: locations[0].hours.');
});

it('fails a denied key at any depth, even one the list declares', function (): void {
    expect(fn () => $this->assertClinicalApiAllowedKeys(['id' => 1, 'contact' => ['email' => 'x@example.test']], ['id', 'contact' => ['email']]))
        ->toThrow('The clinical API payload holds keys no endpoint may return: contact.email.')
        ->and(fn () => $this->assertClinicalApiNoDeniedKeys([['Fax' => 'x']]))
        ->toThrow('The clinical API payload holds keys no endpoint may return: [0].Fax.');
});

it('fails an endpoint that declares no allowed keys, and a key no endpoint is registered under', function (): void {
    expect(fn () => $this->assertClinicalApiAllowedKeys(['id' => 1], 'fixture.defaults'))
        ->toThrow('The clinical API endpoint [fixture.defaults] declares no allowedKeys.')
        ->and(fn () => $this->assertClinicalApiAllowedKeys(['id' => 1], 'no.such.endpoint'))
        ->toThrow('No clinical API endpoint is registered with the key [no.such.endpoint].');
});

it('fails a response that is not a clinical API envelope', function (): void {
    expect(fn () => $this->assertClinicalApiNoDeniedKeys($this->getJson('/api/v1/fixture/missing/absent')))
        ->toThrow('The response is not a clinical API envelope: its JSON has no `data`.');
});

it('writes a missing snapshot and fails, then passes the same shape with other values', function (): void {
    $snapshot = $this->snapshotDirectory.'/nested/echo.json';

    expect(fn () => $this->assertClinicalApiMatchesSnapshot($this->getJson('/api/v1/fixture/echo/a'), $snapshot))
        ->toThrow("The clinical API snapshot [{$snapshot}] did not exist and has been written; review it, commit it and run the test again.")
        ->and(file_get_contents($snapshot))->toBe("{\n    \"echo\": \"string\"\n}\n");

    $this->assertClinicalApiMatchesSnapshot($this->getJson('/api/v1/fixture/echo/b'), $snapshot);
});

it('passes a snapshot whatever its spacing', function (): void {
    $snapshot = $this->snapshotDirectory.'/compact.json';
    mkdir($this->snapshotDirectory, 0o777, true);
    file_put_contents($snapshot, '{"id":"number","tags":["string"]}');

    $this->assertClinicalApiMatchesSnapshot(['tags' => ['x'], 'id' => 7], $snapshot);
});

it('fails a snapshot when a key is renamed or a type changes, naming each', function (array $payload, string $departures): void {
    $snapshot = $this->snapshotDirectory.'/shape.json';
    mkdir($this->snapshotDirectory, 0o777, true);
    file_put_contents($snapshot, "{\n    \"id\": \"number\",\n    \"name\": \"string\"\n}\n");

    expect(fn () => $this->assertClinicalApiMatchesSnapshot($payload, $snapshot))
        ->toThrow("The clinical API payload's shape no longer matches the snapshot [{$snapshot}]: {$departures}. If the change is intended, delete the snapshot and run the test again.");
})->with([
    'a renamed key' => [['id' => 1, 'full_name' => 'x'], 'name: missing; full_name: not in the snapshot'],
    'a changed type' => [['id' => '1', 'name' => 'x'], 'id: number in the snapshot, string now'],
]);

it('reads a response object keyed "0" as an object, failing a snapshot that recorded a list', function (): void {
    $snapshot = $this->snapshotDirectory.'/list.json';
    mkdir($this->snapshotDirectory, 0o777, true);
    file_put_contents($snapshot, '{"tags":["string"]}');
    $response = TestResponse::fromBaseResponse(new JsonResponse(['version' => 'v1', 'data' => ['tags' => (object) ['0' => 'x']]]));

    expect(fn () => $this->assertClinicalApiMatchesSnapshot($response, $snapshot))
        ->toThrow('tags: a list in the snapshot, an object now');
});

it('fails, saying so, when a missing snapshot cannot be written', function (): void {
    mkdir($this->snapshotDirectory, 0o777, true);
    file_put_contents($this->snapshotDirectory.'/file', 'x');
    $snapshot = $this->snapshotDirectory.'/file/echo.json';

    expect(fn () => $this->assertClinicalApiMatchesSnapshot(['id' => 1], $snapshot))
        ->toThrow("The clinical API snapshot [{$snapshot}] does not exist and could not be written.");
});

it('fails a snapshot for a denied key before comparing shapes', function (): void {
    expect(fn () => $this->assertClinicalApiMatchesSnapshot(['epic_ser_id' => '1'], $this->snapshotDirectory.'/never.json'))
        ->toThrow('The clinical API payload holds keys no endpoint may return: epic_ser_id.')
        ->and(is_file($this->snapshotDirectory.'/never.json'))->toBeFalse();
});

it('reads a response whose data is a scalar as holding no key, and snapshots its type', function (): void {
    $response = TestResponse::fromBaseResponse(new JsonResponse(['version' => 'v1', 'data' => 'text']));
    $snapshot = $this->snapshotDirectory.'/scalar.json';
    mkdir($this->snapshotDirectory, 0o777, true);
    file_put_contents($snapshot, "\"string\"\n");

    $this->assertClinicalApiNoDeniedKeys($response);
    $this->assertClinicalApiAllowedKeys($response, []);
    $this->assertClinicalApiMatchesSnapshot($response, $snapshot);
});

it('fails, saying so, when the snapshot path is a directory', function (): void {
    mkdir($this->snapshotDirectory.'/taken', 0o777, true);

    expect(fn () => $this->assertClinicalApiMatchesSnapshot(['id' => 1], $this->snapshotDirectory.'/taken'))
        ->toThrow("The clinical API snapshot [{$this->snapshotDirectory}/taken] does not exist and could not be written.");
});

it('fails a response whose JSON is a list, not an envelope', function (): void {
    $response = TestResponse::fromBaseResponse(new JsonResponse([['data' => 1]]));

    expect(fn () => $this->assertClinicalApiNoDeniedKeys($response))
        ->toThrow('The response is not a clinical API envelope: its JSON has no `data`.');
});

it('refuses a declared list with an invalid entry, naming where', function (): void {
    expect(fn () => $this->assertClinicalApiAllowedKeys(['id' => 1], ['']))
        ->toThrow(InvalidArgumentException::class, 'The clinical API endpoint [given in the test] declares an allowed key at the top level');
});
