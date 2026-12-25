# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-10-14: Started from the add-on template (repository setup)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template`. It starts with the template's copy of the synced files, which gets no updates until the repository is added to the sync in `UAMS-Web/uams-claude-skills`. It has no `LICENSE`, and `composer.json` has no `license` field.

**Why.** The template is itself a sync target (`UAMS-Web/uams-claude-skills#466`), so "Use this template" copies what its last sync left, and the first sync of the new repository brings those copies up to date. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Rejected.** Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/uams-statamic#261`.

## 2026-12-05: A template repository skips the wiki currency check (#134)

**Decision.** `publish-wiki.yml` runs `check-wiki-current.mjs` before publishing, except where `github.event.repository.is_template` is true.

**Why.** The template's `docs/wiki/` pages are skeletons that hold placeholder text on purpose, so the check would fail every publish there. A generated repository is not a template, so its copy of the workflow runs the check with no edit. If the field were ever absent from the event, the check would run, which fails the publish and leaves the wiki as it was.

**Rejected.** A condition on the repository name: a rename of the template's name through a generated repository's files could carry the skip into it. Filling in the skeletons so that they pass: the placeholder text is what an add-on replaces. Removing the step from the template's copy: the add-ons would not inherit it.

**Companion.** `UAMS-Web/statamic-addon-template#134`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (#197)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as every repository of the organization does.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is 6.43 or later. Under `^6.35`, only the `Compatibility (lowest statamic/cms)` job installed the older releases, resolving to the oldest one the constraint allowed; every other job and `composer.lock` ran 6.43.

**Rejected.** Keeping `^6.35`: it promised compatibility with 6.35 through 6.42, which only the lowest-version job installed and no site of the organization runs, while the patched and deployed releases are 6.43 or later.

**Companion.** `UAMS-Web/statamic-addon-template#197`.

## 2026-12-14: Pest also runs on Windows (#201)

**Decision.** The chain's `pest` job runs on `windows-latest` as well as `ubuntu-latest` (`windows-jobs: pest`). No job runs on macOS, and every other job stays on Linux. Add-ons already generated from the template keep their own workflow.

**Why.** Two failures of parallel Pest workers happen only on Windows (`UAMS-Web/aether-logo-list#89`, `UAMS-Web/aether-multisite-forms#126`), and Ubuntu cannot reproduce either.

**Rejected.** Linux only, which leaves both guards untested where they matter. Windows and macOS legs: no failure that only macOS shows is on record.

**Companion.** `UAMS-Web/statamic-addon-template#201`.

## 2026-12-23: `aether-clinical-apis` starts from the add-on template at `1c96701` (UAMS-Web/aether-clinical-apis#1)

**Decision.** This repository was generated from `UAMS-Web/statamic-addon-template` at `1c96701`, and the entries above this one are the template's, carried over as its record. The package is `uams-web/aether-clinical-apis`, its namespace `UAMSWeb\Aether\ClinicalApis` (no family level), and its display name `Aether Clinical APIs`. The template's README tests that pinned the template's own README text are removed; the ones that pin the floors, the package name, the license, the anchors and the linked files stay.

**Why.** The lifecycle skill starts every add-on from the template and records the revision it started from. No other package maps a `UAMSWeb\Aether\Clinical...` family prefix that this add-on would have to sit under, so the product level alone is enough.

**Rejected.** Keeping the template-only README tests: they assert the template's set-up instructions, which an add-on's README does not carry.

**Companion.** `UAMS-Web/aether-clinical-apis#1`.

## 2026-12-23: The provider endpoint set keeps the `find_a_doc_api` configuration keys (#4)

**Decision.** The add-on's own configuration is `config/clinical_apis.php`, merged under `clinical_apis` and published under the tag `aether-clinical-apis-config`. It holds only the defaults every endpoint set starts from: `route_prefix` (`api`), `rate_limit_per_minute` (60) and `cache_ttl` (300 seconds). The provider endpoint set keeps reading the existing `find_a_doc_api` keys that `uams-web/aether-clinical` defines (`version`, `index_cache_ttl`, `rate_limit_per_minute`) and the environment variables behind them (`FIND_A_DOC_API_INDEX_CACHE_TTL`, `FIND_A_DOC_API_RATE_LIMIT`), unchanged in name and meaning.

**Why.** Sites already set those keys and variables for the provider API the UAMS Health app reads. Keeping them means a site that moves the endpoints to this add-on changes no configuration, and the provider set's contract stays where it is until the payload question in #12 is decided.

**Rejected.** Moving the provider settings under `clinical_apis` (for example `clinical_apis.sets.providers.*`): every site would have to rename its keys and variables in step with the move, for no change in behavior. Naming the config file after the add-on's handle (`aether-clinical-apis`), which Statamic would merge on its own: the ticket names `clinical_apis` as the key the endpoint sets read, so the provider merges and publishes the file itself.

**Companion.** None.

## 2026-12-23: `config.platform` declares `ext-gd`, `ext-xmlreader` and `ext-zip` (#4)

**Decision.** `composer.json` declares `ext-gd`, `ext-xmlreader` and `ext-zip` in `config.platform`, beside the PHP pin, so Composer installs the lock on a PHP without those extensions.

**Why.** `uams-web/aether-clinical` pulls in `maatwebsite/excel`, whose `phpoffice/phpspreadsheet` requires `ext-gd`, `ext-xmlreader` and `ext-zip` (and `phpoffice/wmf` `ext-gd`); no other locked package requires those three. The chain's `pest` job on `windows-latest` installs PHP through `setup-php` with no extension list, and that PHP lacked `gd` and then `zip`, so `composer install` refused the lock and the job failed before Pest ran. Nothing this add-on runs or tests reads a spreadsheet or an image. `config.platform` applies only to this repository's own installs: a host that requires the add-on resolves against its own PHP.

**Rejected.** Dropping the Windows Pest leg, which would undo the entry above on Pest running on Windows. Installing `gd` on the runner, which needs an extensions input the chain does not have yet (`UAMS-Web/uams-ci-workflows#206`); when it ships, that input replaces this entry.

**Companion.** None.

## 2026-12-23: The add-on is MIT licensed, ahead of UAMS legal's decision (#22)

**Decision.** `aether-clinical-apis` is MIT licensed: a `LICENSE` file with the MIT text, copyright 2026 UAMS Web Services (the `authors` entry in `composer.json`), and `"license": "MIT"` in `composer.json`. The README's License section names it and links the file, and `tests/Unit/ReadmeTest.php` and `tests/Unit/SubmissionReadinessTest.php` pin both.

**Why.** Josh ruled on 2026-12-23 that the Aether add-ons are MIT licensed, and a public package needs a declared license. The file can change if UAMS legal decides otherwise in `UAMS-Web/uams-statamic#261`, which no longer gates this.

**Rejected.** Waiting for UAMS legal before declaring a license.

**Companion.** `UAMS-Web/aether-sso#25`, which set the same pattern.

## 2026-12-23: Registered endpoints are mounted while the add-on boots and moved ahead of every earlier route (#5)

**Decision.** Packages register `EndpointDefinition`s with the `ClinicalApiRegistry` (or the `ClinicalApi` facade) from their providers' `register()` methods. The add-on's provider mounts them in its own `boot()`, before calling Statamic's, and then closes the registry, so a later registration throws. The mounter adds a GET route per endpoint under the `api` group and a `throttle` limit, then rebuilds the router's route collection with the endpoints first. With the routes cached it mounts nothing. The registry is a container singleton by its `#[Singleton]` attribute, not a binding in `register()`.

**Why.** Laravel answers with the first route that matches. The host's `routes/web.php` and Statamic's own front-end catch-all load in `booted` callbacks, after every provider's `boot()`, so mounting in `boot()` puts the endpoints ahead of them; moving them to the front of the collection also puts them ahead of a greedy route a provider added before the add-on booted. Every provider's `register()` has run by then, so no endpoint is missed. A binding in `register()` would drop a registry a provider registered before the add-on had already filled.

**Rejected.** Mounting from `bootAddon()`, which Statamic runs from a `booted` callback, after the host's routes have loaded. Relying on load order alone without the reorder, which a provider registered before the add-on can defeat. Mounting from `$app->booted()` registered in `register()`, which runs after the providers boot but still depends on callback order and gains nothing over `boot()`.

**Companion.** None.

## 2026-12-24: One dispatcher answers every endpoint, with Laravel's error shape and RFC deprecation headers (#6)

**Decision.** Every mounted endpoint's route is answered by `EndpointDispatcher`, which calls the definition's handler, wraps the data it returns as `{"version": ..., "data": ...}`, caches that data with `Cache::remember` under a key of set, version, endpoint key and a hash of the route parameters for the endpoint's cache time, and sets `Cache-Control: max-age=<seconds>, public` on a cached endpoint's response. A handler that returns a response instead of data is answered as it is and never cached. Errors are `{"message": "..."}`, from `EndpointResponse::notFound()`, `unavailable()` or `error()`, or from Laravel rendering a thrown exception; an `AcceptJson` middleware ahead of the `api` group makes every endpoint request ask for JSON so the rendering is never HTML. A definition takes `deprecated` (`true` or the moment) and `sunset`; responses carry `Deprecation` (`@<Unix time>` per RFC 9745, or `true`) and `Sunset` (an HTTP date per RFC 8594).

**Why.** A dispatcher sees the handler's return value before Laravel turns it into a response, so it can cache data rather than a response object, tell data from an error, and wrap only data; a middleware sees only the finished response. `{"message": ...}` is what the provider endpoints in `uams-web/aether-clinical` already answer for a missing provider, through `abort(404)`, so the mobile app reads errors from ported and new endpoints alike. The dispatcher reads the cache time from the registry on each request, so the route action carries only the endpoint's key and a cached route list cannot hold a stale cache time.

**Rejected.** A middleware wrapping each handler's response, which cannot tell a handler's own `JsonResponse` from data and would cache response objects. A new error envelope such as `{"version", "error": {...}}`, which would change what the app reads for the provider endpoints. Requiring a moment for `deprecated`, which RFC 9745's date-only header would need: the ticket asks only that a definition can be marked deprecated, so `true` sends the earlier draft's `Deprecation: true`.

**Companion.** None.


## 2026-12-24: The Find a Doc provider set registers only once `uams-web/aether-clinical` stops serving it (#7)

**Decision.** The add-on ports the Find a Doc provider repository, payload transformer and two endpoints from `uams-web/aether-clinical` 0.18.0 and registers them as the `find-a-doc` set: `GET api/v1/find-a-doc/providers` (`find-a-doc.providers.index`) and `GET api/v1/find-a-doc/providers/{provider}` (`find-a-doc.providers.show`). Its provider registers the set in its own `boot()`, just before it mounts the endpoints, and skips it while `uams-web/aether-clinical`'s provider is loaded and that package still ships `ProviderIndexController`. The set reads `config/find_a_doc_api.php`, with the same keys and environment variables, once when the add-on boots: `version` is the path's version segment and the response's `version`, `index_cache_ttl` the index's cache time (the show is not cached, as before), and `rate_limit_per_minute` the throttle of both.

**Why.** Laravel keeps one route per method and URI, the later one, so registering the set while `uams-web/aether-clinical` still registers the same two routes would leave whichever add-on booted second serving the path, decided by provider order rather than by intent. Whether that add-on's provider is loaded is known only once every provider has registered, which is why the set registers from `boot()` rather than `register()`. Testing the shipped controller as well as the provider lets the set take over on its own once a release of `uams-web/aether-clinical` removes its copy, with no change here.

**Changed from the old endpoints.** The responses' JSON is byte-identical for the same entries, and the 404 is the same `{"message": "Provider not found or not available."}`. Three details differ. The index is cached under the registry's key (`clinical_apis:find-a-doc:v1:find-a-doc.providers.index:<hash>`) instead of `find_a_doc_api:v1:providers`, and its response carries `Cache-Control: max-age=300, public`. The configuration is read at boot rather than on each request, which a host's configuration, fixed per process, does not notice. And `version` now moves the path as well as the response's `version`: the old routes were fixed at `api/v1` whatever it said. The shipped value is `v1` and no environment variable sets it, so the paths do not change. A version that is not one URL segment, and a rate limit below 1 (which an empty `FIND_A_DOC_API_RATE_LIMIT` gives), fall back to `v1` and 60, since a definition refuses them and the refusal would stop the host booting; the old routes answered every request 429 at a limit of 0. Every error is now `{"message": ...}` as JSON whatever the request's `Accept` header, where the old routes rendered an HTML page for a request that did not ask for JSON, and added the trace with `APP_DEBUG` on. The show also leaves out a published person whose date keeps them private (scheduled or expired), as the index already did; the old show served them. Both now judge the status per entry rather than through a status query, which Statamic cannot run when the `people` collection does not exist: a host without one gets an empty index and a 404 show instead of a 500 (#27).

**Rejected.** Registering from `register()`, which cannot yet know whether the other add-on's provider will load. Testing only for the provider, which would keep the set off for good once that add-on drops its routes but stays installed for its eligibility rules. Testing for a route at the same URI, which depends on that add-on having booted first. A fixed `v1` path with the configured version only in the body, which would need a second version on the definition for no current use.

**Companion.** `UAMS-Web/aether-clinical#307` removes that add-on's copy, and must delete `ProviderIndexController` in the same release that stops registering the routes, or neither add-on serves the paths; until then it serves both. `UAMS-Web/aether-clinical#306` fixes the show there to leave out a scheduled or expired person, as here.

## 2026-12-24: An endpoint's cached responses are cleared by replacing a cache generation in its key (#8)

**Decision.** An endpoint definition takes `watches`, a list of collection handles. Every cache key carries the endpoint's cache generation, a random token kept under `clinical_apis:generation:<key>` with no expiry. A listener on `EntrySaved`, `EntryDeleted` and `EntryScheduleReached` gives a new token to every endpoint watching the entry's collection, and `php artisan clinical-apis:cache-clear [key]` does the same for every endpoint or one. The Find a Doc endpoints watch `people`, `clinical_locations` and `clinical_specializations`.

**Why.** Replacing the token needs only `get` and `forever`, which every Laravel store has, so the file and database stores, which cannot tag, are supported. The responses cached under the old token are never read again, and the cache time stays the upper bound when no event fires. **Accepted cost:** the file and database stores delete an expired item only when its key is read, so the responses a clear leaves behind stay on those stores until the cache is flushed; the wiki reference says so and recommends a scheduled flush or an evicting store. The token is random rather than a counter, and a token the store lost is replaced by a new one rather than by a default, so an eviction or a flush can only clear an endpoint's responses, never bring an older response back. Unpublishing is a save, and `EntryScheduleReached` covers an entry whose date passes, which is the event Statamic's own search index listens for.

**Rejected.** Cache tags, which the file and database stores (Laravel's defaults) do not support. A key index per endpoint (a stored list of the keys to delete), which needs a read-modify-write that two concurrent requests can race, losing a key that then outlives the clear. A counter for the generation, or an empty default before the first clear, either of which a lost token turns back into a value an older response may still be cached under.

**Companion.** None.

## 2026-12-24: `clinical-apis:list` filters by version with `--api-version` (#9)

**Decision.** The command that lists the registered endpoints takes `--api-version=<version>` to show one version, with `--json` for scripts. Its JSON carries the same columns as the table plus `watches` and `description`, with the cache time and throttle resolved against the configured defaults.

**Why.** #9 named the filter `--version`, but Artisan's application defines a global `--version` (`-V`) option, and a command that defines its own fails when it runs with `An option named "version" already exists.` The resolved values are what a request gets (with the routes cached, the prefix and throttle are as of the last `route:cache`, which the wiki says), which is what a reader of the list needs to know.

**Rejected.** `--version`, which collides with Artisan's own option. A positional version argument, which reads as an endpoint key next to `clinical-apis:cache-clear <key>`.

**Companion.** None.

## 2026-12-24: Contract assertions ship in `src/Testing`, with a nested `allowedKeys` list and a type-only snapshot (#10)

**Decision.** An endpoint definition takes `allowedKeys`, a nested list: a bare name for a scalar or a list of scalars, `'name' => [...]` for an object or a list of objects with those keys. The trait `AssertsClinicalApiContract`, in `src/Testing` so a host's suite autoloads it, asserts a payload's keys against that list, asserts no key named in `ContractShape::DENIED_KEYS` appears at any depth (in any case), and asserts the payload's shape against a stored JSON snapshot of key names and value types. The first and third assertions also run the denylist. A missing snapshot is written and the assertion fails. A snapshot is compared structurally, not as text: a list records one shape merged from its elements, integers and floats are both `number`, and a null or an empty list matches any recorded type.

**Why.** A list payload and an object payload read the same way under one nested form, which keeps a provider-style declaration short. Case-insensitive matching catches `NPI` and `Email`. Writing a missing snapshot but failing means a snapshot is never trusted before someone has read it. Comparing structurally keeps "a changed value does not fail" true for the values CMS content produces: an empty field, a null, and a whole-number float, which the response encodes without its fraction. Responses are decoded with objects kept as objects, so an object keyed `"0"` is not taken for a list. The assertion logic lives in `ContractShape`, a plain class, so it is tested without PHPUnit's assertion classes, which PHPUnit marks internal.

**Rejected.** Enforcing `allowedKeys` when a request is answered, which #10 leaves out of scope. A snapshot of values, which fails on every content edit. Comparing snapshots as exact text, which failed on an emptied list, a nulled field, and `4.0` encoded as `4`. Passing on a missing snapshot, which lets a first run record a leaked key as the contract.

**Companion.** None.

## 2026-12-24: A change a `v1` client could break on is a `v2` registration; the guide's code is the tested code (#11)

**Decision.** An endpoint's version is a promise about its payload and path. A change that every client of the version keeps working through ships in the same version: an added key (with `allowedKeys` and the snapshot updated), a different value of the same type, a faster or cached answer. A change a client could break on is registered as a new version beside the old one, with its own key: a removed, renamed or moved key, a changed type or meaning, a changed path, route parameter or set of records served, or a status code the endpoint did not answer before. The old version is marked `deprecated` with a `sunset` and removed once the sunset has passed and the app no longer reads it. The wiki guide's worked example is extracted from the page by the tests (each PHP block marked `<!-- guide-example -->`) and run as a host would load it, and the provider page's field table is compared with a live payload.

**Why.** The app in people's hands keeps reading the version it was built against, and JSON clients ignore a key they do not read, so only a removal or a change can break one. Testing the page's own code, rather than a copy of it, means the guide cannot drift without a red test.

**Rejected.** Treating an added key as breaking, which would make every new field a new version. Keeping the guide's example in a fixture file and quoting it, which needs a second check that the quote matches.

**Companion.** None.

## 2026-12-24: A prune command deletes the endpoints' expired responses, from a store of their own on the file store (#31)

**Decision.** `clinical_apis.cache_store` (`CLINICAL_APIS_CACHE_STORE`) names the cache store the endpoints' responses and cache generations are kept in, the application's default when unset. `php artisan clinical-apis:cache-prune`, scheduled by the host, deletes the endpoints' expired items from that store. On the database store it deletes the expired rows whose key begins with the store's prefix and `clinical_apis:`, so the table may be shared. On the file store it deletes the expired files of the store's directory, and fails, naming the reason, when that store is the application's default or its directory is, holds or sits inside another configured file store's directory or lock directory. On any other store it does nothing, since those stores drop expired items themselves.

**Why.** The file and database stores delete an expired item only when its key is read, and a cleared response's key never is. Deleting only expired items keeps live responses, which a flush would drop. A database row carries its key, so the endpoints' rows can be picked out of a shared table. A cache file carries only its expiry, so only a directory the endpoints have to themselves can be pruned without deleting another package's items.

**Rejected.** A scheduled flush of a dedicated store, which drops live responses with the dead ones and, on a shared database table, the whole application cache. Deleting the previous generation's keys at clear time, which reaches only an endpoint with no route parameters. Pruning every expired file of the default store, which deletes items that are not the endpoints'. A key index per endpoint, for the race the #8 entry describes.

**Companion.** None.

## 2026-12-24: A temporary WordPress-shaped provider set, at the WordPress paths with no envelope (#44, deciding #12)

**Decision.** An endpoint definition takes `envelope` (default `true`) and `route` (default none). With `envelope` false the data is answered as it is; with a `route` the endpoint is served at that whole path instead of `{route_prefix}/{version}/{set}/{path}`. Two definitions served at the same method and path are refused when the endpoints are mounted, once the prefix can be read, since a route can equal another endpoint's prefixed path. The add-on registers two such endpoints, `wordpress.providers.index` at `/wp-json/wp/v2/provider` (a bare list of post objects, with WordPress's paging parameters and `X-WP-Total` headers) and `wordpress.providers.show` at `/wp-json/wp/v2/provider/{id}`, serving the providers the `v1` set exposes in the UAMSWP-Find-a-Doc plugin's shape. A record imported from WordPress keeps its WordPress id; one made in Statamic gets 10^12 plus 40 bits of the SHA-1 of its entry id. The set is temporary and is removed once the app reads `v1`. The hostname cutover is out of scope.

**Why.** #12 chose a compatibility endpoint so the shipped app needs no change, which means its exact paths, its bare list, its ids and its headers. Both options are off by default, so no existing endpoint's response changes. The whole list is cached under the index's key and both handlers read it, so the watched collections still clear it and a single post does not rebuild every provider.

**Rejected.** Serving the WordPress shape inside the envelope, which the app cannot read. A separate router outside the registry, which would lose the throttle, the route ordering, the watches and `clinical-apis:list`. Hashing the whole entry id into an integer past 2^53, which a JavaScript client cannot read exactly.

**Companion.** None.

## 2026-12-24: The WordPress-shaped set serves `physician_npi` and `physician_gender`; `v1` is unchanged here (#44)

**Decision.** `provider_meta` carries `physician_npi` and `physician_gender` as WordPress does. The `v1` payload and `ContractShape::DENIED_KEYS` do not change in this ticket; whether `v1` serves them is #45.

**Why.** Gender is a public facet that filters the provider list on the public provider-finder site. The NPI is publicly exposed to fetch patient-survey star ratings. Both are in the public NPPES record. The earlier `v1` exclusion came from a general no-personal-data rule (`UAMS-Web/uams-statamic-archive#1043`, `#1484`, and #10 here) that never listed fields with a reason; the general rule since given is that anything public on profiles or facets is not excluded. Nothing else `v1` leaves out (email, telephone, fax, the Epic and Workday ids) is served.

**Gap.** `ContractShape::DENIED_KEYS` matches whole key names, so a prefixed key such as `physician_npi` or `physician_email` passes the denylist unnoticed. This set's own test pins its shape and asserts the other private values never appear in the body; the denylist itself is #45's.

**Rejected.** Leaving the two keys out, which breaks the app's gender filter and ratings. Adding them to `v1` in the same change, which is #45's decision.

**Companion.** None.

## 2026-12-24: Cached responses are keyed on the request's root URL, not built from `app.url` (#46)

**Decision.** `EndpointCacheKey::for()` takes the root URL Statamic builds the request's absolute links on (`URL::makeAbsolute('/')`), so each host a request names gets its own cached copy, with links on that host. Links are not rebuilt from `app.url`.

**Why.** The host application decided in `UAMS-Web/uams-statamic-archive#2873` that it refuses unknown hosts and that links then follow the requested address; its `TrustHosts` middleware does both, and it serves more than one domain. Keying on the root keeps that behavior through the cache, so the first request after a clear no longer decides the host every client sees. The host's trusted hosts bound how many copies a response can have.

**Rejected.** Building every cached link from `app.url`: it would hand clients of the site's other domains links on the main domain, against the host's recorded decision.

**Companion.** None.

## 2026-12-24: `v1` serves the NPI and gender; the denylist keeps only fields no public page shows (#45)

**Decision.** A provider field the public UAMS Health site shows is not excluded from the API. `v1` adds `npi` and `gender` (both additive, so `v1` keeps its number under #11). `ContractShape::DENIED_KEYS` drops `npi` and `gender`, adds `fax` and the four Workday ids, and now matches a key that ends in a denied name after an underscore, which closes the gap #44 recorded (`physician_email` is denied as `email` is). The other public fields that `v1` lacks are #52's.

**Inventory.** Read on 2026-12-24 from the plugin that renders the public site, `UAMS-Web/UAMSWP-Find-a-Doc` at `5531bdca6dc43859fbf3aac785a5a4ed916a618d`. A direct fetch of `uamshealth.com` pages is refused (`403`), so each reading cites the template that prints the field. Facet sources live in FacetWP's database settings, so a facet is matched to its field by name.

| Field (WordPress handle) | Where it is public | Source | In `v1` |
| --- | --- | --- | --- |
| Name, degree (`physician_first_name`, `_middle_name`, `_last_name`, `_pedigree`, `_degree`) | profile, list card, JSON-LD, REST | `templates/single-physicians/provider-name.php`, `templates/loops/physician-card.php` | `name.*`, `credentials` |
| Clinical title (`physician_title`) | profile, card, REST | `templates/single-physicians/clinical-titles.php` | `clinical_title` |
| Gender (`physician_gender`) | list facet `physician_gender`, REST | `templates/archive-physicians.php:37`, `includes/class.fad-rest-provider.php:177` | `gender`, added |
| NPI (`physician_npi`) | profile `data-npi` attribute (ratings), REST | `templates/single-physicians/locations-ratings-and-schema.php:211`, `includes/class.fad-rest-provider.php:196` | `npi`, added |
| Accepting new patients, referral required (`physician_accepting_patients`, `_referral_required`) | profile, REST | `templates/single-physicians/jump-links.php` | `appointments.*` |
| Portrait (`_thumbnail_id`) | profile, card, JSON-LD, REST | `templates/loops/physician-card.php` | `portrait.*` (paths) |
| Languages, patient types, second opinion, primary care, eligible appointments, portal | profile and facets `physician_language`, `patient_types`, `primary_care`; REST | `templates/archive-physicians.php:32-38`, `jump-links.php` | no: #52 |
| Biographies, clinical focus, video, podcast | profile, card, REST | `templates/single-physicians/clinical-info.php` | no: #52 |
| Education, boards, associations, academic appointment, title and biography | profile, REST | `templates/single-physicians/academic-info.php` | no: #52 |
| Research biography, interests, profile link, publications, PubMed author id | profile, REST | `templates/single-physicians/research-info.php` | no: #52 |
| Locations, expertise, conditions, treatments, region | profile, card, facets `locations`, `physician_areas_of_expertise`, `conditions`, `treatments_procedures`, `provider_region`; JSON-LD | `templates/archive-physicians.php:33-40`, `locations-and-meta.php` | no: #52 |

Excluded, because no public page shows them:

| Field | Where it is read instead | Denied key |
| --- | --- | --- |
| Contact details: email, telephone, fax, mobile, SMS (`physician_contact_information`) | a directory-export template that is not registered, and an export that needs `manage_options` | `email`, `telephone`, `fax` |
| Epic SER id (`physician_pid`) | an unregistered MyChart template and an admin-only export | `epic_ser_id` |
| Workday ids (`physician_workday_*`) | admin validation only (`includes/class.fad-acf-identifiers.php`) | `uams_workday_id`, `workday_universal_id`, `workday_employee_id`, `workday_contingent_worker_id`, `workday_student_id` |
| Hometown, death, human-resources and separation fields | not read: the `v1` payload does not name them | none |

`pronouns` stays in `v1`: WordPress stores no pronouns field (it derives one from gender), and the `people` entry stores them as entered.

**Why.** The rule given on 2026-12-24: anything publicly exposed on the provider or people profile, or as a provider-list facet, is not excluded. The earlier exclusion came from a general no-personal-data rule that never listed fields. Matching a suffix after an underscore catches the WordPress-style prefixed names without denying a longer word that only ends in a denied name (`voicemail`).

**Rejected.** Adding every public field to `v1` in this change: each needs its own mapping and tests, and none is read by the app from `v1` yet; #52 carries them. Matching any key that contains a denied name, which would deny unrelated keys such as `emails_sent`.

**Companion.** None. The app reads the WordPress-shaped set, which already carries both fields.

## 2026-12-25: `v1` serves the public profile fields, read as the WordPress-shaped set reads them (#52)

**Decision.** The `v1` provider payload adds every public field #45's inventory listed as missing from `v1`, except the portrait URL. Each is an added key, so `v1` keeps its number (#11). Added: `languages`, `patient_types`, `appointments.eligible`, `appointments.second_opinion`, `appointments.primary_care`, `portal`, `biography.*`, `clinical_focus`, `media.*`, `education`, `boards`, `associations`, `academic.appointments` (the faculty appointments, which carry the academic title), `academic.leadership_roles`, `research.*`, `locations`, `expertise`, `conditions`, `treatments` and `regions`. The readers move out of `WordPressProviderMeta` into `ProviderProfileValues`, which both sets call, so the two payloads read each field one way; each set only shapes the result. The endpoints also watch the collections the new fields name: `clinical_conditions`, `clinical_expertise`, `clinical_services`, `patient_types`, `departments` and `service_lines`.

**Shapes.** `v1` answers structured values where the WordPress set answers display strings: a language is `{code, name}`, a linked entry is `{id, slug, title, url}`, an education row keeps its set handle as `type`, a role is `{department, title}`. An empty value is `null` and an empty list `[]`, as for the fields before. `appointments.eligible` is `false` for a resident whatever is stored, as the WordPress set and the public profile have it. `regions` reads the value `uams-web/aether-clinical` computes and never stores, and flattens the two shapes a location's region is stored in.

**Left out.** The portrait as a URL. `portrait.*` stays the stored asset paths: which rendition and size the app wants, and on which host, is the app team's call, and no app reads `v1` yet.

**Accepted gap, closed by #57.** A taxonomy term the payload names (a board, an association, a portal) was not watched, since a watch named a collection, so a renamed term reached the cached index only when it expired (`index_cache_ttl`, 300 seconds by default). The WordPress set had the same gap since #44. A language is not a term: its name comes from a code list, so it needs no watch.

**Rejected.** Answering `v1` in the WordPress set's display strings: the app would parse joined lists back apart, and a title change would silently change a key's meaning. Keeping a second set of readers in the transformer: the two payloads would drift the first time one reader is fixed.

## 2026-12-25: An endpoint watches taxonomies as well as collections; the provider endpoints watch the terms they name (#57)

**Decision.** `EndpointDefinition` takes `watchesTaxonomies`, a list of taxonomy handles held to the same rule as `watches`. A new listener, `ClearTermWatchingEndpointCaches`, clears every endpoint watching a term's taxonomy on `TermSaved` and `TermDeleted`. A localized term saves and deletes through its term, so those two events cover every site. Both provider sets watch `certifications`, `membership_organizations`, `portals`, `specialties`, `education_organizations`, `credentials` and `residency_years`, the taxonomies whose term titles either payload names. `clinical-apis:list --json` prints them as `watches_taxonomies`.

**Why.** #52's accepted gap: a renamed board, association or portal stayed in the cached index until it expired.

**Rejected.** Widening `watches` to take `taxonomy::handle` strings: one list would mean two kinds of handle, and an existing caller's validation message would change. Clearing every endpoint on any term save: an endpoint that reads no terms would lose its cache on every taxonomy edit.
