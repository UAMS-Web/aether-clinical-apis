<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Clinical APIs
|--------------------------------------------------------------------------
|
| The defaults every endpoint set in the registry starts from. The service
| provider merges this file into the application's config under the key
| `clinical_apis`, so `config('clinical_apis.route_prefix')` reads it. The host
| publishes it to `config/clinical_apis.php` with:
|
|     php artisan vendor:publish --tag=aether-clinical-apis-config
|
| An endpoint set that already has settings of its own keeps them: the provider
| set reads the `find_a_doc_api` keys `uams-web/aether-clinical` defines.
|
*/

return [

    // The URL segment every endpoint is served under, without slashes: `api`
    // serves `/api/...`. Change it only together with every consumer's URLs.
    'route_prefix' => env('CLINICAL_APIS_ROUTE_PREFIX', 'api'),

    // Requests a client may make each minute before it is answered `429`, for an
    // endpoint set that sets no limit of its own.
    'rate_limit_per_minute' => (int) env('CLINICAL_APIS_RATE_LIMIT', 60),

    // Seconds a response is cached, for an endpoint set that sets no time of its
    // own. Edits become visible after at most this long. `0` turns caching off.
    'cache_ttl' => (int) env('CLINICAL_APIS_CACHE_TTL', 300),

    // The cache store, from `config/cache.php`, the endpoints' responses are kept
    // in; unset, the application's default store. On the file store, give them a
    // store with a directory of its own so `clinical-apis:cache-prune` can delete
    // the responses a clear leaves behind.
    'cache_store' => env('CLINICAL_APIS_CACHE_STORE'),

];
