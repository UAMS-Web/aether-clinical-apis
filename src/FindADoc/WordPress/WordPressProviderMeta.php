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
use Statamic\Facades\Term;
use Statamic\Facades\URL;
use Statamic\Fields\Value;
use Statamic\Imaging\GlideImageManipulator;
use Statamic\Taxonomies\LocalizedTerm;
use UAMSWeb\Aether\Enums\LanguageBCP47;
use UAMSWeb\Aether\People\Support\RoleTitleValue;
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
     */
    public function __construct(private readonly WordPressPostId $postIds) {}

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
            'physician_service_line' => $this->entryTitles($person->get('service_line'))[0] ?? '',
            'physician_clinical_bio' => $this->html($person, 'bio_clinical'),
            'physician_short_clinical_bio' => $this->shortBio($person),
            'physician_gender' => $this->gender($person->get('gender')),
            'physician_accepting_new_patients' => $this->flag($person->get('accepting_patients_query')) ?? '',
            'physician_second_opinion' => $this->flag($person->get('second_opinions_query')),
            'physician_patient_types' => implode(', ', $this->entryTitles($person->get('patient_types'))),
            'physician_npi' => $this->text($person->get('npi')),
            'physician_youtube_link' => $this->text($person->get('clinical_video_url')),
            'physician_hidden' => $this->truthy($person->get('hidden_from_provider_list_query')),
            'provider_podcast' => self::podcast($this->text($person->get('podcast_guest_name_uams_health_talk'))),
            'physician_languages' => implode(', ', $this->languages($person->get('language'))),
            'physician_eligible_appointments' => $resident ? 0 : $this->flag($person->get('appointments_query')),
            'physician_thumbnail' => $this->portraitUrl($person, self::THUMBNAIL_SIZE),
            'physician_photo' => $this->portraitUrl($person, self::PHOTO_SIZE),
            'physician_referral_required' => $this->flag($person->get('referral_required')),
            'physician_portal' => $this->portal($person),
            'physician_clinical_focus' => $this->html($person, 'clinical_focus'),
            'physician_academic_bio' => $this->html($person, 'bio_academic'),
        ];

        // A list WordPress fills only when it has rows, so an empty one is left out
        $education = $this->education($person);
        if ($education !== []) {
            $data['physician_education'] = $education;
        }

        foreach (['physician_faculty_appointment' => 'faculty_role_title', 'physician_academic_admin_role' => 'academic_leadership_role'] as $key => $set) {
            $roles = $this->roles($person, $set);
            if ($roles !== []) {
                $data[$key] = $roles;
            }
        }

        $data['physician_residency_program'] = $resident ? $this->residencyProgram($person) : '';
        $data['physician_boards'] = implode(',', $this->rowTermTitles($person->get('certifications'), 'activity', 'certifications'));
        $data['physician_associations'] = implode(',', $this->rowTermTitles($person->get('member_of'), 'organization', 'membership_organizations'));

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

        $data['physician_research_bio'] = $this->html($person, 'bio_research');
        $data['physician_research_interests'] = $this->text($person->get('research_interests_free_text'));
        $data['physician_research_profiles_link'] = $this->text($person->get('research_profile_url'));

        $publications = $this->publications($person->get('research_publication_select'));
        if ($publications !== []) {
            $data['physician_pubmed'] = $publications;
        }

        $data['physician_pubmed_author_id'] = $this->text($person->get('pubmed_author_id'));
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

        return $this->text(\is_array($stored) ? ($stored['text'] ?? null) : null);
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
        $suffix = \is_array($name) ? $this->text($name['generational_suffix'] ?? null) : '';
        $degrees = $this->termTitles($person->get('credentials'), 'credentials');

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
        foreach ($this->stringList($person->get('clinical_specializations')) as $id) {
            $specialization = EntryFacade::find($id);
            if ($specialization instanceof Entry) {
                $occupation = $this->text($specialization->get('title_occupation'));

                return $occupation !== '' ? $occupation : $this->text($specialization->get('title'));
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
        $short = $this->html($person, 'bio_clinical_short');

        return $short !== '' ? $short : self::trimWords($this->html($person, 'bio_clinical'), self::SHORT_BIO_WORDS);
    }

    /**
     * A field's HTML: a Bard or rich-text field rendered by its fieldtype, or text as stored.
     *
     * @param  Entry  $person  The person.
     * @param  string  $handle  The field's handle.
     * @return string The HTML, or empty.
     */
    private function html(Entry $person, string $handle): string
    {
        // Statamic gives a `Value` here; its return is untyped, so anything else is read as it is
        $augmented = $person->augmentedValue($handle);
        // @pest-mutate-ignore: InstanceOfToTrue
        $value = $augmented instanceof Value ? $augmented->value() : $augmented;
        if (\is_string($value)) {
            return $value;
        }

        // A Bard field with sets augments to a list of sets; keep the text ones' HTML
        if (\is_array($value)) {
            $html = '';
            foreach ($value as $set) {
                $text = \is_array($set) ? ($set['text'] ?? null) : null;
                // Concatenation converts a stringable object as the cast does; the cast keeps the type explicit
                // @pest-mutate-ignore: RemoveStringCast
                $html .= \is_string($text) ? $text : (\is_object($text) && method_exists($text, '__toString') ? (string) $text : '');
            }

            return $html;
        }

        return \is_object($value) && method_exists($value, '__toString') ? (string) $value : '';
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

        return $this->truthy($value) ? '1' : '0';
    }

    /**
     * Whether a stored yes/no value is yes.
     *
     * @param  mixed  $value  The stored value.
     * @return bool Whether it is yes.
     */
    private function truthy(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * A stored scalar as text: a string as it is, a number in decimal, anything else empty.
     *
     * @param  mixed  $value  The stored value.
     * @return string The text.
     */
    private function text(mixed $value): string
    {
        return \is_string($value) || \is_int($value) || \is_float($value) ? (string) $value : '';
    }

    /**
     * The names of the person's languages, from their BCP 47 codes.
     *
     * @param  mixed  $value  The stored codes.
     * @return list<string> The names, in stored order; a code with no name is given as stored.
     */
    private function languages(mixed $value): array
    {
        return array_map(fn (string $code): string => LanguageBCP47::tryFrom($code)?->description() ?? $code, $this->stringList($value));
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
        foreach ($this->publishedEntries($person->get('clinical_locations')) as $location) {
            $term = $this->term($this->stringList($location->get('portals'))[0] ?? null, 'portals');
            if (! $term instanceof LocalizedTerm) {
                break;
            }

            $url = $this->text($term->get('official_website'));

            return [
                'name' => $this->text($term->get('title')),
                'content' => '',
                'url' => $url === '' ? null : ['title' => '', 'url' => $url, 'target' => ''],
            ];
        }

        return ['name' => '', 'content' => '', 'url' => null];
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
        $rows = [];
        foreach (['education', 'training'] as $field) {
            $stored = $person->get($field);
            foreach (\is_array($stored) ? $stored : [] as $row) {
                if (! \is_array($row) || ($row['enabled'] ?? true) === false) {
                    continue;
                }

                $set = $this->text($row['type'] ?? null);
                $specialties = $this->termTitles($row['specialty'] ?? null, 'specialties');
                $rows[] = [
                    'type' => self::TRAINING_TYPES[$set] ?? ucwords(str_replace('_', ' ', $set)),
                    'school' => $this->termTitles($row['organization'] ?? null, 'education_organizations', keepUnknown: true)[0] ?? '',
                    'degree' => $this->termTitles($row['activity'] ?? null, 'credentials', keepUnknown: true)[0] ?? $this->text($row['degree_free_text'] ?? null),
                    'specialty' => $specialties !== [] ? implode(', ', $specialties) : $this->text($row['specialty_free_text'] ?? $row['field_of_study_free_text'] ?? null),
                    'description' => $this->text($row['notes'] ?? null),
                ];
            }
        }

        return $rows;
    }

    /**
     * The person's roles of one set from `job_title`: each department and composed title.
     *
     * @param  Entry  $person  The person.
     * @param  string  $set  The set: `faculty_role_title` or `academic_leadership_role`.
     * @return list<array{department: string, title: string}> The roles.
     */
    private function roles(Entry $person, string $set): array
    {
        $roles = [];
        $stored = $person->get('job_title');
        foreach (\is_array($stored) ? $stored : [] as $row) {
            if (! \is_array($row) || ($row['type'] ?? null) !== $set || ($row['enabled'] ?? true) === false) {
                continue;
            }

            $title = $row['title'] ?? null;
            $composed = \is_array($title) && ($title['mode'] ?? null) === RoleTitleValue::MODE_UNSTRUCTURED
                ? trim($this->text($title['value'] ?? null))
                : RoleTitleValue::composeFromMixed($title);
            $roles[] = [
                'department' => $this->entryTitles($row['department'] ?? null)[0] ?? '',
                'title' => \is_string($title) ? $title : $composed,
            ];
        }

        return $roles;
    }

    /**
     * A resident's program: the academic department, then "Chief Resident" or the residency year.
     *
     * @param  Entry  $person  A resident.
     * @return string The program.
     */
    private function residencyProgram(Entry $person): string
    {
        $department = $this->entryTitles($person->get('resident_academic_department'))[0] ?? '';
        $year = $this->truthy($person->get('resident_chief_query'))
            ? 'Chief Resident'
            : ($this->termTitles($person->get('resident_academic_year'), 'residency_years')[0] ?? '');

        return $department.', '.$year;
    }

    /**
     * The titles of the terms one column of a list of rows names, in row order.
     *
     * @param  mixed  $rows  The stored rows.
     * @param  string  $column  The column naming a term.
     * @param  string  $taxonomy  The terms' taxonomy.
     * @return list<string> The titles.
     */
    private function rowTermTitles(mixed $rows, string $column, string $taxonomy): array
    {
        $titles = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (\is_array($row) && ($row['enabled'] ?? true) !== false) {
                array_push($titles, ...$this->termTitles($row[$column] ?? null, $taxonomy));
            }
        }

        return $titles;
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
        foreach ($this->publishedEntries($person->get('clinical_locations')) as $location) {
            $separate = $this->truthy($location->get('phone_appointment_query'));
            $new = $separate ? self::phone($location->get('phone_appointment_new')) : '';
            $return = $separate && $this->truthy($location->get('phone_appointment_return_query')) ? self::phone($location->get('phone_appointment_return')) : '';
            $title = $this->text($location->get('title'));
            $data = [
                'link' => $this->text($location->absoluteUrl()),
                'title' => $title,
                'slug' => $this->text($location->slug()),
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
        $entries = $this->publishedEntries($value);
        usort($entries, fn (Entry $a, Entry $b): int => strcmp($this->text($a->get('title')), $this->text($b->get('title'))));

        $linked = [];
        foreach ($entries as $entry) {
            $linked[$this->postIds->of($entry)] = [
                'link' => $this->text($entry->absoluteUrl()),
                'title' => $this->text($entry->get('title')),
                'slug' => $this->text($entry->slug()),
            ];
        }

        return $linked;
    }

    /**
     * The selected publications' citations, numbered from 1 as WordPress numbers them.
     *
     * Statamic stores a PubMed id and the citation it fetched; a row with no citation is left out.
     *
     * @param  mixed  $rows  The stored rows.
     * @return array<int, array{information: string}> The citations.
     */
    private function publications(mixed $rows): array
    {
        $publications = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            $information = \is_array($row) ? $this->text($row['pubmed_information'] ?? null) : '';
            if ($information !== '') {
                $publications[\count($publications) + 1] = ['information' => $information];
            }
        }

        return $publications;
    }

    /**
     * The published, live entries a relationship names, in stored order.
     *
     * @param  mixed  $value  The stored entry ids.
     * @return list<Entry> The entries.
     */
    private function publishedEntries(mixed $value): array
    {
        $entries = [];
        foreach ($this->stringList($value) as $id) {
            $entry = EntryFacade::find($id);
            if ($entry instanceof Entry && $entry->status() === 'published' && $entry->value('editors_only') !== true) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * The titles of the entries a relationship names, in stored order; one that does not exist is left out.
     *
     * @param  mixed  $value  The stored entry ids.
     * @return list<string> The titles.
     */
    private function entryTitles(mixed $value): array
    {
        $titles = [];
        foreach ($this->stringList($value) as $id) {
            $entry = EntryFacade::find($id);
            $title = $entry instanceof Entry ? $this->text($entry->get('title')) : '';
            if ($title !== '') {
                $titles[] = $title;
            }
        }

        return $titles;
    }

    /**
     * The titles of the terms a field names, in stored order.
     *
     * @param  mixed  $value  The stored slugs, bare or as `taxonomy::slug`.
     * @param  string  $taxonomy  The taxonomy a bare slug belongs to.
     * @param  bool  $keepUnknown  Whether a slug that names no term is given as stored rather than left out.
     * @return list<string> The titles.
     */
    private function termTitles(mixed $value, string $taxonomy, bool $keepUnknown = false): array
    {
        $titles = [];
        foreach ($this->stringList($value) as $reference) {
            $term = $this->term($reference, $taxonomy);
            $title = $term instanceof LocalizedTerm ? $this->text($term->get('title')) : '';
            if ($title !== '') {
                $titles[] = $title;
            } elseif ($keepUnknown) {
                $titles[] = $reference;
            }
        }

        return $titles;
    }

    /**
     * The term a stored reference names.
     *
     * @param  ?string  $reference  A slug, bare or as `taxonomy::slug`.
     * @param  string  $taxonomy  The taxonomy a bare slug belongs to.
     * @return ?LocalizedTerm The term, or null.
     */
    private function term(?string $reference, string $taxonomy): ?LocalizedTerm
    {
        if ($reference === null) {
            return null;
        }

        // `Term::find()` gives a localized term or null; its return is untyped, so anything else is read as none
        $found = Term::find(str_contains($reference, '::') ? $reference : $taxonomy.'::'.$reference);

        // @pest-mutate-ignore: InstanceOfToTrue
        return $found instanceof LocalizedTerm ? $found : null;
    }

    /**
     * A stored scalar or list as a list of non-empty strings.
     *
     * @param  mixed  $value  The stored value.
     * @return list<string> The strings.
     */
    private function stringList(mixed $value): array
    {
        $values = \is_array($value) ? $value : [$value];

        return array_values(array_filter($values, fn (mixed $item): bool => \is_string($item) && $item !== ''));
    }
}
