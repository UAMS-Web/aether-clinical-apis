By the end of this page a host application serves a read-only clinical API endpoint of its own, `GET /api/v1/clinics/locations`, listing the published entries of a `clinic_locations` collection, with its cache cleared when an entry changes and its payload pinned by a contract test.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-clinical-apis#installation)) in a Statamic site. Every setting it uses is listed in the [Reference](Reference.md#registering-an-endpoint).

An endpoint is a registration and a handler. The add-on routes it, wraps what the handler returns in the response envelope, caches it, throttles it and marks it deprecated; the handler only finds the data and shapes it.

## 1. Write the handler

The handler is an invokable class. It receives the route's parameters by name and returns the payload: an array, an `Arrayable`, or any value JSON can encode. It names every key it returns, so a field added to the entry later never reaches the app by accident.

<!-- guide-example -->
```php
<?php

namespace App\ClinicalApis;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;

/**
 * The published clinic locations, by title.
 */
final class ListClinicLocations
{
    /**
     * @return list<array{id: string, slug: string, title: string, city: ?string}>
     */
    public function __invoke(): array
    {
        return Entries::whereCollection('clinic_locations')
            ->filter(fn (Entry $entry): bool => $entry->status() === 'published')
            ->sortBy(fn (Entry $entry): string => (string) $entry->get('title'))
            ->map(fn (Entry $entry): array => [
                'id' => (string) $entry->id(),
                'slug' => (string) $entry->slug(),
                'title' => (string) $entry->get('title'),
                'city' => $entry->get('city'),
            ])
            ->values()
            ->all();
    }
}
```

A handler that cannot answer returns an error response instead of data, such as `EndpointResponse::notFound('Location not found.')`; see [Responses](Reference.md#responses).

**Who decides which records are served.** Whether a person is eligible for a clinical profile is `uams-web/aether-clinical`'s rule, and whether a person is searchable is `uams-web/aether-people`'s. An endpoint that serves people calls those packages' services, as the [provider endpoints](Provider-endpoints.md) do, and never re-implements their rules, so the site and the app cannot disagree about who is shown.

## 2. Register it from a service provider

Register the endpoint from a service provider's `register()` method, so it is in the registry before the add-on boots and mounts its routes. A host's `App\Providers\AppServiceProvider` works as well as a provider of its own.

<!-- guide-example -->
```php
<?php

namespace App\Providers;

use App\ClinicalApis\ListClinicLocations;
use Illuminate\Support\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi;

final class ClinicApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Served at /api/v1/clinics/locations
        ClinicalApi::register(new EndpointDefinition(
            key: 'clinics.locations.index',
            version: 'v1',
            set: 'clinics',
            path: 'locations',
            action: ListClinicLocations::class,
            description: 'Every published clinic location.',
            cacheTtl: 600,
            watches: ['clinic_locations'],
            allowedKeys: ['id', 'slug', 'title', 'city'],
        ));
    }
}
```

List the provider in the host's `bootstrap/providers.php` if it is a new one. `php artisan clinical-apis:list` now shows the endpoint, and a request answers:

```json
{"version": "v1", "data": [{"id": "a1", "slug": "main-clinic", "title": "Main Clinic", "city": "Little Rock"}]}
```

**The envelope.** Every endpoint answers `{"version": ..., "data": ...}`, with the definition's version and the handler's payload; an error answers `{"message": ...}` with its status. Neither is configurable, so every endpoint reads the same to the app.

**Caching and watched collections.** `cacheTtl: 600` keeps the payload for ten minutes, and the response says so with `Cache-Control: max-age=600, public`. `watches` names the collections the handler reads: saving, deleting or reaching the scheduled date of an entry in `clinic_locations` clears the cached payload, so the next request reads the change. Watch every collection the payload reads, including ones it only follows a relationship into, and name in `watchesTaxonomies` each taxonomy whose terms it reads. Left out, `cacheTtl` and the throttle take the add-on's defaults (`cache_ttl` and `rate_limit_per_minute`).

## 3. Pin the payload with a contract test

The app cannot be updated with the site, so a host's tests should fail before a payload change reaches it. `allowedKeys` above declares the keys the payload may hold; a test asserts the response against it, against the add-on's denylist of personal-data keys, and against a snapshot of its shape:

<!-- guide-contract-test -->
```php
<?php

namespace Tests\Feature;

use Tests\TestCase;
use UAMSWeb\Aether\ClinicalApis\Testing\AssertsClinicalApiContract;

final class ClinicLocationsContractTest extends TestCase
{
    use AssertsClinicalApiContract;

    public function test_the_clinic_locations_payload_keeps_its_contract(): void
    {
        // Save at least one location with every field filled first, so the snapshot records each type
        $response = $this->getJson('/api/v1/clinics/locations')->assertOk();

        $this->assertClinicalApiAllowedKeys($response, 'clinics.locations.index');
        $this->assertClinicalApiMatchesSnapshot($response, __DIR__.'/snapshots/clinic-locations.json');
    }
}
```

The first run writes the snapshot and fails; read it, commit it and run the test again. The assertions are listed in the [Reference](Reference.md#contract-tests).

## 4. Change it without breaking the app

The app in people's hands keeps reading the version it was built against, so an endpoint's version is a promise about its payload and its path.

**Change `v1` in place** when every client that reads it keeps working:

- adding a key (update `allowedKeys` and the snapshot in the same change);
- a different value of the same type, such as a renamed clinic;
- a faster or cached answer.

**Register `v2`** when a client reading `v1` could break:

- removing or renaming a key, or moving it to another object;
- changing a value's type, or what it means (a slug where an id was);
- changing the path, a route parameter, or which records are served;
- a status code the endpoint did not answer before.

A new version is a second registration beside the first, with its own key; the old one keeps answering until its sunset, with `Deprecation` and `Sunset` headers that tell clients to move:

<!-- guide-example -->
```php
<?php

namespace App\Providers;

use App\ClinicalApis\ListClinicLocations;
use App\ClinicalApis\ListClinicLocationsV2;
use DateTimeImmutable;
use Illuminate\Support\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi;

final class ClinicApiVersionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // v1 keeps answering, deprecated, until its sunset
        ClinicalApi::register(new EndpointDefinition(
            key: 'clinics.locations.index',
            version: 'v1',
            set: 'clinics',
            path: 'locations',
            action: ListClinicLocations::class,
            watches: ['clinic_locations'],
            deprecated: new DateTimeImmutable('2027-01-04T00:00:00Z'),
            sunset: new DateTimeImmutable('2027-07-01T00:00:00Z'),
        ));

        // v2 nests the address, which v1 clients would not find
        ClinicalApi::register(new EndpointDefinition(
            key: 'clinics.locations.index.v2',
            version: 'v2',
            set: 'clinics',
            path: 'locations',
            action: ListClinicLocationsV2::class,
            watches: ['clinic_locations'],
            allowedKeys: ['id', 'slug', 'title', 'address' => ['city']],
        ));
    }
}
```

<!-- guide-example -->
```php
<?php

namespace App\ClinicalApis;

/**
 * The published clinic locations, with the city inside an address.
 */
final class ListClinicLocationsV2
{
    public function __construct(private readonly ListClinicLocations $v1) {}

    /**
     * @return list<array{id: string, slug: string, title: string, address: array{city: ?string}}>
     */
    public function __invoke(): array
    {
        return array_map(
            fn (array $location): array => [
                'id' => $location['id'],
                'slug' => $location['slug'],
                'title' => $location['title'],
                'address' => ['city' => $location['city']],
            ],
            ($this->v1)(),
        );
    }
}
```

Each endpoint is cached and cleared on its own, and `clinical-apis:list` shows both, the first marked deprecated. Once the sunset has passed and the app no longer reads `v1`, remove its registration.

## Go further

- [Reference](Reference.md): every argument of an endpoint definition, the responses, caching and the commands.
- [Provider endpoints](Provider-endpoints.md): the endpoint set the add-on ships, and every field it returns.
- [Troubleshooting](Troubleshooting.md): an endpoint that does not answer, or answers stale data.
