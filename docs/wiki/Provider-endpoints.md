The add-on ships one endpoint set, `find-a-doc`, the provider data the UAMS Health app reads. This page lists its paths, its settings, every field of its payload, and what the payload deliberately leaves out.

## Paths

| Method and path | Key | Answers |
| --- | --- | --- |
| `GET /api/v1/find-a-doc/providers` | `find-a-doc.providers.index` | Every provider eligible for a clinical profile and searchable. |
| `GET /api/v1/find-a-doc/providers/{provider}` | `find-a-doc.providers.show` | One such provider by entry id, or a 404 with `{"message": "Provider not found or not available."}`. |

The index lists the providers in no defined order. A provider localized to several sites appears once: under the origin entry's `id` when the origin is available, otherwise under one available localization's. The show answers that `id`, and also answers an available localization by its own.

A provider is a published `people` entry, not marked "Editors Only", that passes the eligibility rules of `uams-web/aether-clinical` and is searchable by `uams-web/aether-people`'s rules. The payload names every field it emits, so a field no public page shows (email, telephone, fax, the Epic and Workday identifiers) never appears.

Both endpoints watch the collections a provider's payload and eligibility read (`people`, `clinical_locations`, `clinical_specializations`, `clinical_conditions`, `clinical_expertise`, `clinical_services`, `patient_types`, `departments` and `service_lines`), so a change to an entry in any of them clears the cached index (see [Clearing the cache](Reference.md#responses)). They also watch the taxonomies whose term titles the payload names (`certifications`, `membership_organizations`, `portals`, `specialties`, `education_organizations`, `credentials` and `residency_years`), so a renamed or deleted term clears it too.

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
| `languages` | list of objects | Each spoken language as `{code, name}`: the stored code and its English name, or the code again when it names no language. |
| `patient_types` | list of objects | The patient types the provider sees, each a linked entry. |
| `appointments.accepting_new_patients` | boolean | Whether the provider is accepting new patients. |
| `appointments.referral_required` | boolean | Whether a referral is required. |
| `appointments.eligible` | boolean | Whether the provider takes appointments; always `false` for a resident. |
| `appointments.second_opinion` | boolean | Whether the provider gives second opinions. |
| `appointments.primary_care` | boolean | Whether the provider is a primary care provider. |
| `portal` | object or null | The patient portal of the first published location, as `{name, url}`; `null` when that location names none. |
| `is_resident` | boolean | Whether the trainee type is resident. |
| `portrait.headshot` | string or null | The stored path of the 3:4 headshot asset, not a URL. |
| `portrait.wide` | string or null | The stored path of the 16:9 portrait asset, not a URL. |
| `biography.clinical_short` | string or null | The short clinical biography, as HTML. |
| `biography.clinical` | string or null | The clinical biography, as HTML. |
| `biography.academic` | string or null | The academic biography, as HTML. |
| `biography.research` | string or null | The research biography, as HTML. |
| `clinical_focus` | string or null | The clinical focus, as HTML. |
| `media.video_url` | string or null | The clinical video's URL. |
| `media.podcast_guest_name` | string or null | The name the provider appears under as a UAMS Health Talk podcast guest. |
| `education` | list of objects | Each education and training row as `{type, school, degree, specialty, description}`, education first; `type` is the row's set handle, such as `post_secondary` or `medical_residency`. |
| `boards` | list of strings | The board certifications, by term title. |
| `associations` | list of strings | The professional associations, by term title. |
| `academic.appointments` | list of objects | The faculty appointments, each `{department, title}`. |
| `academic.leadership_roles` | list of objects | The academic leadership roles, each `{department, title}`. |
| `research.interests` | string or null | The research interests as entered. |
| `research.profile_url` | string or null | The research profile's URL. |
| `research.publications` | list of strings | The selected publications' citations, in stored order. |
| `research.pubmed_author_id` | string or null | The PubMed author id. |
| `locations` | list of objects | The clinical locations, each a linked entry. |
| `expertise` | list of objects | The areas of expertise, each a linked entry. |
| `conditions` | list of objects | The conditions treated, each a linked entry. |
| `treatments` | list of objects | The treatments and services, each a linked entry. |
| `regions` | list of strings | The region slugs of the provider's locations, each once, as `uams-web/aether-clinical` computes them. |

An empty string is answered as `null`, and a list with no values as `[]`. A linked entry is `{id, slug, title, url}`, in stored order, and only a published entry not marked "Editors Only" is listed; its `url` is `null` when the entry has no public page.

## Left out on purpose

The payload names each field it answers and never passes the entry through, so a field added to `people` is not served until this page and the payload both change. Never answered:

- identifiers: the Epic SER id and the Workday ids;
- contact details: email, telephone and fax;
- hometown, death fields, and the human-resources and separation fields.

None of these is shown on a public page; the NPI, gender and the profile fields above are, so they are served. The portrait is answered as its stored asset paths, not URLs, until the app's needs are settled. The inventory of which fields the public site shows is in the decision log (`docs/DECISIONS.md`, #45). The add-on's contract assertions refuse the contact fields and the Epic and Workday ids at any depth in any endpoint's payload, including under a prefix such as `physician_email`; see [Contract tests](Reference.md#contract-tests).

## Settings

The set reads `config('find_a_doc_api.<key>')` once when the add-on boots. A host's own `config/find_a_doc_api.php` is read as before.

| Key | Values | Default | Environment variable | Effect |
| --- | --- | --- | --- | --- |
| `version` | one URL segment | `v1` | none | The paths' version segment and the response's `version`. |
| `index_cache_ttl` | seconds, `0` for none | `300` | `FIND_A_DOC_API_INDEX_CACHE_TTL` | How long the index is cached. The show is not cached. |
| `rate_limit_per_minute` | a whole number | `60` | `FIND_A_DOC_API_RATE_LIMIT` | Requests a client may make to either endpoint each minute. |

A value of the wrong type falls back to its default, and so does a version that is not one URL segment and a rate limit below 1. A negative cache time is read as `0`.
