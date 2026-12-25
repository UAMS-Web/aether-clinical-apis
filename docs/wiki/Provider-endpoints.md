The add-on ships one endpoint set, `find-a-doc`, the provider data the UAMS Health app reads. This page lists its paths, its settings, every field of its payload, and what the payload deliberately leaves out.

## Paths

| Method and path | Key | Answers |
| --- | --- | --- |
| `GET /api/v1/find-a-doc/providers` | `find-a-doc.providers.index` | Every provider eligible for a clinical profile and searchable. |
| `GET /api/v1/find-a-doc/providers/{provider}` | `find-a-doc.providers.show` | One such provider by entry id, or a 404 with `{"message": "Provider not found or not available."}`. |

The index lists the providers in no defined order. A provider localized to several sites appears once: under the origin entry's `id` when the origin is available, otherwise under one available localization's. The show answers that `id`, and also answers an available localization by its own.

A provider is a published `people` entry, not marked "Editors Only", that passes the eligibility rules of `uams-web/aether-clinical` and is searchable by `uams-web/aether-people`'s rules. The payload names every field it emits, so a field no public page shows (email, telephone, fax, the Epic and Workday identifiers) never appears.

Both endpoints watch `people`, `clinical_locations` and `clinical_specializations`, the collections a provider's payload and eligibility read, so a change to an entry in any of them clears the cached index (see [Clearing the cache](Reference.md#responses)).

**While `uams-web/aether-clinical` serves them.** That add-on serves the same two paths itself, and while its provider is loaded and it still ships its Find a Doc controllers, this add-on registers neither endpoint, so each path keeps one route. Once a release of it removes them, this add-on's endpoints answer at the same paths with the same JSON, with no change here.

## Payload

Each provider is one object. The index answers a list of them as `data`; the show answers one.

| Field | Type | Holds |
| --- | --- | --- |
| `id` | string | The `people` entry's id, which the show takes as `{provider}`. |
| `slug` | string or null | The entry's slug. |
| `url` | string or null | The public profile's absolute URL, on the host the request named when the site's URL is relative (see [caching](Reference.md#responses)). |
| `name.full` | string or null | The display name, as the public profile renders it. |
| `name.full_with_credentials` | string or null | The display name followed by the credentials. |
| `name.short_with_prefix` | string or null | The short name with its prefix, such as `Dr. Doe`. |
| `name.prefix` | string or null | The prefix alone. |
| `credentials` | list of strings | The credentials, in stored order. |
| `clinical_title` | string or null | The clinical title, resolved by `uams-web/aether-clinical`. |
| `specialties` | list of strings | The slugs of the linked `clinical_specializations` entries, in stored order; a link to a missing entry is dropped. |
| `service_line` | list of strings | The service-line values, in stored order. |
| `pronouns` | string or null | The pronouns as entered. |
| `gender` | string or null | The gender as stored: `Female`, `Male` or `Other`. The public provider list filters on it. |
| `npi` | string or null | The National Provider Identifier, as its digits. The public profile carries it for the patient-survey ratings. |
| `appointments.accepting_new_patients` | boolean | Whether the provider is accepting new patients. |
| `appointments.referral_required` | boolean | Whether a referral is required. |
| `is_resident` | boolean | Whether the trainee type is resident. |
| `portrait.headshot` | string or null | The stored path of the 3:4 headshot asset, not a URL. |
| `portrait.wide` | string or null | The stored path of the 16:9 portrait asset, not a URL. |

An empty string is answered as `null`, and a list with no values as `[]`.

## Left out on purpose

The payload names each field it answers and never passes the entry through, so a field added to `people` is not served until this page and the payload both change. Never answered:

- identifiers: the Epic SER id and the Workday ids;
- contact details: email, telephone and fax;
- hometown, death fields, and the human-resources and separation fields.

None of these is shown on a public page; the NPI and gender are, so both are served. The inventory of which fields the public site shows is in the decision log (`docs/DECISIONS.md`, #45). The add-on's contract assertions refuse the contact fields and the Epic and Workday ids at any depth in any endpoint's payload, including under a prefix such as `physician_email`; see [Contract tests](Reference.md#contract-tests).

## Settings

The set reads `config('find_a_doc_api.<key>')` once when the add-on boots. A host's own `config/find_a_doc_api.php` is read as before.

| Key | Values | Default | Environment variable | Effect |
| --- | --- | --- | --- | --- |
| `version` | one URL segment | `v1` | none | The paths' version segment and the response's `version`. |
| `index_cache_ttl` | seconds, `0` for none | `300` | `FIND_A_DOC_API_INDEX_CACHE_TTL` | How long the index is cached. The show is not cached. |
| `rate_limit_per_minute` | a whole number | `60` | `FIND_A_DOC_API_RATE_LIMIT` | Requests a client may make to either endpoint each minute. |

A value of the wrong type falls back to its default, and so does a version that is not one URL segment and a rate limit below 1. A negative cache time is read as `0`.
