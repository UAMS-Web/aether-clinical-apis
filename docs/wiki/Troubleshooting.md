One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The site fails to boot with an `EndpointRegistrationException`](#the-site-fails-to-boot-with-an-endpointregistrationexception)
- [An endpoint's URL answers the site's page, or a 404](#an-endpoints-url-answers-the-sites-page-or-a-404)
- [An endpoint answers data that has since changed](#an-endpoint-answers-data-that-has-since-changed)
- [Fixed](#fixed)

## The site fails to boot with an `EndpointRegistrationException`

Every request, and every Artisan command, fails with a message naming the endpoints involved, such as:

```text
The clinical API endpoint [clinics.locations.index] GET v2/clinics/locations reuses the key of [clinics.locations.index] GET v1/clinics/locations. Give each endpoint its own key.
```

**Cause:** the registry refuses a second endpoint with a key already registered, a second endpoint with the same method and path, an endpoint whose method is not `GET`, and an endpoint registered after the add-on has booted. Each message says which. A new version registered under the old version's key, as above, gives the first.

**Fix:** give each endpoint its own key, and its own path or version. A new version of an endpoint is a second registration with its own key and `version`; see [Register an endpoint](Register-an-endpoint.md#4-change-it-without-breaking-the-app). Register from a service provider's `register()` method, not `boot()` or a route file.

## An endpoint's URL answers the site's page, or a 404

**Cause:** the endpoint has no route, so the request falls through to the site's routes. Either it is not registered (its provider is not loaded, or it registers too late), or it is registered but the routes are cached from before it was added: with cached routes the add-on mounts nothing, and the cache keeps the endpoints that existed when it was made.

**Fix:** run `php artisan clinical-apis:list`. If the endpoint is missing, list its provider in `bootstrap/providers.php` and register from `register()`. If it is listed, run `php artisan route:cache` again, or `route:clear`.

## An endpoint answers data that has since changed

**Cause:** the payload is cached for the endpoint's cache time, and the change fired no event that clears it: the entry is in a collection the endpoint does not `watch`, the term is in a taxonomy it does not watch, a file was edited on disk, or a scheduled date passed while Statamic's scheduled task was not running.

**Fix:** add every collection the handler reads to `watches`, and every taxonomy whose terms it reads to `watchesTaxonomies`. To clear by hand, run `php artisan clinical-apis:cache-clear <key>`, or without a key to clear every endpoint. A CDN in front of the site keeps its own copy for the response's `max-age`.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.
