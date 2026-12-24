<?php

declare(strict_types=1);

/**
 * The wiki's "Provider endpoints" page lists every field the provider payload
 * answers, and no field it does not.
 *
 * @command vendor/bin/pest tests/Integration/Docs/ProviderEndpointsPageTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
});

afterEach(function (): void {
    fadApiTearDown();
});

/**
 * The field paths of the page's payload table, in page order.
 *
 * @return list<string> Each path, such as `name.full`.
 */
function providerPageFields(): array
{
    $page = mustBeString(file_get_contents(dirname(__DIR__, 3).'/docs/wiki/Provider-endpoints.md'), 'the provider endpoints page');
    $section = mustBeString(preg_replace('/\A.*?^## Payload$(.*?)^## .*\z/ms', '$1', $page), 'the payload section');
    preg_match_all('/^\| `([a-z_.]+)` \|/m', $section, $matches);

    return $matches[1];
}

/**
 * The paths of a payload's values: an object's keys joined with dots, a list or a scalar a leaf.
 *
 * @param  array<array-key, mixed>  $payload  The decoded payload.
 * @return list<string> Each leaf's path.
 */
function providerPayloadFields(array $payload, string $prefix = ''): array
{
    $fields = [];
    foreach ($payload as $key => $value) {
        $path = $prefix.$key;
        $fields = [...$fields, ...(is_array($value) && ! array_is_list($value) ? providerPayloadFields($value, $path.'.') : [$path])];
    }

    return $fields;
}

it('lists every field of the provider payload, in the order the payload answers them', function (): void {
    fadApiPerson('p1', 'jane-doe', 'Jane', 'Doe');
    $data = $this->getJson('/api/v1/find-a-doc/providers/p1')->assertOk()->json('data');

    expect(is_array($data))->toBeTrue()
        ->and(providerPageFields())->toHaveCount(17)
        ->toBe(providerPayloadFields(is_array($data) ? $data : []));
});

it('names every provider_meta key on the WordPress provider endpoints page, in the order the payload answers them', function (): void {
    fadApiPerson('p1', 'jane-doe', 'Jane', 'Doe');
    $meta = mustBeArray($this->getJson('/wp-json/wp/v2/provider')->assertOk()->json('0.provider_meta'), 'provider_meta');

    // Every key the plugin's get_provider_meta() can answer, including the lists left out when empty
    $all = [...array_keys($meta), 'physician_education', 'physician_faculty_appointment', 'physician_academic_admin_role', 'physician_locations', 'physician_conditions', 'physician_treatments', 'physician_expertise', 'physician_pubmed'];

    $page = mustBeString(file_get_contents(dirname(__DIR__, 3).'/docs/wiki/WordPress-provider-endpoints.md'), 'the WordPress provider endpoints page');
    $section = mustBeString(preg_replace('/\A.*?^## `provider_meta`$(.*?)^## .*\z/ms', '$1', $page), 'the provider_meta section');
    preg_match_all('/^\| ((?:`[a-z_]+`(?:, )?)+) \|/m', $section, $rows);
    preg_match_all('/`([a-z_]+)`/', implode(' ', $rows[1]), $named);

    expect($named[1])->toEqualCanonicalizing(array_values(array_unique($all)))
        ->and(array_values(array_intersect($named[1], array_keys($meta))))->toBe(array_keys($meta));
});
