**Temporary.** The add-on serves the providers a second time, at the WordPress REST paths and in the shape the UAMSWP-Find-a-Doc plugin gives, so the UAMS Health app already in people's hands can read Statamic with no change. The set is retired, and this page removed, once the app reads [the `v1` provider endpoints](Provider-endpoints.md). Moving the app's hostname to Statamic is not part of this set.

## Paths

| Method and path | Key | Answers |
| --- | --- | --- |
| `GET /wp-json/wp/v2/provider` | `wordpress.providers.index` | A bare list of provider post objects, newest first. |
| `GET /wp-json/wp/v2/provider/{id}` | `wordpress.providers.show` | One provider's post object, the id read as a number (`004242` names post 4242), or a 404 with `{"code": "rest_post_invalid_id", "message": "Invalid post ID.", "data": {"status": 404}}`. |

The paths ignore `route_prefix`, and neither response is wrapped in `{"version", "data"}`: each definition sets `route` and turns `envelope` off (see [Registering an endpoint](Reference.md#registering-an-endpoint)). The providers are the ones the `v1` set exposes.

The index reads the query parameters WordPress reads:

| Parameter | Values | Default | Effect |
| --- | --- | --- | --- |
| `per_page` | 1 to 100 | `10` | Posts on a page. Any other value answers 400 `rest_invalid_param`. |
| `page` | 1 or more | `1` | The page. Past the last page answers 400 `rest_post_invalid_page_number`. |
| `slug` | a slug, a comma-separated list, or `slug[]` | none | Only the posts with those slugs. |
| `include` | an id, a comma-separated list, or `include[]` | none | Only the posts with those ids, each read as WordPress's `absint()` reads it (`-17` and `17abc` name post 17). |

Every response the handlers answer carries `Content-Type: application/json; charset=UTF-8`, `Allow: GET` and `Access-Control-Expose-Headers: X-WP-Total, X-WP-TotalPages, Link`; the index adds `X-WP-Total` and `X-WP-TotalPages`.

**Ids.** A provider, location, condition, treatment or area of expertise imported from WordPress keeps the post id WordPress gave it (`wordpress_source.id`). One made in Statamic gets an id derived from its entry id: 1,000,000,000,000 plus the first 40 bits of the SHA-1 of the entry id, above any WordPress id and below 2^53, so a JavaScript client reads it exactly.

**Caching.** The whole list is built once and kept for `find_a_doc_api.index_cache_ttl` seconds under the index's cache key, and both endpoints read it. Both watch `people`, `clinical_locations` and `clinical_specializations`, so a saved entry in any of them rebuilds the list on the next request. The list is kept once for each host a request names, and its links are on that host (see [caching](Reference.md#responses)).

## The post object

| Key | Holds |
| --- | --- |
| `id` | The post id (see Ids). |
| `date`, `date_gmt` | The entry's date, or its last change when it has none, in the application's time zone and in UTC. |
| `modified`, `modified_gmt` | The entry's last change. |
| `guid.rendered`, `link` | The public profile's URL. |
| `slug`, `title.rendered` | The entry's slug and title. |
| `status`, `type` | Always `publish` and `provider`. |
| `author`, `featured_media` | Always `0`: Statamic has no WordPress user or attachment for them. |
| `template` | Always empty. |
| `affiliation`, `institute_affiliation`, `clinical_title`, `medical_degree`, `language`, `patient_type`, `portal`, `service_line`, `academic_admin_title`, `clinical_admin_title`, `academic_title` | Always `[]`: these are WordPress term ids, which Statamic does not have. The same values are in `provider_meta`. |
| `class_list` | `post-{id}`, `provider`, `type-provider`, `status-publish`, `has-post-thumbnail` when there is a portrait, `hentry`. |
| `acf` | Always `[]`, as WordPress answers it. |
| `provider_meta` | The provider, below. |
| `_links` | `self` and `collection` only; WordPress's other links point at WordPress records. |

## `provider_meta`

The keys, in WordPress's order. A list WordPress fills only when it has entries (marked "left out when empty") is absent rather than empty.

| Key | Type | Statamic source |
| --- | --- | --- |
| `physician_first_name`, `physician_middle_name`, `physician_last_name` | string | `person_name`'s parts. |
| `physician_full_name` | string | The name, the generational suffix after `&nbsp;`, then `, ` and the credentials' titles. |
| `physician_title` | string | `Resident Physician` for a resident; otherwise the first clinical specialization's occupation title, else its title. |
| `physician_service_line` | string | The `service_line` entry's title. |
| `physician_clinical_bio` | string | `bio_clinical`, as HTML. |
| `physician_short_clinical_bio` | string | `bio_clinical_short`, else the clinical bio cut to 30 words with ` &hellip;`, as WordPress cuts it. |
| `physician_gender` | string or null | `gender`, lower case. |
| `physician_accepting_new_patients` | string | `accepting_patients_query` as `"1"` or `"0"`, empty when unset. |
| `physician_second_opinion` | string or null | `second_opinions_query` as `"1"` or `"0"`. |
| `physician_patient_types` | string | The `patient_types` titles, joined with `, `. |
| `physician_npi` | string | `npi`. |
| `physician_youtube_link` | string | `clinical_video_url`. |
| `physician_hidden` | bool | `hidden_from_provider_list_query`; false for every provider this set serves. |
| `provider_podcast` | string | The RadioMD widget WordPress embeds, naming `podcast_guest_name_uams_health_talk`. |
| `physician_languages` | string | The `language` codes' names, joined with `, `. |
| `physician_eligible_appointments` | string or number | `appointments_query` as `"1"` or `"0"`; the number `0` for a resident, as WordPress gives it. |
| `physician_thumbnail`, `physician_photo` | string or null | The `portrait` cropped on its focal point to 253 by 337 and 778 by 1038, as absolute Glide URLs; null with no portrait, or when the URL cannot be built, which is logged as a warning. |
| `physician_referral_required` | string or null | `referral_required` as `"1"` or `"0"`. |
| `physician_portal` | object | `name`: the portal of the first published location. `content`: always empty, as Statamic has no source. `url`: `{"title": "", "url": <the portal's website>, "target": ""}`, or null with no website. |
| `physician_clinical_focus`, `physician_academic_bio` | string | `clinical_focus` and `bio_academic`, as HTML. |
| `physician_education` | list | Left out when empty. Each `education` row, then each `training` row: `type` is the row's kind (`Residency`, `Fellowship`, `Internship`, or the set's name), `school` the organization, `degree` the degree, `specialty` the specialties, `description` the notes. The migration restructured these rows, so the text is the nearest Statamic holds, and rows are no longer interleaved. |
| `physician_faculty_appointment`, `physician_academic_admin_role` | list | Left out when empty. The `job_title` rows of the faculty and academic leadership kinds: `department` and the composed `title`. |
| `physician_residency_program` | string | For a resident, the academic department, `, `, then `Chief Resident` or the residency year; empty otherwise. |
| `physician_boards`, `physician_associations` | string | The `certifications` and `member_of` titles, joined with `,` and no space, as WordPress joins them. |
| `physician_locations` | object | Left out when empty. The published locations, keyed by id: `link`, `title`, `slug`, the phone labels and numbers in `999-999-9999` form, and, unless the location is a mobile unit or has no map pin, `location_lat`, `location_lng` and the `location_directions` link. |
| `physician_conditions`, `physician_treatments`, `physician_expertise` | object | Left out when empty. The published `conditions`, `treatments` and `expertise` entries, keyed by id and sorted by title: `link`, `title`, `slug`. |
| `physician_conditions_list`, `physician_treatments_list`, `physician_expertise_list` | string | The same titles, joined with `, `. |
| `physician_research_bio` | string | `bio_research`, as HTML. |
| `physician_research_interests` | string | `research_interests_free_text`. |
| `physician_research_profiles_link` | string | `research_profile_url`. |
| `physician_pubmed` | object | Left out when empty. The selected publications' citations, keyed from `1`: `{"information": ...}`. |
| `physician_pubmed_author_id` | string | `pubmed_author_id`, which the import stored lower case. |
| `physician_pubmed_count` | string | `research_publication_display_count`, else `"3"`. |

## Personal data

Unlike the `v1` set, `provider_meta` carries `physician_npi` and `physician_gender`, because WordPress publishes both and the app reads them: gender filters the public provider list, the NPI fetches the patient-survey ratings, and both are in the public NPPES record. Nothing else the `v1` set leaves out is served: no email, telephone, fax, Epic or Workday id. The contract assertions do not refuse the two keys, since they match key names whole and `physician_npi` is not `npi`; this set's own test pins its shape instead.

The comparison behind this page, of these keys and types against five providers from WordPress production, is recorded in the pull request that added the set.
