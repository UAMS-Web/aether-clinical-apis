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
    return EndpointDefinition::allowedKeyTree('contract.test', $declared, '');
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
        [...contractProvider(), 'FAX' => '123'],
        [
            ...contractProvider(),
            'locations' => [['name' => 'Main', 'Telephone' => '501']],
            'portrait' => ['email' => 'x@example.test', 'meta' => ['uams_workday_id' => 'W1', 'epic_ser_id' => 'E1', 'workday_student_id' => 'S1']],
        ],
    ];

    expect(ContractShape::deniedPaths($payload))->toBe([
        '[0].FAX',
        '[1].locations[0].Telephone',
        '[1].portrait.email',
        '[1].portrait.meta.uams_workday_id',
        '[1].portrait.meta.epic_ser_id',
        '[1].portrait.meta.workday_student_id',
    ]);
});

it('names a key that ends in a denied name after an underscore, in any case', function (): void {
    expect(ContractShape::deniedPaths(['physician_email' => 'x', 'meta' => ['Provider_FAX' => '5', 'location_telephone' => '1']]))
        ->toBe(['physician_email', 'meta.Provider_FAX', 'meta.location_telephone']);
});

it('finds no denied key where a denied name is only a value, a prefix, or ends a name without an underscore', function (): void {
    expect(ContractShape::deniedPaths(['field' => 'email', 'emails_sent' => 1, 'list' => ['email', 'fax'], 'fax_note' => 'x', 'voicemail' => 1, 'n' => 5]))->toBe([])
        ->and(ContractShape::deniedPaths('email'))->toBe([]);
});

it('serves the NPI and gender, which the public site shows, and denies the fields it does not (#45)', function (): void {
    expect(ContractShape::DENIED_KEYS)->toBe([
        'email',
        'telephone',
        'fax',
        'epic_ser_id',
        'uams_workday_id',
        'workday_universal_id',
        'workday_employee_id',
        'workday_contingent_worker_id',
        'workday_student_id',
    ])
        ->and(ContractShape::deniedPaths(['npi' => '1', 'gender' => 'Female', 'physician_npi' => '1', 'physician_gender' => 'female']))->toBe([]);
});

it('gives each value its type, sorts object keys, and gives a list one merged element shape', function (): void {
    expect(json_encode(ContractShape::shape(['z' => 1, 'a' => 1.5, 'm' => 'x', 'b' => true, 'n' => null, 'list' => [1, 'two', 3.0, null], 'empty' => []])))
        ->toBe('{"a":"number","b":"bool","empty":[],"list":["number|string"],"m":"string","n":"null","z":"number"}')
        ->and(ContractShape::shape('text'))->toBe('string');
});

it('merges a list of objects into one shape holding every key, null giving way to a type', function (): void {
    $locations = [['city' => null, 'name' => 'B'], ['name' => 'C', 'city' => 'D', 'tags' => []], ['geo' => ['lat' => 1], 'tags' => ['x']], ['geo' => null, 'tags' => [], 'name' => 5]];

    expect(json_encode(ContractShape::shape($locations)))
        ->toBe('[{"city":"string","geo":{"lat":"number"},"name":"number|string","tags":["string"]}]')
        ->and(json_encode(ContractShape::shape([[1], ['a' => 1]])))->toBe('["mixed"]')
        ->and(json_encode(ContractShape::shape(['x', ['a' => 1]])))->toBe('["mixed"]');
});

it('reads a decoded JSON object keyed "0" as an object, not a list', function (): void {
    $payload = json_decode('{"name": {"0": "x"}, "tags": {}}', false);

    expect(json_encode(ContractShape::shape($payload)))->toBe('{"name":{"0":"string"},"tags":{}}')
        ->and(ContractShape::undeclaredPaths($payload, contractTree(['name', 'tags'])))->toBe(['name.0']);
});

/**
 * The stored form of a payload's shape, as a snapshot file reads back.
 *
 * @param  mixed  $payload  The payload.
 * @return mixed The shape, decoded without the associative flag.
 */
function contractStored(mixed $payload): mixed
{
    return json_decode(json_encode(ContractShape::shape($payload), JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
}

it('finds no mismatch when only values change, including to null, to an empty list, or to a whole-number float', function (): void {
    $stored = contractStored([...contractProvider(), 'rating' => 4.5]);
    $changed = [
        ...contractProvider(),
        'name' => null,
        'specialties' => [],
        'locations' => [['name' => 'Elsewhere', 'city' => null]],
        'portrait' => null,
        'rating' => 4,
    ];

    expect(ContractShape::mismatches($stored, $changed))->toBe([])
        ->and(ContractShape::mismatches($stored, [[...contractProvider(), 'rating' => 3.0], contractProvider() + ['rating' => 1]]))->not->toBe([])
        ->and(ContractShape::mismatches([$stored], [[...contractProvider(), 'rating' => 3.0], [...contractProvider(), 'rating' => 1]]))->toBe([]);
});

it('takes any value where the snapshot recorded null or an empty list', function (): void {
    $stored = contractStored(['note' => null, 'tags' => []]);

    expect(ContractShape::mismatches($stored, ['note' => ['a' => 1], 'tags' => [['x' => 1]]]))->toBe([]);
});

it('names a renamed, missing or added key, a changed type, and an object or list where the other was', function (): void {
    $stored = contractStored(contractProvider());
    $payload = contractProvider();
    $payload['full_name'] = $payload['name'];
    unset($payload['name']);
    $payload['id'] = 1;
    $payload['specialties'] = ['a' => 'cardiology'];
    $payload['locations'] = [['name' => 'Main', 'city' => 'Little Rock'], ['name' => 'North', 'city' => true]];
    $payload['portrait'] = ['url', 'alt'];

    expect(ContractShape::mismatches($stored, $payload))->toBe([
        'id: string in the snapshot, number now',
        'locations[1].city: string in the snapshot, bool now',
        'name: missing',
        'portrait: an object in the snapshot, a list now',
        'specialties: a list in the snapshot, an object now',
        'full_name: not in the snapshot',
    ]);
});

it('names a scalar where the snapshot recorded an object, and a type outside a recorded union', function (): void {
    expect(ContractShape::mismatches(contractStored(['a' => ['b' => 1]]), ['a' => 'x']))->toBe(['a: an object in the snapshot, string now'])
        ->and(ContractShape::mismatches(contractStored([1, 'x']), [true]))->toBe(['[0]: number|string in the snapshot, bool now'])
        ->and(ContractShape::mismatches(contractStored('x'), 5))->toBe(['the payload: string in the snapshot, number now']);
});

it('merges two non-empty lists into one element shape, and an object with a scalar or a list into mixed', function (): void {
    expect(json_encode(ContractShape::shape([['x'], [1, null]])))->toBe('[["number|string"]]')
        ->and(json_encode(ContractShape::shape([['a' => 1], 'x'])))->toBe('["mixed"]')
        ->and(json_encode(ContractShape::shape([['a' => 1], [1]])))->toBe('["mixed"]');
});

it("names an object's numeric keys when comparing with a snapshot", function (): void {
    $stored = json_decode('{"0": "string"}', false);

    expect(ContractShape::mismatches($stored, json_decode('{"1": "x"}', false)))->toBe(['0: missing', '1: not in the snapshot']);
});
