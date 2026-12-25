<?php

declare(strict_types=1);

use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Tests\Fixtures\EchoController;

/**
 * An endpoint definition validates its parts and builds its URI.
 *
 * @command  vendor/bin/pest tests/Unit/EndpointDefinitionTest.php
 */

/**
 * A definition for the tests, with any argument overridden.
 *
 * @param  array<string, mixed>  $overrides  Constructor arguments by name.
 * @return EndpointDefinition The definition.
 */
function endpointDefinition(array $overrides = []): EndpointDefinition
{
    /** @var array{key: string, version: string, set: string, path: string, action: class-string} $arguments */
    $arguments = [...['key' => 'set.items', 'version' => 'v1', 'set' => 'my-set', 'path' => 'items', 'action' => EchoController::class], ...$overrides];

    return new EndpointDefinition(...$arguments);
}

it('builds the URI from the version, set and path, trimming slashes from the path', function (): void {
    expect(endpointDefinition(['path' => '/items/{id}/'])->uri())->toBe('v1/my-set/items/{id}');
});

it('serves an empty path at the set root', function (): void {
    expect(endpointDefinition(['path' => '/'])->uri())->toBe('v1/my-set');
});

it('upper-cases the method and defaults it to GET', function (): void {
    expect(endpointDefinition()->method)->toBe('GET')
        ->and(endpointDefinition(['method' => 'post'])->method)->toBe('POST');
});

it('defaults the description to empty', function (): void {
    expect(endpointDefinition()->description)->toBe('')
        ->and(endpointDefinition(['description' => 'Items.'])->description)->toBe('Items.');
});

it('leaves the throttle and cache time to the configured defaults unless given', function (): void {
    expect(endpointDefinition()->throttlePerMinute)->toBeNull()
        ->and(endpointDefinition()->cacheTtl)->toBeNull()
        ->and(endpointDefinition(['throttlePerMinute' => 1, 'cacheTtl' => 0]))
        ->throttlePerMinute->toBe(1)
        ->cacheTtl->toBe(0);
});

it('compares route parameters by position, not by name', function (): void {
    // Expect the same signature for parameters named differently
    expect(endpointDefinition(['path' => 'items/{id}'])->signature())
        ->toBe(endpointDefinition(['path' => 'items/{item}'])->signature())
        ->toBe('GET v1/my-set/items/{}');
});

it('names itself by key, method and URI', function (): void {
    expect(endpointDefinition()->describe())->toBe('[set.items] GET v1/my-set/items');
});

it('refuses an empty key', function (): void {
    endpointDefinition(['key' => ' ']);
})->throws(InvalidArgumentException::class, 'needs a non-empty key');

it('refuses a version or set that is not one URL segment', function (string $argument, string $value): void {
    endpointDefinition([$argument => $value]);
})->with([
    'version with a slash' => ['version', 'v1/v2'],
    'empty set' => ['set', ''],
    'set with a space' => ['set', 'my set'],
])->throws(InvalidArgumentException::class, 'which is not a single URL segment');

it('accepts letters, digits, dots, dashes and underscores in a segment', function (): void {
    expect(endpointDefinition(['version' => 'v1.2', 'set' => 'Set_2-b'])->uri())->toBe('v1.2/Set_2-b/items');
});

it('refuses an action that is not a class', function (): void {
    endpointDefinition(['action' => 'App\\Missing\\Controller']);
})->throws(InvalidArgumentException::class, 'names the action [App\\Missing\\Controller], which is not a class');

it('refuses a throttle below one request a minute', function (): void {
    endpointDefinition(['throttlePerMinute' => 0]);
})->throws(InvalidArgumentException::class, 'has the throttle [0]');

it('refuses a negative cache time', function (): void {
    endpointDefinition(['cacheTtl' => -1]);
})->throws(InvalidArgumentException::class, 'has the cache time [-1]');

it('is current unless deprecated, and keeps a deprecation moment and sunset', function (): void {
    // Deprecate with a moment and a sunset
    $deprecatedAt = new DateTimeImmutable('2026-12-01T00:00:00Z');
    $sunset = new DateTimeImmutable('2027-06-30T00:00:00Z');
    $definition = endpointDefinition(['deprecated' => $deprecatedAt, 'sunset' => $sunset]);

    expect(endpointDefinition())->deprecated->toBeFalse()->sunset->toBeNull()
        ->and($definition)->deprecated->toBe($deprecatedAt)->sunset->toBe($sunset)
        ->and(endpointDefinition(['deprecated' => true, 'sunset' => $sunset]))->deprecated->toBeTrue();
});

it('refuses a sunset on an endpoint that is not deprecated', function (): void {
    endpointDefinition(['sunset' => new DateTimeImmutable('2027-06-30T00:00:00Z')]);
})->throws(InvalidArgumentException::class, 'has a sunset date but is not deprecated');

it('watches no collection unless given', function (): void {
    expect(endpointDefinition()->watches)->toBe([]);
});

it('keeps each watched collection once, in the order given', function (): void {
    expect(endpointDefinition(['watches' => ['people', 'clinical_locations', 'people', 'Pages2']])->watches)
        ->toBe(['people', 'clinical_locations', 'Pages2']);
});

it('refuses a watched collection that is not a handle, naming it', function (mixed $handle, string $named): void {
    expect(fn (): EndpointDefinition => endpointDefinition(['watches' => ['people', $handle]]))
        ->toThrow(InvalidArgumentException::class, "The clinical API endpoint [set.items] watches [{$named}], which is not a collection handle.");
})->with([
    'an empty string' => ['', ''],
    'a path' => ['people/staff', 'people/staff'],
    'a space' => ['clinical locations', 'clinical locations'],
    'a hyphen' => ['clinical-specializations', 'clinical-specializations'],
    'a leading digit' => ['9people', '9people'],
    'a leading underscore' => ['_people', '_people'],
    'a double underscore' => ['clinical__locations', 'clinical__locations'],
    'a trailing underscore' => ['people_', 'people_'],
    'a number' => [5, 'int'],
    'null' => [null, 'null'],
]);

it('watches no taxonomy unless given', function (): void {
    expect(endpointDefinition()->watchesTaxonomies)->toBe([]);
});

it('keeps each watched taxonomy once, in the order given, apart from the watched collections', function (): void {
    $definition = endpointDefinition(['watches' => ['people'], 'watchesTaxonomies' => ['certifications', 'portals', 'certifications', 'Tags2']]);

    expect($definition->watchesTaxonomies)->toBe(['certifications', 'portals', 'Tags2'])
        ->and($definition->watches)->toBe(['people']);
});

it('refuses a watched taxonomy that is not a handle, naming it', function (mixed $handle, string $named): void {
    expect(fn (): EndpointDefinition => endpointDefinition(['watchesTaxonomies' => ['portals', $handle]]))
        ->toThrow(InvalidArgumentException::class, "The clinical API endpoint [set.items] watches the taxonomy [{$named}], which is not a taxonomy handle.");
})->with([
    'an empty string' => ['', ''],
    'a hyphen' => ['membership-organizations', 'membership-organizations'],
    'a leading digit' => ['9portals', '9portals'],
    'a number' => [5, 'int'],
]);

it('declares no allowed keys unless given', function (): void {
    expect(endpointDefinition()->allowedKeys)->toBeNull();
});

it('reads allowed keys as a tree: null for a scalar key, a subtree for an object key', function (): void {
    expect(endpointDefinition(['allowedKeys' => ['id', 'locations' => ['name', 'geo' => ['lat', 'lng']], 'tags' => []]])->allowedKeys)
        ->toBe(['id' => null, 'locations' => ['name' => null, 'geo' => ['lat' => null, 'lng' => null]], 'tags' => []]);
});

it('refuses an allowed key that is not a key name or a key name with a list, naming where', function (array $allowedKeys, string $where): void {
    expect(fn (): EndpointDefinition => endpointDefinition(['allowedKeys' => $allowedKeys]))
        ->toThrow(InvalidArgumentException::class, "The clinical API endpoint [set.items] declares an allowed key {$where} that is neither a key name nor a key name with a list of its keys.");
})->with([
    'an empty name' => [[''], 'at the top level'],
    'a number' => [[5], 'at the top level'],
    'a named scalar' => [['id' => 'string'], 'at the top level'],
    'a nested empty name' => [['locations' => ['geo' => ['']]], 'under [locations.geo]'],
]);

it('refuses an allowed key declared twice, naming where', function (array $allowedKeys, string $message): void {
    expect(fn (): EndpointDefinition => endpointDefinition(['allowedKeys' => $allowedKeys]))
        ->toThrow(InvalidArgumentException::class, "The clinical API endpoint [set.items] declares the allowed key {$message}.");
})->with([
    'as a scalar and an object' => [['id', 'id' => ['x']], '[id] twice at the top level'],
    'twice as a scalar, nested' => [['locations' => ['name', 'name']], '[name] twice under [locations]'],
]);

it('wraps the response in the envelope and serves below the prefix unless told otherwise', function (): void {
    expect(endpointDefinition())
        ->envelope->toBeTrue()
        ->route->toBeNull()
        ->and(endpointDefinition()->servedPath('api'))->toBe('api/v1/my-set/items')
        ->and(endpointDefinition()->servedPath(''))->toBe('v1/my-set/items');
});

it('serves an endpoint with its own route there, whatever the prefix, trimming its slashes', function (): void {
    $definition = endpointDefinition(['route' => '/wp-json/wp/v2/provider/{id}/', 'envelope' => false]);

    expect($definition)
        ->envelope->toBeFalse()
        ->route->toBe('wp-json/wp/v2/provider/{id}')
        ->and($definition->servedPath('api'))->toBe('wp-json/wp/v2/provider/{id}')
        ->and($definition->servedPath(''))->toBe('wp-json/wp/v2/provider/{id}')
        ->and($definition->uri())->toBe('v1/my-set/items');
});

it('compares and names an endpoint with its own route by that route, apart from any URI below the prefix', function (): void {
    expect(endpointDefinition(['route' => 'v1/my-set/items/{id}'])->signature())->toBe('GET /v1/my-set/items/{}')
        ->not->toBe(endpointDefinition(['path' => 'items/{id}'])->signature())
        ->and(endpointDefinition(['route' => 'wp-json/wp/v2/provider'])->describe())->toBe('[set.items] GET /wp-json/wp/v2/provider');
});

it('refuses a route that is not a path of URL segments and route parameters, naming it', function (string $route): void {
    expect(fn (): EndpointDefinition => endpointDefinition(['route' => $route]))
        ->toThrow(InvalidArgumentException::class, 'has the route ['.trim($route, '/').'], which is not a path of URL segments and route parameters.');
})->with([
    'empty' => ['/'],
    'a space' => ['wp json/provider'],
    'an empty segment' => ['wp-json//provider'],
    'a query' => ['wp-json/provider?x=1'],
    'an unclosed parameter' => ['wp-json/provider/{id'],
    'a parameter inside a segment' => ['wp-json/provider-{id}'],
]);

it('compares served paths with route parameters blanked, below the prefix or at its own route', function (): void {
    expect(endpointDefinition(['path' => 'items/{id}'])->servedSignature('api'))->toBe('GET api/v1/my-set/items/{}')
        ->toBe(endpointDefinition(['route' => 'api/v1/my-set/items/{other}'])->servedSignature('api'))
        ->and(endpointDefinition(['route' => 'wp-json/x/{id}'])->servedSignature(''))->toBe('GET wp-json/x/{}');
});
