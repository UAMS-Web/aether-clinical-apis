<?php

declare(strict_types=1);

use Illuminate\Support\HtmlString;
use Statamic\Assets\AssetContainer;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Asset;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Taxonomy;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use Statamic\Taxonomies\Term as TermInstance;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderMeta;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

/**
 * The fixtures the WordPress-shaped provider endpoint tests share (#44): the
 * standard Find a Doc cast with McCoy given every field the WordPress shape
 * reads, and helpers that read the post list.
 */

/**
 * Save a published entry in a collection, making the collection when it is missing.
 *
 * @param  string  $collection  The collection's handle.
 * @param  string  $id  The entry id.
 * @param  array<string, mixed>  $data  The entry's data, its title included.
 */
function wpEntry(string $collection, string $id, array $data): string
{
    if (CollectionFacade::find($collection) === null) {
        $made = CollectionFacade::make($collection);
        $made->title($collection);
        $made->save();
    }

    $entry = new EntryInstance;
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->data($data);
    $entry->saveQuietly();

    return $id;
}

/**
 * The standard cast, with McCoy given every field the WordPress shape reads and the WordPress id he was imported with.
 */
function wpCast(): void
{
    fadApiCast();

    // A patient portal on the provider's first location
    $portals = new TaxonomyInstance;
    $portals->handle('portals');
    $portals->save();

    $portal = new TermInstance;
    $portal->taxonomy('portals');
    $portal->slug('mychart');
    $portal->dataForLocale('default', ['title' => 'MyChart', 'official_website' => 'https://mychart.example.org']);
    $portal->save();

    $location = wpEntry('clinical_locations', 'loc-heart', [
        'title' => 'Heart Clinic',
        'portals' => 'mychart',
        'phone' => '+15015550111',
        'phone_appointment_query' => true,
        'phone_appointment_new' => '+15015550112',
        'phone_appointment_return_query' => true,
        'phone_appointment_return' => '+15015550113',
        'map' => ['lat' => 34.75, 'lng' => -92.32, 'zoom' => 15],
    ]);

    $mccoy = wpMccoy();
    $mccoy->merge([
        'wordpress_source' => ['site' => 'uamshealth', 'id' => 4242, 'type' => 'provider'],
        'clinical_locations' => [$location, fadApiLocationId()],
        'bio_clinical' => '<p>'.str_repeat('word ', 40).'</p>',
        'second_opinions_query' => true,
        'appointments_query' => true,
        'patient_types' => [wpEntry('patient_types', 'pt-adult', ['title' => 'Adults'])],
        'clinical_video_url' => 'https://www.youtube.com/watch?v=x',
        'podcast_guest_name_uams_health_talk' => "Leonard 'Bones' McCoy",
        'language' => ['en', 'es'],
        'conditions' => [wpEntry('clinical_conditions', 'cond-b', ['title' => 'Bradycardia']), wpEntry('clinical_conditions', 'cond-a', ['title' => 'Arrhythmia'])],
        'treatments' => [wpEntry('clinical_services', 'svc-a', ['title' => 'Ablation'])],
        'expertise' => [wpEntry('clinical_expertise', 'exp-a', ['title' => 'Electrophysiology'])],
        'education' => [['type' => 'post_secondary', 'degree_free_text' => 'MD', 'notes' => 'Honors']],
        'training' => [['type' => 'medical_residency', 'specialty_free_text' => 'Internal Medicine']],
        'job_title' => [['type' => 'faculty_role_title', 'title' => ['mode' => 'unstructured', 'value' => 'Professor']]],
        'research_interests_free_text' => 'Rhythm',
        'research_publication_select' => [['pubmed_information' => 'McCoy L. A paper. 2260.']],
        'pubmed_author_id' => 'mccoy l',
        'research_publication_display_count' => 5,
    ]);
    $mccoy->saveQuietly();
}

/**
 * A saved entry by id.
 */
function wpFind(string $id): EntryInstance
{
    $entry = Entry::find($id);

    return $entry instanceof EntryInstance ? $entry : throw new RuntimeException("The entry [{$id}] is missing.");
}

/**
 * McCoy's entry.
 */
function wpMccoy(): EntryInstance
{
    return wpFind('prov-mccoy');
}

/**
 * The NPI the index answers for its first provider.
 */
function wpFirstNpi(TestCase $case): mixed
{
    return mustBeArray(wpIndex($case)[0]['provider_meta'] ?? null, 'provider_meta')['physician_npi'] ?? null;
}

/**
 * A response's JSON with objects kept as objects, and every object keyed by WordPress id reduced to its fullest entry keyed `{id}`, so the shape does not record ids.
 *
 * @param  mixed  $value  The decoded JSON.
 * @return mixed The JSON, with the id keys replaced.
 */
function wpShapeable(mixed $value): mixed
{
    if (is_array($value)) {
        return array_map(wpShapeable(...), $value);
    }

    if (! $value instanceof stdClass) {
        return $value;
    }

    $copy = new stdClass;
    foreach (get_object_vars($value) as $key => $child) {
        $copy->{$key} = wpShapeable($child);
    }

    foreach (['physician_locations', 'physician_conditions', 'physician_treatments', 'physician_expertise', 'physician_pubmed'] as $keyedById) {
        if (isset($copy->{$keyedById}) && $copy->{$keyedById} instanceof stdClass) {
            // Keep the fullest entry: a location without a map has no pin or directions
            $fullest = null;
            foreach (get_object_vars($copy->{$keyedById}) as $child) {
                $fullest = $child instanceof stdClass && (! $fullest instanceof stdClass || count(get_object_vars($child)) > count(get_object_vars($fullest))) ? $child : $fullest;
            }

            $copy->{$keyedById} = (object) ['{id}' => $fullest];
        }
    }

    return $copy;
}

/**
 * The decoded post list of a successful index request.
 *
 * @return list<array<string, mixed>>
 */
function wpIndex(TestCase $case, string $query = ''): array
{
    /** @var list<array<string, mixed>> */
    return mustBeArray($case->getJson('/wp-json/wp/v2/provider'.$query)->assertOk()->json(), 'the post list');
}

/**
 * Save a term with a title, making its taxonomy when it is missing.
 *
 * @param  string  $taxonomy  The taxonomy's handle.
 * @param  string  $slug  The term's slug.
 * @param  string  $title  The term's title.
 * @param  array<string, mixed>  $data  More of the term's data.
 */
function wpTerm(string $taxonomy, string $slug, string $title, array $data = []): string
{
    if (Taxonomy::find($taxonomy) === null) {
        $made = new TaxonomyInstance;
        $made->handle($taxonomy);
        $made->save();
    }

    $term = new TermInstance;
    $term->taxonomy($taxonomy);
    $term->slug($slug);
    $term->dataForLocale('default', ['title' => $title, ...$data]);
    $term->save();

    return $slug;
}

/**
 * A provider with every field the WordPress shape reads filled, and none of them from the standard cast, unsaved.
 *
 * @param  array<string, mixed>  $fields  Overrides and extra fields.
 */
function wpChapel(array $fields = []): EntryInstance
{
    $location = wpEntry('clinical_locations', 'loc-lab', [
        'title' => 'Lab',
        'portals' => ['', 'portal-plain'],
        'phone' => '501-555-0120',
        'phone_appointment_query' => true,
        'phone_appointment_new' => '15015550121',
        'phone_appointment_return_query' => false,
        'phone_appointment_return' => '+15015550122',
        'map' => ['lat' => '34.5', 'lng' => '-92.25'],
    ]);
    wpTerm('portals', 'portal-plain', 'Portal Without a Site');

    $entry = new EntryInstance;
    $entry->collection('people');
    $entry->id('prov-chapel');
    $entry->slug('christine-chapel');
    $entry->data([
        ...fadApiBaseFields(),
        'title' => 'Christine Chapel',
        'person_name' => [
            'first_name' => ['text' => 'Christine'],
            'middle_name' => ['text' => 'Anne'],
            'last_name' => ['text' => 'Chapel'],
            'generational_suffix' => 'III',
        ],
        'credentials' => [wpTerm('credentials', 'rn', 'RN'), wpTerm('credentials', 'phd', 'PhD'), 'unknown-credential'],
        'clinical_specializations' => ['', 'missing-specialization', wpEntry('clinical_specializations', 'spec-nursing', ['title' => 'Nursing', 'title_occupation' => 'Nurse Practitioner'])],
        'service_line' => ['', wpEntry('service_lines', 'sl-research', ['title' => 'Research']), wpEntry('service_lines', 'sl-other', ['title' => 'Other'])],
        'bio_clinical' => '<p>Long bio</p>',
        'bio_clinical_short' => '<p>Short bio</p>',
        'clinical_focus' => [['type' => 'text', 'text' => '<p>One</p>'], ['type' => 'image', 'image' => 'x.jpg'], 'not a set', ['type' => 'text', 'text' => new HtmlString('<p>Two</p>')]],
        'bio_academic' => new HtmlString('<p>Academic</p>'),
        'bio_research' => ['not', 'sets'],
        'gender' => 'Female',
        'accepting_patients_query' => false,
        'second_opinions_query' => '',
        'patient_types' => [wpEntry('patient_types', 'pt-child', ['title' => 'Children']), 'missing-type', wpEntry('patient_types', 'pt-untitled', ['title' => '']), wpEntry('patient_types', 'pt-teen', ['title' => 'Teens'])],
        'npi' => 1987654321,
        'clinical_video_url' => ['not', 'text'],
        'hidden_from_provider_list_query' => 'yes',
        'language' => ['fr', 'zz-unknown', ''],
        'appointments_query' => false,
        'referral_required' => true,
        'portrait' => ['', 'second.jpg'],
        'clinical_locations' => [$location],
        'education' => [
            'not a row',
            ['type' => 'post_secondary', 'enabled' => false, 'degree_free_text' => 'Hidden'],
            ['type' => 'graduate_education', 'organization' => [wpTerm('education_organizations', 'state-u', 'State University'), 'Second School'], 'activity' => ['unknown-degree'], 'degree_free_text' => 'Ignored', 'field_of_study_free_text' => 'Nursing Science'],
        ],
        'training' => [
            ['type' => 'medical_fellowship', 'organization' => 'Free Hospital', 'activity' => wpTerm('credentials', 'msn', 'MSN'), 'specialty' => [wpTerm('specialties', 'onc', 'Oncology'), wpTerm('specialties', 'hem', 'Hematology')], 'specialty_free_text' => 'Ignored', 'notes' => 'Chief fellow'],
            ['type' => 'medical_internship', 'specialty_free_text' => 'Surgery'],
        ],
        'job_title' => [
            'not a row',
            ['type' => 'faculty_role_title', 'enabled' => false, 'title' => 'Hidden'],
            ['type' => 'faculty_role_title', 'department' => ['missing-dept', wpEntry('departments', 'dept-nursing', ['title' => 'Nursing']), wpEntry('departments', 'dept-other', ['title' => 'Other'])], 'title' => 'Assistant Professor'],
            ['type' => 'academic_leadership_role', 'title' => ['mode' => 'unstructured', 'value' => '  Vice Chair  ']],
            ['type' => 'academic_leadership_role', 'title' => ['mode' => 'structured', 'configuration' => 'faculty', 'role' => 'professor']],
        ],
        'certifications' => ['not a row', ['activity' => [wpTerm('certifications', 'acls', 'ACLS'), 'missing-cert']], ['activity' => wpTerm('certifications', 'bls', 'BLS')], ['activity' => 'acls', 'enabled' => false]],
        'member_of' => [['organization' => wpTerm('membership_organizations', 'ana', 'ANA')]],
        'conditions' => ['missing-condition', wpEntry('clinical_conditions', 'cond-z', ['title' => 'Zoster'])],
        'research_interests_free_text' => 'Vaccines',
        'research_profile_url' => 'https://profiles.example.org/chapel',
        'research_publication_select' => ['not a row', ['pubmed_information' => ''], ['pubmed_information' => 'Chapel C. First.'], ['pubmed_id' => '1'], ['pubmed_information' => 'Chapel C. Second.']],
        'pubmed_author_id' => 7,
        'research_publication_display_count' => '12',
        ...$fields,
    ]);

    return $entry;
}

/**
 * The `provider_meta` object for an entry.
 *
 * @return array<string, mixed>
 */
function wpMeta(EntryInstance $person): array
{
    return app(WordPressProviderMeta::class)->toArray($person);
}

/**
 * A portraits container on a disk of this test's own, holding `mccoy.jpg` with a focal point.
 *
 * The image's metadata, focal point included, is written beside it, so
 * Statamic reads the metadata instead of decoding the image, and the asset is
 * never saved, since saving clears its Glide cache through an image driver:
 * a runner without GD can run the tests that use it.
 */
function wpPortrait(): void
{
    $root = fadApiStacheDirectory().'/portraits-disk';
    config()->set('filesystems.disks.wp-portraits', ['driver' => 'local', 'root' => $root, 'url' => '/portraits']);
    app('files')->ensureDirectoryExists($root.'/.meta');
    copy(__DIR__.'/../Fixtures/FindADoc/portrait.jpg', $root.'/mccoy.jpg');
    file_put_contents($root.'/.meta/mccoy.jpg.yaml', "data:\n  focus: 30-60-1\nsize: 160\nlast_modified: 1735000000\nwidth: 1\nheight: 1\nmime_type: image/jpeg\nduration: null\n");

    $container = new AssetContainer;
    $container->handle('portraits');
    $container->disk('wp-portraits');
    $container->save();

    if (! Asset::find('portraits::mccoy.jpg') instanceof Statamic\Assets\Asset) {
        throw new RuntimeException('The portrait is missing.');
    }
}
