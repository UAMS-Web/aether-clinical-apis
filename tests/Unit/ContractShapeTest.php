<?php

declare(strict_types=1);

use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Testing\ContractShape;

covers(ContractShape::class);

/**
 * The checks behind the contract assertions: undeclared keys, denied keys and
 * a payload's shape.
 *
 * @command vendor/bin/pest tests/Unit/ContractShapeTest.php
 */

/**
 * An allowed-key tree from a declared list.
 *
 * @param  array<array-key, mixed>  $declared  The keys as a definition takes them.
 * @return array<string, mixed> The tree.
 */
function contractTree(array $declared): array
{
    return EndpointDefinition::allowedKeyTree('contract.test', $declared);
}

/**
 * A provider-like payload whose keys the tree below all declares.
 *
 * @return array<string, mixed> The payload.
 */
function contractProvider(): array
{
    return [
        'id' => 'p1',
        'name' => 'Leonard McCoy',
        'specialties' => ['cardiology', 'surgery'],
        'locations' => [['name' => 'Main', 'city' => 'Little Rock'], ['name' => 'North', 'city' => null]],
        'portrait' => ['url' => 'https://example.test/p1.jpg', 'alt' => 'Portrait'],
    ];
}

/**
 * The tree that declares every key of `contractProvider()`.
 *
 * @return array<string, mixed> The tree.
 */
function contractProviderTree(): array
{
    return contractTree(['id', 'name', 'specialties', 'locations' => ['name', 'city'], 'portrait' => ['url', 'alt']]);
}

it('finds no undeclared key in a payload, a list of payloads, an empty list or a scalar the tree declares', function (mixed $payload): void {
    expect(ContractShape::undeclaredPaths($payload, contractProviderTree()))->toBe([]);
})->with([
    'one object' => [contractProvider()],
    'a list of objects' => [[contractProvider(), contractProvider()]],
    'an empty list' => [[]],
    'a scalar' => ['text'],
    'null' => [null],
]);

it('names each undeclared key by its path, at any depth and in any list element', function (): void {
    $payload = [
        [...contractProvider(), 'npi_hint' => '1'],
        [
            ...contractProvider(),
            'locations' => [['name' => 'Main', 'city' => 'Little Rock'], ['name' => 'North', 'city' => null, 'phone' => '501']],
            'portrait' => ['url' => 'https://example.test/p1.jpg', 'alt' => 'Portrait', 'credit' => 'UAMS'],
        ],
    ];

    expect(ContractShape::undeclaredPaths($payload, contractProviderTree()))
        ->toBe(['[0].npi_hint', '[1].locations[1].phone', '[1].portrait.credit']);
});

it('names the keys of an object under a key declared for a scalar or a list of scalars', function (): void {
    $payload = contractProvider();
    $payload['name'] = ['first' => 'Leonard', 'last' => 'McCoy'];
    $payload['specialties'] = [['slug' => 'cardiology']];

    expect(ContractShape::undeclaredPaths($payload, contractProviderTree()))
        ->toBe(['name.first', 'name.last', 'specialties[0].slug']);
});

it('names every key of an object when no tree is given', function (): void {
    expect(ContractShape::undeclaredPaths(['a' => 1, 'b' => ['c' => 2]], null))->toBe(['a', 'b']);
});

it('names a denied key at any depth, in any case and in any list element', function (): void {
    $payload = [
        [...contractProvider(), 'NPI' => '123'],
        [
            ...contractProvider(),
            'locations' => [['name' => 'Main', 'Telephone' => '501']],
            'portrait' => ['email' => 'x@example.test', 'meta' => ['uams_workday_id' => 'W1', 'epic_ser_id' => 'E1', 'gender' => 'x']],
        ],
    ];

    expect(ContractShape::deniedPaths($payload))->toBe([
        '[0].NPI',
        '[1].locations[0].Telephone',
        '[1].portrait.email',
        '[1].portrait.meta.uams_workday_id',
        '[1].portrait.meta.epic_ser_id',
        '[1].portrait.meta.gender',
    ]);
});

it('finds no denied key where a denied name is only a value or part of a longer name', function (): void {
    expect(ContractShape::deniedPaths(['field' => 'email', 'emails_sent' => 1, 'list' => ['npi', 'gender'], 'n' => 5]))->toBe([])
        ->and(ContractShape::deniedPaths('npi'))->toBe([]);
});

it('denies exactly the key names #10 lists', function (): void {
    expect(ContractShape::DENIED_KEYS)->toBe(['npi', 'email', 'telephone', 'epic_ser_id', 'uams_workday_id', 'gender']);
});

it('gives each value its type, sorts object keys, and gives a list its distinct element shapes in a stable order', function (): void {
    expect(ContractShape::shape(['z' => 1, 'a' => 1.5, 'm' => 'x', 'b' => true, 'n' => null, 'list' => [1, 'two', 3, null], 'empty' => []]))
        ->toBe([
            'a' => 'float',
            'b' => 'bool',
            'empty' => [],
            'list' => ['int', 'null', 'string'],
            'm' => 'string',
            'n' => 'null',
            'z' => 'int',
        ]);
});

it('gives a list of objects the distinct shapes of its elements', function (): void {
    expect(ContractShape::shape([['city' => 'A', 'name' => 'B'], ['name' => 'C', 'city' => 'D'], ['city' => null, 'name' => 'E']]))
        ->toBe([['city' => 'null', 'name' => 'string'], ['city' => 'string', 'name' => 'string']]);
});

it('keeps the shape when only values change, and changes it when a key is renamed or a type changes', function (): void {
    $shape = ContractShape::shape(contractProvider());
    $changedValues = contractProvider();
    $changedValues['name'] = 'Another Name';
    $changedValues['specialties'] = ['neurology'];
    $renamed = contractProvider();
    $renamed['full_name'] = $renamed['name'];
    unset($renamed['name']);
    $retyped = contractProvider();
    $retyped['id'] = 1;

    expect(ContractShape::shape($changedValues))->toBe($shape)
        ->and(ContractShape::shape($renamed))->not->toBe($shape)
        ->and(ContractShape::shape($retyped))->not->toBe($shape);
});
