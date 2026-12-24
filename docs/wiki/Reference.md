The add-on's settings live in `config/clinical_apis.php`, read as `config('clinical_apis.<key>')`. They are the defaults every endpoint set starts from; no endpoint is served yet. Publish a copy to the host's `config/` directory with `php artisan vendor:publish --tag=aether-clinical-apis-config`. Keys left out of a published copy keep their defaults.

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
