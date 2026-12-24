The add-on's settings live in `config/clinical_apis.php`, read as `config('clinical_apis.<key>')`. They are the defaults every endpoint set starts from. Publish a copy to the host's `config/` directory with `php artisan vendor:publish --tag=aether-clinical-apis-config`. Keys left out of a published copy keep their defaults.

| Key | Values | Default | Environment variable | Effect |
| --- | --- | --- | --- | --- |
| `route_prefix` | a URL segment, no slashes | `api` | `CLINICAL_APIS_ROUTE_PREFIX` | The segment every endpoint is served under. |
| `rate_limit_per_minute` | a whole number | `60` | `CLINICAL_APIS_RATE_LIMIT` | Requests a client may make each minute, for an endpoint set with no limit of its own. |
| `cache_ttl` | seconds, `0` for none | `300` | `CLINICAL_APIS_CACHE_TTL` | How long a response is cached, for an endpoint set with no time of its own. |

The Find a Doc provider endpoints keep their own settings; see [Find a Doc provider endpoints](#find-a-doc-provider-endpoints).

## Example

```php
// config/clinical_apis.php
return [
    'route_prefix' => 'api',
    'rate_limit_per_minute' => 120,
    'cache_ttl' => 300,
];
```

## Registering an endpoint

A package registers its endpoints from its service provider's `register()` method, through the `ClinicalApi` facade (`UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi`). Each endpoint is an `EndpointDefinition`:

| Argument | Values | Default | Effect |
| --- | --- | --- | --- |
| `key` | a non-empty string | | Identifies the endpoint; the route is named `clinical-apis.<key>`. |
| `version` | one URL segment | | The version segment, such as `v1`. |
| `set` | one URL segment | | The endpoint set segment, such as `find-a-doc`. |
| `path` | a path below the set, with `{parameters}` | | Where the endpoint is served below the set; empty serves the set's root. |
| `action` | an invokable class | | Returns the endpoint's data, or an error response (see below). |
| `description` | a string | empty | What the endpoint returns. |
| `method` | `GET` | `GET` | Any other method is refused. |
| `throttlePerMinute` | a whole number, 1 or more | `rate_limit_per_minute` | Requests a client may make each minute. |
| `cacheTtl` | seconds, `0` for none | `cache_ttl` | How long the endpoint's data is cached. |
| `deprecated` | `false`, `true`, or a `DateTimeInterface` | `false` | Marks the endpoint deprecated, from the given moment if there is one. |
| `sunset` | a `DateTimeInterface`, on a deprecated endpoint only | none | When the endpoint stops answering. |
| `allowedKeys` | a nested list of key names | none | The keys the payload may hold, for the contract tests below; not enforced when a request is answered. |
| `watches` | a list of collection handles | none | The collections the endpoint reads. Saving, deleting or reaching the scheduled date of an entry in one of them clears the endpoint's cached responses. |

The endpoint is served at `{route_prefix}/{version}/{set}/{path}`, behind the `api` middleware group and a `throttle` limit, ahead of the host's own routes, so a greedy front-end route such as `{entry}/{section}` cannot answer its URL.

The registry refuses, with an `EndpointRegistrationException` naming every endpoint involved:

- a second endpoint with a key already registered;
- a second endpoint with the same method and path, even with its route parameters named differently;
- an endpoint whose method is not `GET`;
- an endpoint registered after the add-on has booted, which would never be served.

```php
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointResponse;

public function register(): void
{
    // Served at /api/v1/find-a-doc/providers/{provider}
    ClinicalApi::register(new EndpointDefinition(
        key: 'find-a-doc.providers.show',
        version: 'v1',
        set: 'find-a-doc',
        path: 'providers/{provider}',
        action: ShowProvider::class,
        description: 'One provider by slug.',
    ));
}

// The handler returns data, or an error response
final class ShowProvider
{
    public function __invoke(string $provider): array|JsonResponse
    {
        $person = $this->repository->findEligible($provider);

        return $person === null
            ? EndpointResponse::notFound('Provider not found or not available.')
            : $this->transformer->toArray($person);
    }
}
```

## Responses

The handler returns the endpoint's data: an array, an `Arrayable`, or any value JSON can encode. Every endpoint answers it in the same envelope, with the definition's version:

```json
{"version": "v1", "data": {"slug": "jane-doe"}}
```

A handler that cannot answer returns an error from `UAMSWeb\Aether\ClinicalApis\Http\EndpointResponse` instead, whose body is `{"message": "..."}`:

| Helper | Status | Default message |
| --- | --- | --- |
| `EndpointResponse::notFound($message)` | 404 | `Not found.` |
| `EndpointResponse::unavailable($message)` | 503 | `Temporarily unavailable.` |
| `EndpointResponse::error($status, $message)` | the status given | none |

A handler may also throw, as with `abort(404, 'Provider not found.')`. Every endpoint request is answered as JSON whatever its `Accept` header, so a thrown error and a throttled request (429) also answer `{"message": "..."}`, never an HTML page.

**Caching.** With a cache time above zero, the data is kept in the application's default cache under a key built from the set, the version, the endpoint's key and the request's route parameters, so each of those is cached separately. A repeat request within the cache time does not call the handler, and the response carries `Cache-Control: max-age=<seconds>, public`. With a cache time of `0` the handler answers every request. An error response or a thrown exception is never cached.

**Clearing the cache.** Each endpoint's key also carries a cache generation, a random token kept in the same store with `forever` (ten years on the database store) and made the first time the endpoint is asked for. Clearing an endpoint gives it a new token, and so does the store losing the token, so the next request calls the handler and the responses cached before are never read again. This needs only `get` and `forever` from the store, so it works with every Laravel cache store, the file and database stores included, which cannot tag.

**What happens to the responses a clear leaves behind depends on the store.** Redis and Memcached evict them at their cache time. The file and database stores delete an expired item only when its key is read, and a cleared response's key never is, so each clear leaves one file or row per cached request until the cache is flushed (`php artisan cache:clear`). On those stores, schedule a flush or use an evicting store where entries change often.

An endpoint is cleared:

- when an entry in a collection it `watches` is saved (publishing and unpublishing are saves), deleted, or reaches its scheduled date (`EntryScheduleReached`, fired by Statamic's scheduled task);
- by `php artisan clinical-apis:cache-clear`, which clears every registered endpoint, for a deploy;
- by `php artisan clinical-apis:cache-clear <key>`, which clears the one endpoint registered under the key and exits `1`, naming it, when none is.

A change that fires no event (a file edited on disk, an entry whose date passes while Statamic's schedule is not running) is still bounded by the cache time. A CDN or reverse proxy keeps its own copy for the `max-age` the response carries; clearing it is not handled here.

**Deprecation.** A deprecated endpoint keeps answering, with a `Deprecation` header: `@<Unix time>` when `deprecated` is a moment (RFC 9745), `true` when it is only `true`. A `sunset` adds a `Sunset` header with that time as an HTTP date (RFC 8594). Error responses the handler returns carry the headers too; an error it throws does not.

## Contract tests

The mobile app reads these payloads and cannot be updated with the site, so a host's tests can pin each endpoint's response with `UAMSWeb\Aether\ClinicalApis\Testing\AssertsClinicalApiContract`. `use` it in a test case, or `uses(AssertsClinicalApiContract::class)` in a Pest file; it needs nothing else in a suite that boots the application.

**Declaring the keys.** `allowedKeys` names each key the payload may hold. A bare name allows a scalar or a list of scalars; `'name' => [...]` allows an object, or a list of objects, holding those keys. A list payload, such as an index, is read element by element:

```php
allowedKeys: ['id', 'name', 'specialties', 'locations' => ['name', 'city']],
```

| Assertion | Fails when |
| --- | --- |
| `assertClinicalApiAllowedKeys($response, 'set.key')` | the payload holds a key the endpoint's `allowedKeys` do not declare, naming each path (such as `locations[0].fax`). The second argument may also be a definition or a list in the same form. An endpoint with no `allowedKeys` fails. |
| `assertClinicalApiNoDeniedKeys($response)` | the payload holds `npi`, `email`, `telephone`, `epic_ser_id`, `uams_workday_id` or `gender` as a key name at any depth, in any case. |
| `assertClinicalApiMatchesSnapshot($response, $path)` | a key is renamed, missing or added, or a value's type differs from the stored JSON file, naming each path. The types are `string`, `number` (JSON does not tell an integer from a float), `bool`, an object or a list. A changed value does not fail it, nor does a null or an empty list. |

The first and third also run the denylist check. Each takes a response, read as the `data` of its envelope, or the payload as an array.

**Snapshots.** A snapshot records a list as one shape merged from all its elements, so a page of providers with different null fields records every key once. A missing snapshot file is written from the payload and the assertion fails, so a new snapshot is reviewed and committed before it guards anything; record it from a payload whose values are filled, since a key recorded as `null` or `[]` accepts any value later. To accept a changed shape, delete the file and run the test again. A relative path is read from the working directory, so pass `__DIR__.'/snapshots/providers.json'` or a `base_path()`.

## Listing the registered endpoints

`php artisan clinical-apis:list` prints every registered endpoint, whichever package registered it, in the order they were registered:

| Column | Holds |
| --- | --- |
| Key | The endpoint's key. |
| Set, Version, Method | Its segments and HTTP method. |
| Path | The URL path below the host, with the configured prefix, such as `/api/v1/find-a-doc/providers`. |
| Cache (s) | The cache time in effect: the definition's own, or `cache_ttl`. |
| Throttle (/min) | The requests a client may make each minute: the definition's own, or `rate_limit_per_minute`. |
| Deprecation | `current`, or `deprecated` with its moment and sunset when they are set. |

- `--api-version=v1` shows only that version's endpoints. The option is not `--version`, which Artisan takes for its own version.
- `--json` prints a JSON array with one object per endpoint: `key`, `set`, `version`, `method`, `path`, `cache_ttl`, `throttle_per_minute`, `deprecated`, `deprecated_at` and `sunset` (ISO 8601, or `null`), `watches` and `description`. With no endpoints it prints `[]`.
- With no endpoints registered (or none of the version given) the table form says so. Either way the command exits `0`; an empty `--api-version=` exits `1`.
- The list reads the configuration in effect when it runs. With the routes cached, each route keeps the prefix and throttle it had when `route:cache` ran, so after changing either, run `route:cache` again for requests to match the list.

## Find a Doc provider endpoints

The add-on ships one endpoint set, the provider endpoints the UAMS Health app reads:

| Method and path | Key | Answers |
| --- | --- | --- |
| `GET /api/v1/find-a-doc/providers` | `find-a-doc.providers.index` | Every provider eligible for a clinical profile and searchable. |
| `GET /api/v1/find-a-doc/providers/{provider}` | `find-a-doc.providers.show` | One such provider by entry id, or a 404 with `{"message": "Provider not found or not available."}`. |

A provider is a published `people` entry, not marked "Editors Only", that passes the eligibility rules of `uams-web/aether-clinical` and is searchable by `uams-web/aether-people`'s rules. The payload names every field it emits, so the NPI, email, telephone, worker identifiers and gender never appear.

Both endpoints watch `people`, `clinical_locations` and `clinical_specializations`, the collections a provider's payload and eligibility read, so a change to an entry in any of them clears the cached index (see *Clearing the cache* above).

**While `uams-web/aether-clinical` serves them.** That add-on serves the same two paths itself, and while its provider is loaded and it still ships its Find a Doc controllers, this add-on registers neither endpoint, so each path keeps one route. Once a release of it removes them, this add-on's endpoints answer at the same paths with the same JSON, with no change here.

The set reads `config('find_a_doc_api.<key>')` once when the add-on boots. A host's own `config/find_a_doc_api.php` is read as before.

| Key | Values | Default | Environment variable | Effect |
| --- | --- | --- | --- | --- |
| `version` | one URL segment | `v1` | none | The paths' version segment and the response's `version`. |
| `index_cache_ttl` | seconds, `0` for none | `300` | `FIND_A_DOC_API_INDEX_CACHE_TTL` | How long the index is cached. The show is not cached. |
| `rate_limit_per_minute` | a whole number | `60` | `FIND_A_DOC_API_RATE_LIMIT` | Requests a client may make to either endpoint each minute. |

A value of the wrong type falls back to its default, and so does a version that is not one URL segment and a rate limit below 1.
