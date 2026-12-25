<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress;

use Exception;
use Illuminate\Support\Facades\Log;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Entries\Entry;
use Statamic\Facades\Asset;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Image;
use Statamic\Facades\URL;
use Statamic\Imaging\GlideImageManipulator;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderProfileValues;
use UAMSWeb\Aether\People\Support\TraineeType;

/**
 * Builds the WordPress `provider_meta` object for a `people` entry, with the
 * keys, value types and nesting the UAMSWP-Find-a-Doc plugin's
 * `get_provider_meta()` gives, so the shipped app reads Statamic unchanged.
 *
 * The object is temporary: it is served only by the WordPress-shaped endpoint
 * set, which is retired once the app reads v1. Where the migration restructured
 * or dropped what WordPress stored, the value is the nearest one Statamic holds;
 * the wiki's mapping names each such key. Unlike v1, the object carries
 * `physician_npi` and `physician_gender`, which WordPress publishes.
 */
final class WordPressProviderMeta
{
    /**
     * The title WordPress gives every resident in place of a clinical title.
     */
    public const string RESIDENT_TITLE = 'Resident Physician';

    /**
     * The portrait sizes WordPress crops, width and height: the thumbnail and the photo, as the manipulator takes them.
     */
    public const array THUMBNAIL_SIZE = ['253', '337'];

    public const array PHOTO_SIZE = ['778', '1038'];

    /**
     * The publication count WordPress answers when none is set.
     */
    public const string DEFAULT_PUBMED_COUNT = '3';

    /**
     * The container the `portrait` field's assets live in.
     */
    private const string PORTRAIT_CONTAINER = 'portraits';

    /**
     * The words WordPress keeps when it shortens the clinical bio.
     */
    private const int SHORT_BIO_WORDS = 30;

    /**
     * The training sets that name a WordPress education type, by set handle.
     */
    private const array TRAINING_TYPES = [
        'medical_residency' => 'Residency',
        'medical_fellowship' => 'Fellowship',
        'medical_internship' => 'Internship',
    ];

    /**
     * Hold what turns a Statamic entry id into the id WordPress gave the same record.
     *
     * @param  WordPressPostId  $postIds  The WordPress id of an entry.
     * @param  ProviderProfileValues  $values  Reads the profile fields both provider payloads share.
     */
    public function __construct(
        private readonly WordPressPostId $postIds,
        private readonly ProviderProfileValues $values,
    ) {}

    /**
     * The `provider_meta` object for one provider.
     *
     * @param  Entry  $person  An exposable `people` entry.
     * @return array<string, mixed> The object, in WordPress's key order.
     */
    public function toArray(Entry $person): array
    {
        $resident = TraineeType::isResident($person->get(TraineeType::FIELD));
        $first = $this->nameText($person, 'first_name');
        $middle = $this->nameText($person, 'middle_name');
        $last = $this->nameText($person, 'last_name');
        $data = [
            'physician_first_name' => $first,
            'physician_middle_name' => $middle,
            'physician_last_name' => $last,
            'physician_full_name' => $this->fullName($person, $first, $middle, $last),
            'physician_title' => $resident ? self::RESIDENT_TITLE : $this->clinicalTitle($person),
            'physician_service_line' => $this->values->entryTitles($person->get('service_line'))[0] ?? '',
            'physician_clinical_bio' => $this->values->html($person, 'bio_clinical'),
            'physician_short_clinical_bio' => $this->shortBio($person),
            'physician_gender' => $this->gender($person->get('gender')),
            'physician_accepting_new_patients' => $this->flag($person->get('accepting_patients_query')) ?? '',
            'physician_second_opinion' => $this->flag($person->get('second_opinions_query')),
            'physician_patient_types' => implode(', ', $this->values->entryTitles($person->get('patient_types'))),
            'physician_npi' => $this->values->text($person->get('npi')),
            'physician_youtube_link' => $this->values->text($person->get('clinical_video_url')),
            'physician_hidden' => $this->values->truthy($person->get('hidden_from_provider_list_query')),
            'provider_podcast' => self::podcast($this->values->text($person->get('podcast_guest_name_uams_health_talk'))),
            'physician_languages' => implode(', ', array_column($this->values->languages($person->get('language')), 'name')),
            'physician_eligible_appointments' => $resident ? 0 : $this->flag($person->get('appointments_query')),
            'physician_thumbnail' => $this->portraitUrl($person, self::THUMBNAIL_SIZE),
            'physician_photo' => $this->portraitUrl($person, self::PHOTO_SIZE),
            'physician_referral_required' => $this->flag($person->get('referral_required')),
            'physician_portal' => $this->portal($person),
            'physician_clinical_focus' => $this->values->html($person, 'clinical_focus'),
            'physician_academic_bio' => $this->values->html($person, 'bio_academic'),
        ];

        // A list WordPress fills only when it has rows, so an empty one is left out
        $education = $this->education($person);
        if ($education !== []) {
            $data['physician_education'] = $education;
        }

        foreach (['physician_faculty_appointment' => 'faculty_role_title', 'physician_academic_admin_role' => 'academic_leadership_role'] as $key => $set) {
            $roles = $this->values->roles($person, $set);
            if ($roles !== []) {
                $data[$key] = $roles;
            }
        }

        $data['physician_residency_program'] = $resident ? $this->residencyProgram($person) : '';
        $data['physician_boards'] = implode(',', $this->values->rowTermTitles($person->get('certifications'), 'activity', 'certifications'));
        $data['physician_associations'] = implode(',', $this->values->rowTermTitles($person->get('member_of'), 'organization', 'membership_organizations'));

        $locations = $this->locations($person);
        if ($locations !== []) {
            $data['physician_locations'] = $locations;
        }

        // Conditions, treatments and expertise: each linked entry, then their titles as one line
        foreach (['conditions' => 'conditions', 'treatments' => 'treatments', 'expertise' => 'expertise'] as $key => $field) {
            $linked = $this->linkedEntries($person->get($field));
            if ($linked !== []) {
                $data["physician_{$key}"] = $linked;
            }

            $data["physician_{$key}_list"] = implode(', ', array_column($linked, 'title'));
        }

        $data['physician_research_bio'] = $this->values->html($person, 'bio_research');
        $data['physician_research_interests'] = $this->values->text($person->get('research_interests_free_text'));
        $data['physician_research_profiles_link'] = $this->values->text($person->get('research_profile_url'));

        $publications = $this->publications($person->get('research_publication_select'));
        if ($publications !== []) {
            $data['physician_pubmed'] = $publications;
        }

        $data['physician_pubmed_author_id'] = $this->values->text($person->get('pubmed_author_id'));
        $count = $person->get('research_publication_display_count');
        $data['physician_pubmed_count'] = \is_int($count) || (\is_string($count) && ctype_digit($count)) ? (string) $count : self::DEFAULT_PUBMED_COUNT;

        return $data;
    }

    /**
     * The RadioMD widget WordPress embeds for every provider, naming the provider's podcast episodes.
     *
     * @param  string  $name  The podcast guest name; empty when the provider has none.
     * @return string The embed, byte for byte as WordPress builds it.
     */
    public static function podcast(string $name): string
    {
        return "<script type=\"text/javascript\" src=\"https://radiomd.com/widget/easyXDM.js\">\n\t\t\t</script>\n\t\t\t<script type=\"text/javascript\">\n\t\t\t\tradiomd_embedded_filtered_doctor(\"uams\",\"radiomd-embedded-filtered-doctor\",303,1837,\""
            .self::escapeJs($name)
            ."\");\n\t\t\t</script>\n\t\t\t<style type=\"text/css\">\n\t\t\t\t#radiomd-embedded-filtered-tag iframe {\n\t\t\t\twidth: 100%;\n\t\t\t\tborder: none;\n\t\t\t}\n\t\t\t</style>\n\t\t\t<div class=\"content-width mt-8\" id=\"radiomd-embedded-filtered-tag\"></div>";
    }

    /**
     * Escape text for a JavaScript string inside HTML, as WordPress's `esc_js()` does.
     *
     * @param  string  $text  The text.
     * @return string The escaped text.
     */
    public static function escapeJs(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_COMPAT | ENT_HTML401, 'UTF-8', false);
        // `preg_replace()` gives null only for a pattern error, and this pattern is fixed; the cast only narrows its type
        // @pest-mutate-ignore: RemoveStringCast
        $escaped = (string) preg_replace('/&#(x)?0*(?(1)27|39);?/i', "'", stripslashes($escaped));

        return str_replace(["\r", "\n"], ['', '\\n'], addslashes($escaped));
    }

    /**
     * Shorten text as WordPress's `wp_trim_words()` does: tags stripped, the first words kept, a marker added when cut.
     *
     * @param  string  $html  The text, which may hold markup.
     * @param  int  $words  The words to keep.
     * @return string The shortened text.
     */
    public static function trimWords(string $html, int $words): string
    {
        // `preg_replace()` gives null only for a pattern error, and this pattern is fixed; the cast only narrows its type
        // @pest-mutate-ignore: RemoveStringCast
        $text = trim((string) preg_replace('/[\r\n\t ]+/', ' ', strip_tags($html)));
        $parts = $text === '' ? [] : explode(' ', $text);

        return \count($parts) > $words ? implode(' ', \array_slice($parts, 0, $words)).' &hellip;' : implode(' ', $parts);
    }

    /**
     * A phone number in the `999-999-9999` form WordPress stores, from the E.164 form Statamic stores.
     *
     * @param  mixed  $value  The stored number.
     * @return string The number, or empty when there is none; a number that is not a US one is returned as stored.
     */
    public static function phone(mixed $value): string
    {
        if (! \is_string($value)) {
            return '';
        }

        // `preg_replace()` gives null only for a pattern error, and this pattern is fixed; the cast only narrows its type
        // @pest-mutate-ignore: RemoveStringCast
        $digits = (string) preg_replace('/\D/', '', $value);
        if (\strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        return \strlen($digits) === 10 ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6) : trim($value);
    }

    /**
     * One part of the person's structured name.
     *
     * @param  Entry  $person  The person.
     * @param  string  $part  `first_name`, `middle_name` or `last_name`.
     * @return string The part's text, or empty.
     */
    private function nameText(Entry $person, string $part): string
    {
        $name = $person->get('person_name');
        $stored = \is_array($name) ? ($name[$part] ?? null) : null;

        return $this->values->text(\is_array($stored) ? ($stored['text'] ?? null) : null);
    }

    /**
     * The full name WordPress composes: the name, the generational suffix after a non-breaking space, and the degrees.
     *
     * @param  Entry  $person  The person.
     * @param  string  $first  The first name.
     * @param  string  $middle  The middle name.
     * @param  string  $last  The last name.
     * @return string The full name.
     */
    private function fullName(Entry $person, string $first, string $middle, string $last): string
    {
        $name = $person->get('person_name');
        $suffix = \is_array($name) ? $this->values->text($name['generational_suffix'] ?? null) : '';
        $degrees = $this->values->termTitles($person->get('credentials'), 'credentials');

        return $first.' '.($middle !== '' ? $middle.' ' : '').$last
            .($suffix !== '' ? '&nbsp;'.$suffix : '')
            .($degrees !== [] ? ', '.implode(', ', $degrees) : '');
    }

    /**
     * The occupation title of the person's first clinical specialization, else its title.
     *
     * @param  Entry  $person  The person.
     * @return string The title, or empty.
     */
    private function clinicalTitle(Entry $person): string
    {
        foreach ($this->values->stringList($person->get('clinical_specializations')) as $id) {
            $specialization = EntryFacade::find($id);
            if ($specialization instanceof Entry) {
                $occupation = $this->values->text($specialization->get('title_occupation'));

                return $occupation !== '' ? $occupation : $this->values->text($specialization->get('title'));
            }
        }

        return '';
    }

    /**
     * The short clinical bio, or the clinical bio shortened to 30 words as WordPress does.
     *
     * @param  Entry  $person  The person.
     * @return string The short bio.
     */
    private function shortBio(Entry $person): string
    {
        $short = $this->values->html($person, 'bio_clinical_short');

        return $short !== '' ? $short : self::trimWords($this->values->html($person, 'bio_clinical'), self::SHORT_BIO_WORDS);
    }

    /**
     * The gender WordPress stores: lower case, or null when none is set.
     *
     * @param  mixed  $value  The stored gender.
     * @return ?string The gender.
     */
    private function gender(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? strtolower($value) : null;
    }

    /**
     * A yes/no field as WordPress answers it: `"1"` or `"0"`, or null when unset.
     *
     * @param  mixed  $value  The stored value.
     * @return ?string The flag.
     */
    private function flag(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->values->truthy($value) ? '1' : '0';
    }

    /**
     * The URL of the person's portrait cropped to a size, or null when there is none.
     *
     * @param  Entry  $person  The person.
     * @param  array{0: string, 1: string}  $size  The width and height.
     * @return ?string The absolute URL.
     */
    private function portraitUrl(Entry $person, array $size): ?string
    {
        $path = $person->get('portrait');
        $path = \is_array($path) ? ($path[0] ?? null) : $path;
        if (! \is_string($path)) {
            return null;
        }

        $asset = Asset::find(str_contains($path, '::') ? $path : self::PORTRAIT_CONTAINER.'::'.$path);
        if (! $asset instanceof AssetContract) {
            return null;
        }

        // Crop on the focal point through the manipulator's own `fit()`, which turns `crop_focal` into
        // `crop-<focus>`; passed as a parameter it reaches Glide as is and Glide fits instead of cropping.
        // A portrait whose URL cannot be built is left out and logged, as WordPress leaves out one it cannot size
        try {
            $manipulator = Image::manipulate($asset);
            $url = $manipulator instanceof GlideImageManipulator ? $manipulator->width($size[0])->height($size[1])->fit('crop_focal')->build() : null;
        } catch (Exception $exception) {
            Log::warning('The WordPress-shaped provider payload left out a portrait whose image URL could not be built.', [
                'person' => $person->id(),
                'portrait' => $path,
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }

        return \is_string($url) && $url !== '' ? URL::makeAbsolute($url) : null;
    }

    /**
     * The patient portal of the provider's first published location, in WordPress's shape.
     *
     * WordPress reads the portal stored on the provider, which it copies from
     * the location; Statamic reads the location's. The portal's `content` and
     * its link's `title` and `target` have no Statamic source and are empty.
     *
     * @param  Entry  $person  The person.
     * @return array{name: string, content: string, url: array{title: string, url: string, target: string}|null} The portal.
     */
    private function portal(Entry $person): array
    {
        $portal = $this->values->portal($person);

        return [
            'name' => $portal['name'] ?? '',
            'content' => '',
            'url' => ($portal['url'] ?? '') === '' ? null : ['title' => '', 'url' => $portal['url'], 'target' => ''],
        ];
    }

    /**
     * The person's education and training rows, in WordPress's shape: education first, then training.
     *
     * The migration replaced WordPress's education type with the row's set, so
     * the type is the set's nearest WordPress name; row order across the two
     * fields is not kept.
     *
     * @param  Entry  $person  The person.
     * @return list<array{type: string, school: string, degree: string, specialty: string, description: string}> The rows.
     */
    private function education(Entry $person): array
    {
        return array_map(
            static fn (array $row): array => [
                'type' => self::TRAINING_TYPES[$row['set']] ?? ucwords(str_replace('_', ' ', $row['set'])),
                'school' => $row['school'],
                'degree' => $row['degree'],
                'specialty' => $row['specialty'],
                'description' => $row['description'],
            ],
            $this->values->education($person),
        );
    }

    /**
     * The selected publications' citations, numbered from 1 as WordPress numbers them.
     *
     * @param  mixed  $rows  The stored rows.
     * @return array<int, array{information: string}> The citations.
     */
    private function publications(mixed $rows): array
    {
        $publications = [];
        foreach ($this->values->publications($rows) as $index => $information) {
            $publications[$index + 1] = ['information' => $information];
        }

        return $publications;
    }

    /**
     * A resident's program: the academic department, then "Chief Resident" or the residency year.
     *
     * @param  Entry  $person  A resident.
     * @return string The program.
     */
    private function residencyProgram(Entry $person): string
    {
        $department = $this->values->entryTitles($person->get('resident_academic_department'))[0] ?? '';
        $year = $this->values->truthy($person->get('resident_chief_query'))
            ? 'Chief Resident'
            : ($this->values->termTitles($person->get('resident_academic_year'), 'residency_years')[0] ?? '');

        return $department.', '.$year;
    }

    /**
     * The provider's locations, keyed by WordPress id, in WordPress's shape.
     *
     * @param  Entry  $person  The person.
     * @return array<int, array<string, mixed>> The locations.
     */
    private function locations(Entry $person): array
    {
        $locations = [];
        foreach ($this->values->publishedEntries($person->get('clinical_locations')) as $location) {
            $separate = $this->values->truthy($location->get('phone_appointment_query'));
            $new = $separate ? self::phone($location->get('phone_appointment_new')) : '';
            $return = $separate && $this->values->truthy($location->get('phone_appointment_return_query')) ? self::phone($location->get('phone_appointment_return')) : '';
            $title = $this->values->text($location->get('title'));
            $data = [
                'link' => $this->values->text($location->absoluteUrl()),
                'title' => $title,
                'slug' => $this->values->text($location->slug()),
                'locations_phone_title' => 'Clinic Phone Number',
                'location_clinic_phone' => self::phone($location->get('phone')),
                'location_phone_text' => 'Appointment Phone Number'.($separate ? 's' : ''),
                'location_new_appointments_phone' => $new,
                'location_new_appointments_phonetext' => $new !== '' ? 'New Patients' : 'New and Returning Patients',
                'location_return_appointments_phone' => $return,
                'location_return_appointments_phone_text' => $return !== '' ? 'Returning Patients' : '',
            ];

            // A mobile unit's pin and directions are left out, as WordPress leaves them out
            $map = $location->get('map');
            if (\is_array($map) && is_numeric($map['lat'] ?? null) && is_numeric($map['lng'] ?? null) && $location->value('is_mobile_unit') !== true) {
                $lat = (float) $map['lat'];
                $lng = (float) $map['lng'];
                $data['location_lat'] = $lat;
                $data['location_lng'] = $lng;
                $data['location_directions'] = '<a class="btn btn-outline-primary" href="https://www.google.com/maps/dir/Current+Location/'.$lat.','.$lng.'" target="_blank" aria-label="Get Directions to '.htmlspecialchars($title, ENT_QUOTES | ENT_HTML5, 'UTF-8', false).'">Get Directions</a>';
            }

            $locations[$this->postIds->of($location)] = $data;
        }

        return $locations;
    }

    /**
     * The published entries a relationship names, sorted by title, keyed by WordPress id: each link, title and slug.
     *
     * @param  mixed  $value  The stored entry ids.
     * @return array<int, array{link: string, title: string, slug: string}> The entries.
     */
    private function linkedEntries(mixed $value): array
    {
        $entries = $this->values->publishedEntries($value);
        usort($entries, fn (Entry $a, Entry $b): int => strcmp($this->values->text($a->get('title')), $this->values->text($b->get('title'))));

        $linked = [];
        foreach ($entries as $entry) {
            $linked[$this->postIds->of($entry)] = [
                'link' => $this->values->text($entry->absoluteUrl()),
                'title' => $this->values->text($entry->get('title')),
                'slug' => $this->values->text($entry->slug()),
            ];
        }

        return $linked;
    }

}
