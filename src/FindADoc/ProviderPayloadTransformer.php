<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ClinicalTitleResolver;
use UAMSWeb\Aether\People\ComputedFields\ProviderPeople\ProviderPeoplePersonNameComputedValues;
use UAMSWeb\Aether\People\Support\TraineeType;

/**
 * Builds the Find-a-Doc read API's provider payload from a `people` entry (UAMS-Web/uams-statamic-archive#1043)
 * - the Statamic analog of the WordPress `provider_meta` denormalization the
 * "UAMS Health" app consumes.
 *
 * The payload is an explicit **allow-list**: it names every emitted field and
 * never spreads the entry, so a field no public page shows cannot leak by
 * construction: not the Epic and Workday identifiers, the contact fields
 * (`email`, `telephone`, `fax`), the HR and separation internals, or the
 * hometown and death fields. The NPI, gender and the other profile fields
 * below are served because the public site shows them (`docs/DECISIONS.md`,
 * #45, #52). Display values reuse the same computed name / clinical-title
 * services the public profile renders, so the API and the site never drift,
 * and the profile fields are read through {@see ProviderProfileValues}, as the
 * WordPress-shaped payload reads them.
 */
final class ProviderPayloadTransformer
{
    public function __construct(
        private readonly ProviderPeoplePersonNameComputedValues $names,
        private readonly ClinicalTitleResolver $clinicalTitle,
        private readonly ProviderProfileValues $values,
    ) {}

    /**
     * The versioned, PII-free provider payload for a single person.
     *
     * @return array<string, mixed> The allow-listed provider record
     */
    public function toArray(Entry $person): array
    {
        $resident = TraineeType::isResident($person->get(TraineeType::FIELD));

        return [
            'id' => $this->str($person->id()),
            'slug' => $this->str($person->slug()),
            'url' => $this->str($person->absoluteUrl()),
            'name' => [
                'full' => $this->text($this->names->getDisplayNameFull($person)),
                'full_with_credentials' => $this->text($this->names->getDisplayNameFullWithCredentials($person)),
                'short_with_prefix' => $this->text($this->names->getDisplayNameShortWithPrefix($person)),
                'prefix' => $this->text($this->names->getPrefixValue($person)),
            ],
            'credentials' => $this->stringList($person->get('credentials')),
            'clinical_title' => $this->emptyToNull($this->clinicalTitle->resolve($person)),
            'specialties' => $this->specialtySlugs($person->get('clinical_specializations')),
            'service_line' => $this->stringList($person->get('service_line')),
            'pronouns' => $this->str($person->get('pronouns')),
            'gender' => $this->str($person->get('gender')),
            'npi' => $this->identifier($person->get('npi')),
            'languages' => $this->values->languages($person->get('language')),
            'patient_types' => $this->linked($person->get('patient_types')),
            'appointments' => [
                'accepting_new_patients' => $this->truthy($person->get('accepting_patients_query')),
                'referral_required' => $this->truthy($person->get('referral_required')),
                // A resident takes no appointments of their own, as the public profile shows
                'eligible' => ! $resident && $this->truthy($person->get('appointments_query')),
                'second_opinion' => $this->truthy($person->get('second_opinions_query')),
                'primary_care' => $this->truthy($person->get('primary_care_query')),
            ],
            'portal' => $this->portal($person),
            'is_resident' => $resident,
            'portrait' => [
                // The stored asset paths (3:4 headshot + 16:9 wide). URL resolution
                // is deferred to a coordinated follow-up with the app team.
                'headshot' => $this->str($person->get('portrait')),
                'wide' => $this->str($person->get('portrait_wide')),
            ],
            'biography' => [
                'clinical_short' => $this->html($person, 'bio_clinical_short'),
                'clinical' => $this->html($person, 'bio_clinical'),
                'academic' => $this->html($person, 'bio_academic'),
                'research' => $this->html($person, 'bio_research'),
            ],
            'clinical_focus' => $this->html($person, 'clinical_focus'),
            'media' => [
                'video_url' => $this->str($person->get('clinical_video_url')),
                'podcast_guest_name' => $this->str($person->get('podcast_guest_name_uams_health_talk')),
            ],
            'education' => $this->education($person),
            'boards' => $this->values->rowTermTitles($person->get('certifications'), 'activity', 'certifications'),
            'associations' => $this->values->rowTermTitles($person->get('member_of'), 'organization', 'membership_organizations'),
            'academic' => [
                'appointments' => $this->roles($person, 'faculty_role_title'),
                'leadership_roles' => $this->roles($person, 'academic_leadership_role'),
            ],
            'research' => [
                'interests' => $this->str($person->get('research_interests_free_text')),
                'profile_url' => $this->str($person->get('research_profile_url')),
                'publications' => $this->values->publications($person->get('research_publication_select')),
                'pubmed_author_id' => $this->identifier($person->get('pubmed_author_id')),
            ],
            'locations' => $this->linked($person->get('clinical_locations')),
            'expertise' => $this->linked($person->get('expertise')),
            'conditions' => $this->linked($person->get('conditions')),
            'treatments' => $this->linked($person->get('treatments')),
            'regions' => $this->regions($person),
        ];
    }

    /**
     * The region slugs of the provider's locations, from the `regions` value
     * `uams-web/aether-clinical` computes and never stores.
     *
     * A location's region is stored as a bare slug by a Control Panel save and
     * as a one-element list by a programmatic write, so the computed list can
     * carry both shapes: each is flattened, and a repeated slug is kept once.
     *
     * @param  Entry  $person  The person.
     * @return list<string> The slugs, in location order.
     */
    private function regions(Entry $person): array
    {
        $computed = $person->getComputed('regions');
        $slugs = [];
        foreach (\is_array($computed) ? $computed : [] as $region) {
            foreach ($this->stringList($region) as $slug) {
                $slugs[$slug] = $slug;
            }
        }

        return array_values($slugs);
    }

    /**
     * The published entries a relationship names, in stored order.
     *
     * @param  mixed  $value  The stored entry ids.
     * @return list<array{id: ?string, slug: ?string, title: ?string, url: ?string}> Each entry's id, slug, title and URL.
     */
    private function linked(mixed $value): array
    {
        return array_map(
            fn (Entry $entry): array => [
                'id' => $this->str($entry->id()),
                'slug' => $this->str($entry->slug()),
                'title' => $this->str($entry->get('title')),
                'url' => $this->str($entry->absoluteUrl()),
            ],
            $this->values->publishedEntries($value),
        );
    }

    /**
     * The patient portal of the provider's first published location, or null when it names none.
     *
     * @param  Entry  $person  The person.
     * @return ?array{name: ?string, url: ?string} The portal's name and website.
     */
    private function portal(Entry $person): ?array
    {
        $portal = $this->values->portal($person);

        return $portal === null ? null : [
            'name' => $this->str($portal['name']),
            'url' => $this->str($portal['url']),
        ];
    }

    /**
     * A field's HTML, or null when it renders to nothing.
     *
     * @param  Entry  $person  The person.
     * @param  string  $handle  The field's handle.
     */
    private function html(Entry $person, string $handle): ?string
    {
        return $this->str($this->values->html($person, $handle));
    }

    /**
     * The person's roles of one set from `job_title`.
     *
     * @param  Entry  $person  The person.
     * @param  string  $set  The set: `faculty_role_title` or `academic_leadership_role`.
     * @return list<array{department: ?string, title: ?string}> Each role's department and composed title.
     */
    private function roles(Entry $person, string $set): array
    {
        return array_map(
            fn (array $role): array => ['department' => $this->str($role['department']), 'title' => $this->str($role['title'])],
            $this->values->roles($person, $set),
        );
    }

    /**
     * The person's education and training rows: education first, then training.
     *
     * `type` is the row's set handle (`post_secondary`, `medical_residency` and
     * so on); a value the row does not give is null.
     *
     * @param  Entry  $person  The person.
     * @return list<array{type: ?string, school: ?string, degree: ?string, specialty: ?string, description: ?string}> The rows.
     */
    private function education(Entry $person): array
    {
        return array_map(
            fn (array $row): array => [
                'type' => $this->str($row['set']),
                'school' => $this->str($row['school']),
                'degree' => $this->str($row['degree']),
                'specialty' => $this->str($row['specialty']),
                'description' => $this->str($row['description']),
            ],
            $this->values->education($person),
        );
    }

    /**
     * Extract the `text` string from a name computed's `{text, phonetic_text}`
     * pair, or null when empty.
     *
     * @param  array<string, mixed>  $pair
     */
    private function text(array $pair): ?string
    {
        $text = $pair['text'] ?? null;

        return \is_string($text) && $text !== '' ? $text : null;
    }

    /**
     * Narrow a mixed value to a non-empty string, or null.
     */
    private function str(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * An identifier as a string, or null when none is stored.
     *
     * YAML loads a bare ten-digit NPI as an integer, so an integer is kept as its digits.
     *
     * @param  mixed  $value  The stored identifier.
     * @return ?string The identifier.
     */
    private function identifier(mixed $value): ?string
    {
        return \is_int($value) ? (string) $value : $this->str($value);
    }

    /**
     * Collapse an empty string to null.
     */
    private function emptyToNull(string $value): ?string
    {
        return $value !== '' ? $value : null;
    }

    /**
     * The slugs of the stored `clinical_specializations` entries, in stored order.
     *
     * The field stores entry ids since UAMS-Web/uams-statamic-archive#2596 converted the vocabulary from a taxonomy
     * to a collection. The API has always emitted the specialization slugs, and each
     * entry kept its term's slug, so mapping the ids back keeps `specialties`
     * byte-identical for API consumers. An id that resolves to no entry in the
     * collection is dropped.
     *
     * @return array<int, string>
     */
    private function specialtySlugs(mixed $value): array
    {
        $slugs = [];

        foreach ($this->stringList($value) as $entryId) {
            $specialization = EntryFacade::find($entryId);
            if (! $specialization instanceof Entry) {
                continue;
            }

            if ($specialization->collectionHandle() !== 'clinical_specializations') {
                continue;
            }

            $slug = $specialization->slug();

            // Statamic stores an empty slug as null, so the empty-string comparison is an equivalent mutant
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            if (\is_string($slug) && $slug !== '') {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    /**
     * Coerce a stored terms/scalar value to a list of non-empty string slugs.
     *
     * @return array<int, string>
     */
    private function stringList(mixed $value): array
    {
        if (\is_string($value)) {
            return $value === '' ? [] : [$value];
        }

        if (! \is_array($value)) {
            return [];
        }

        $slugs = [];

        foreach ($value as $item) {
            if (\is_string($item) && $item !== '') {
                $slugs[] = $item;
            }
        }

        return $slugs;
    }

    /**
     * Coerce a stored `true_false` value to a strict bool (handles bool / "1" / "true").
     */
    private function truthy(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
