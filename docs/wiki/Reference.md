The add-on's settings live in `config/clinical_apis.php`, read as `config('clinical_apis.<key>')`. They are the defaults every endpoint set starts from. Publish a copy to the host's `config/` directory with `php artisan vendor:publish --tag=aether-clinical-apis-config`. Keys left out of a published copy keep their defaults.

| Key | Values | Default | Environment variable | Effect |
| --- | --- | --- | --- | --- |
| `route_prefix` | a URL segment, no slashes | `api` | `CLINICAL_APIS_ROUTE_PREFIX` | The segment every endpoint is served under. |
| `rate_limit_per_minute` | a whole number | `60` | `CLINICAL_APIS_RATE_LIMIT` | Requests a client may make each minute, for an endpoint set with no limit of its own. |
| `cache_ttl` | seconds, `0` for none | `300` | `CLINICAL_APIS_CACHE_TTL` | How long a response is cached, for an endpoint set with no time of its own. |
| `cache_store` | a store in `config/cache.php` | the application's default store | `CLINICAL_APIS_CACHE_STORE` | The cache store the responses are kept in. See [pruning](#pruning-cleared-responses). |

The Find a Doc provider endpoints keep their own settings; see [Provider endpoints](Provider-endpoints.md#settings).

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

A worked example, with versioning rules, is the guide [Register an endpoint](Register-an-endpoint.md). A package registers its endpoints from its service provider's `register()` method, through the `ClinicalApi` facade (`UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi`). Each endpoint is an `EndpointDefinition`:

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
| `watchesTaxonomies` | a list of taxonomy handles | none | The taxonomies the endpoint reads terms from. Saving or deleting a term in one of them, on any site, clears the endpoint's cached responses. |
| `envelope` | `true` or `false` | `true` | Whether the data is answered as `{"version": ..., "data": ...}`; `false` answers it as it is. |
| `route` | a whole path, with `{parameters}` | none | Serves the endpoint at this path instead of `{route_prefix}/{version}/{set}/{path}`, for a path another system fixed, such as `wp-json/wp/v2/provider`. |

The endpoint is served at `{route_prefix}/{version}/{set}/{path}`, or at its `route`, behind the `api` middleware group and a `throttle` limit, ahead of the host's own routes, so a greedy front-end route such as `{entry}/{section}` cannot answer its URL.

The registry refuses, with an `EndpointRegistrationException` naming every endpoint involved:

- a second endpoint with a key already registered;
- a second endpoint with the same method and path, even with its route parameters named differently, or with a `route` equal to another's path below the prefix (refused when the endpoints are mounted);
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

**Caching.** With a cache time above zero, the data is kept in the cache store `cache_store` names (the application's default store when unset) under a key built from the set, the version, the endpoint's key, the request's root URL and its route parameters, so each of those is cached separately.

**Links follow the requested host.** Under a site whose URL is relative (`/`), Statamic builds an absolute link on the root URL of the request, `Host` header included. The root URL is part of the key, so a response cached for one host is never served to another: each host reads links on its own address. The add-on does not choose which hosts are served; the host application's trusted hosts decide that, and each host it accepts holds its own cached copy. A site whose URL is absolute builds the same links for every host. A repeat request within the cache time does not call the handler, and the response carries `Cache-Control: max-age=<seconds>, public`. With a cache time of `0` the handler answers every request. An error response or a thrown exception is never cached.

**Clearing the cache.** Each endpoint's key also carries a cache generation, a random token kept in the same store with `forever` (ten years on the database store) and made the first time the endpoint is asked for. Clearing an endpoint gives it a new token, and so does the store losing the token, so the next request calls the handler and the responses cached before are never read again. This needs only `get` and `forever` from the store, so it works with every Laravel cache store, the file and database stores included, which cannot tag.

**What happens to the responses a clear leaves behind depends on the store.** Redis and Memcached evict them at their cache time. The file and database stores delete an expired item only when its key is read, and a cleared response's key never is, so each clear leaves one file or row per cached request until something deletes it. On those stores, schedule `clinical-apis:cache-prune` (below).

An endpoint is cleared:

- when an entry in a collection it `watches` is saved (publishing and unpublishing are saves), deleted, or reaches its scheduled date (`EntryScheduleReached`, fired by Statamic's scheduled task);
- when a term in a taxonomy it `watchesTaxonomies` is saved or deleted;
- by `php artisan clinical-apis:cache-clear`, which clears every registered endpoint, for a deploy;
- by `php artisan clinical-apis:cache-clear <key>`, which clears the one endpoint registered under the key and exits `1`, naming it, when none is.

A change that fires no event (a file edited on disk, an entry whose date passes while Statamic's schedule is not running) is still bounded by the cache time. A CDN or reverse proxy keeps its own copy for the `max-age` the response carries; clearing it is not handled here.

### Pruning cleared responses

`php artisan clinical-apis:cache-prune` deletes the endpoints' expired responses from the file or database store, and nothing else: a live response, the cache generations (which never expire) and the rest of the application's cache stay. A cleared response has expired once its cache time has passed since it was cached, so a run removes everything cleared at least that long before. Schedule it in the host, at least as often as entries change:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('clinical-apis:cache-prune')->hourly();
```

What it deletes depends on the store `cache_store` names:

| Store | What the command does |
| --- | --- |
| database | Deletes the expired rows whose key begins with the store's prefix and `clinical_apis:`. The table can be shared with the rest of the application. |
| file | Deletes the expired files of a store the endpoints have to themselves. A file does not record its key, so the command fails, naming the reason, on the application's default store or on a store whose directory is, holds or sits inside another configured file store's directory or lock directory. |
| any other | Prints that the store drops expired items itself, and exits `0`. |

On the file store, give the responses a store of their own in `config/cache.php` and name it in `CLINICAL_APIS_CACHE_STORE`:

```php
// config/cache.php, under 'stores'
'clinical_apis' => [
    'driver' => 'file',
    'path' => storage_path('framework/cache/clinical-apis'),
],
```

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
| `assertClinicalApiNoDeniedKeys($response)` | the payload holds a key named `email`, `telephone`, `fax`, `epic_ser_id`, `uams_workday_id`, `workday_universal_id`, `workday_employee_id`, `workday_contingent_worker_id` or `workday_student_id`, or ending in one of them after an underscore (`physician_email`), at any depth, in any case. |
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
- `--json` prints a JSON array with one object per endpoint: `key`, `set`, `version`, `method`, `path`, `cache_ttl`, `throttle_per_minute`, `deprecated`, `deprecated_at` and `sunset` (ISO 8601, or `null`), `watches`, `watches_taxonomies` and `description`. With no endpoints it prints `[]`.
- With no endpoints registered (or none of the version given) the table form says so. Either way the command exits `0`; an empty `--api-version=` exits `1`.
- The list reads the configuration in effect when it runs. With the routes cached, each route keeps the prefix and throttle it had when `route:cache` ran, so after changing either, run `route:cache` again for requests to match the list.

## Find a Doc provider endpoints

The endpoint set the add-on ships, its settings and every field of its payload are on [Provider endpoints](Provider-endpoints.md). The temporary WordPress-shaped copy of it, for the app until it reads `v1`, is on [WordPress provider endpoints](WordPress-provider-endpoints.md).
