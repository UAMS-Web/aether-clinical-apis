The add-on's settings live in `config/clinical_apis.php`, read as `config('clinical_apis.<key>')`. They are the defaults every endpoint set starts from; the add-on ships no endpoint of its own yet. Publish a copy to the host's `config/` directory with `php artisan vendor:publish --tag=aether-clinical-apis-config`. Keys left out of a published copy keep their defaults.

| Key | Values | Default | Environment variable | Effect |
| --- | --- | --- | --- | --- |
| `route_prefix` | a URL segment, no slashes | `api` | `CLINICAL_APIS_ROUTE_PREFIX` | The segment every endpoint is served under. |
| `rate_limit_per_minute` | a whole number | `60` | `CLINICAL_APIS_RATE_LIMIT` | Requests a client may make each minute, for an endpoint set with no limit of its own. |
| `cache_ttl` | seconds, `0` for none | `300` | `CLINICAL_APIS_CACHE_TTL` | How long a response is cached, for an endpoint set with no time of its own. |

The provider endpoint set keeps its own settings, the `find_a_doc_api` keys that `uams-web/aether-clinical` defines (`docs/DECISIONS.md` records why).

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
| `action` | an invokable controller class | | Answers the request. |
| `description` | a string | empty | What the endpoint returns. |
| `method` | `GET` | `GET` | Any other method is refused. |
| `throttlePerMinute` | a whole number, 1 or more | `rate_limit_per_minute` | Requests a client may make each minute. |
| `cacheTtl` | seconds, `0` for none | `cache_ttl` | How long a response is cached. |

The endpoint is served at `{route_prefix}/{version}/{set}/{path}`, behind the `api` middleware group and a `throttle` limit, ahead of the host's own routes, so a greedy front-end route such as `{entry}/{section}` cannot answer its URL.

The registry refuses, with an `EndpointRegistrationException` naming every endpoint involved:

- a second endpoint with a key already registered;
- a second endpoint with the same method and path, even with its route parameters named differently;
- an endpoint whose method is not `GET`;
- an endpoint registered after the add-on has booted, which would never be served.

```php
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Facades\ClinicalApi;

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
```
