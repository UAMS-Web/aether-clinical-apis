<?php

declare(strict_types=1);

use Statamic\Assets\Asset as AssetInstance;
use Statamic\Assets\AssetContainer as AssetContainerInstance;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Asset;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Taxonomies\Taxonomy as TaxonomyInstance;
use Statamic\Taxonomies\Term as TermInstance;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressError;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressPostId;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderEndpoints;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderIndexEndpoint;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderMeta;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderPost;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderPosts;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderShowEndpoint;
use UAMSWeb\Aether\ClinicalApis\Testing\AssertsClinicalApiContract;

uses(AssertsClinicalApiContract::class);

covers(
    WordPressError::class,
    WordPressPostId::class,
    WordPressProviderEndpoints::class,
    WordPressProviderIndexEndpoint::class,
    WordPressProviderMeta::class,
    WordPressProviderPost::class,
    WordPressProviderPosts::class,
    WordPressProviderShowEndpoint::class,
);

/**
 * The temporary WordPress-shaped provider endpoints (#44): the providers the
 * Find a Doc set exposes, at `/wp-json/wp/v2/provider` and in the shape the
 * UAMSWP-Find-a-Doc plugin's REST API gives, so the shipped app reads Statamic
 * unchanged until it moves to v1.
 *
 * The shape is pinned by `tests/Fixtures/FindADoc/wordpress-provider.shape.json`,
 * so a key added, removed or retyped fails here.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/WordPressProviderEndpointsTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
});

afterEach(function (): void {
    fadApiTearDown();
});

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
function wpFirstNpi(): mixed
{
    return mustBeArray(wpIndex()[0]['provider_meta'] ?? null, 'provider_meta')['physician_npi'] ?? null;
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
function wpIndex(string $query = ''): array
{
    /** @var list<array<string, mixed>> */
    return mustBeArray(test()->getJson('/wp-json/wp/v2/provider'.$query)->assertOk()->json(), 'the post list');
}

it('answers a bare list of WordPress post objects at the WordPress path, only for exposable providers', function (): void {
    wpCast();

    $response = $this->getJson('/wp-json/wp/v2/provider')
        ->assertOk()
        ->assertHeader('X-WP-Total', '1')
        ->assertHeader('X-WP-TotalPages', '1')
        ->assertHeader('Allow', 'GET')
        ->assertHeader('Content-Type', 'application/json; charset=UTF-8')
        ->assertHeader('Access-Control-Expose-Headers', 'X-WP-Total, X-WP-TotalPages, Link');

    $posts = mustBeArray($response->json(), 'the post list');
    expect($posts)->toBeList()->toHaveCount(1)
        ->and(array_column($posts, 'id'))->toBe([4242])
        ->and(array_keys(mustBeArray($posts[0], 'the post')))->toBe([
            'id', 'date', 'date_gmt', 'guid', 'modified', 'modified_gmt', 'slug', 'status', 'type', 'link', 'title',
            'author', 'featured_media', 'template', ...WordPressProviderPost::TAXONOMIES, 'class_list', 'acf', 'provider_meta', '_links',
        ])
        ->and($response->json('0.type'))->toBe('provider')
        ->and($response->json('0.status'))->toBe('publish')
        ->and($response->json('0.slug'))->toBe('leonard-mccoy')
        ->and($response->json('0._links.self.0.href'))->toEndWith('/wp-json/wp/v2/provider/4242');
});

it('keeps the shape the snapshot records, and the v1 set its envelope', function (): void {
    wpCast();

    $body = json_decode(mustBeString($this->getJson('/wp-json/wp/v2/provider')->getContent(), 'the body'), false, flags: JSON_THROW_ON_ERROR);
    $this->assertClinicalApiMatchesSnapshot(mustBeArray(wpShapeable($body), 'the posts'), dirname(__DIR__, 2).'/Fixtures/FindADoc/wordpress-provider.shape.json');

    $this->getJson('/api/v1/find-a-doc/providers')->assertOk()->assertJsonStructure(['version', 'data']);
});

it('builds provider_meta as WordPress does, NPI and gender included', function (): void {
    wpCast();

    $meta = mustBeArray(wpIndex()[0]['provider_meta'] ?? null, 'provider_meta');

    expect($meta)
        ->toMatchArray([
            'physician_first_name' => 'Leonard',
            'physician_last_name' => 'McCoy',
            'physician_title' => 'Cardiology',
            'physician_npi' => '1234567890',
            'physician_gender' => 'male',
            'physician_accepting_new_patients' => '1',
            'physician_second_opinion' => '1',
            'physician_referral_required' => '0',
            'physician_eligible_appointments' => '1',
            'physician_hidden' => false,
            'physician_patient_types' => 'Adults',
            'physician_youtube_link' => 'https://www.youtube.com/watch?v=x',
            'physician_thumbnail' => null,
            'physician_photo' => null,
            'physician_residency_program' => '',
            'physician_conditions_list' => 'Arrhythmia, Bradycardia',
            'physician_treatments_list' => 'Ablation',
            'physician_expertise_list' => 'Electrophysiology',
            'physician_research_interests' => 'Rhythm',
            'physician_pubmed_author_id' => 'mccoy l',
            'physician_pubmed_count' => '5',
            'physician_pubmed' => [1 => ['information' => 'McCoy L. A paper. 2260.']],
            'physician_faculty_appointment' => [['department' => '', 'title' => 'Professor']],
            'physician_portal' => ['name' => 'MyChart', 'content' => '', 'url' => ['title' => '', 'url' => 'https://mychart.example.org', 'target' => '']],
        ])
        ->and($meta['physician_short_clinical_bio'])->toBe(trim(str_repeat('word ', 30)).' &hellip;')
        ->and($meta['provider_podcast'])->toContain('"Leonard \\\'Bones\\\' McCoy"')
        ->and($meta['physician_education'])->toBe([
            ['type' => 'Post Secondary', 'school' => '', 'degree' => 'MD', 'specialty' => '', 'description' => 'Honors'],
            ['type' => 'Residency', 'school' => '', 'degree' => '', 'specialty' => 'Internal Medicine', 'description' => ''],
        ])
        ->and(array_column(mustBeArray($meta['physician_conditions'], 'conditions'), 'title'))->toBe(['Arrhythmia', 'Bradycardia'])
        ->and($meta)->not->toHaveKey('physician_academic_admin_role');

    $heart = mustBeArray(mustBeArray($meta['physician_locations'], 'locations')[WordPressPostId::derive('loc-heart')] ?? null, 'the heart clinic');
    expect($heart)->toMatchArray([
        'title' => 'Heart Clinic',
        'location_clinic_phone' => '501-555-0111',
        'location_phone_text' => 'Appointment Phone Numbers',
        'location_new_appointments_phone' => '501-555-0112',
        'location_new_appointments_phonetext' => 'New Patients',
        'location_return_appointments_phone' => '501-555-0113',
        'location_return_appointments_phone_text' => 'Returning Patients',
        'location_lat' => 34.75,
        'location_lng' => -92.32,
    ])->and($heart['location_directions'])->toContain('href="https://www.google.com/maps/dir/Current+Location/34.75,-92.32"');
});

it('leaves out every private field the WordPress shape does not carry', function (): void {
    wpCast();

    $body = mustBeString($this->getJson('/wp-json/wp/v2/provider')->getContent(), 'the body');

    foreach (['EPIC-42', 'WD-7', 'mccoy@uams.edu', '501-555-0100'] as $private) {
        expect($body)->not->toContain($private);
    }
});

it('answers one provider by its WordPress id, or a derived one, and WordPress 404 otherwise', function (): void {
    wpCast();
    $mccoy = wpMccoy();
    $mccoy->set('wordpress_source', null);
    $mccoy->saveQuietly();

    $derived = WordPressPostId::derive('prov-mccoy');

    $this->getJson("/wp-json/wp/v2/provider/{$derived}")->assertOk()->assertJsonPath('id', $derived)->assertJsonPath('slug', 'leonard-mccoy')->assertHeader('Allow', 'GET');

    foreach ([4242, WordPressPostId::derive('prov-chekov'), WordPressPostId::derive('prov-sulu'), 'abc'] as $missing) {
        $this->getJson("/wp-json/wp/v2/provider/{$missing}")->assertNotFound()->assertExactJson(['code' => 'rest_post_invalid_id', 'message' => 'Invalid post ID.', 'data' => ['status' => 404]]);
    }
});

it('pages, and filters by slug and include, as WordPress does', function (): void {
    wpCast();
    fadApiPerson('prov-kirk', 'james-kirk', 'James', 'Kirk', ['wordpress_source' => ['id' => '17']]);

    $this->getJson('/wp-json/wp/v2/provider?per_page=1&page=2')->assertOk()->assertHeader('X-WP-Total', '2')->assertHeader('X-WP-TotalPages', '2')->assertJsonCount(1);

    expect(array_column(wpIndex('?per_page=100'), 'id'))->toEqualCanonicalizing([4242, 17])
        ->and(array_column(wpIndex('?slug=james-kirk'), 'id'))->toBe([17])
        ->and(array_column(wpIndex('?slug[]=james-kirk&slug[]=leonard-mccoy'), 'id'))->toEqualCanonicalizing([4242, 17])
        ->and(array_column(wpIndex('?include=4242'), 'id'))->toBe([4242])
        ->and(array_column(wpIndex('?include=1,17'), 'id'))->toBe([17])
        ->and(wpIndex('?slug=nobody'))->toBe([]);

    $this->getJson('/wp-json/wp/v2/provider?page=3')->assertStatus(400)->assertJsonPath('code', 'rest_post_invalid_page_number');

    foreach (['per_page=0', 'per_page=101', 'per_page=x', 'page=0'] as $query) {
        $this->getJson("/wp-json/wp/v2/provider?{$query}")->assertStatus(400)->assertJsonPath('code', 'rest_invalid_param')->assertJsonPath('data.status', 400);
    }
});

it('serves a saved change to a watched entry on the next request', function (): void {
    wpCast();
    expect(wpFirstNpi())->toBe('1234567890');

    $mccoy = wpMccoy();
    $mccoy->set('npi', '1111111111');
    $mccoy->saveQuietly();

    expect(wpFirstNpi())->toBe('1234567890');

    $mccoy->save();
    expect(wpFirstNpi())->toBe('1111111111');
});

it('registers the set whichever add-on serves the Find a Doc set, with no envelope, at the WordPress routes', function (): void {
    $definitions = WordPressProviderEndpoints::definitions(config());

    expect(array_map(fn (EndpointDefinition $definition): ?string => $definition->route, $definitions))->toBe(['wp-json/wp/v2/provider', 'wp-json/wp/v2/provider/{id}'])
        ->and(array_map(fn (EndpointDefinition $definition): bool => $definition->envelope, $definitions))->toBe([false, false])
        ->and(array_map(fn (EndpointDefinition $definition): int => (int) $definition->cacheTtl, $definitions))->toBe([0, 0]);
});

it('crops the portrait on its focal point to both WordPress sizes, as absolute URLs', function (): void {
    wpCast();

    // A portraits container on a disk of this test's own, holding one image with a focal point
    $root = fadApiStacheDirectory().'/portraits-disk';
    config()->set('filesystems.disks.wp-portraits', ['driver' => 'local', 'root' => $root, 'url' => '/portraits']);
    app('files')->ensureDirectoryExists($root);
    // A 1 by 1 JPEG with its metadata, focal point included, already written: Statamic then reads
    // the metadata instead of decoding the image, and the asset is never saved, since saving clears
    // its Glide cache through an image driver; CI runners without GD can run this test
    copy(dirname(__DIR__, 2).'/Fixtures/FindADoc/portrait.jpg', $root.'/mccoy.jpg');
    app('files')->ensureDirectoryExists($root.'/.meta');
    file_put_contents($root.'/.meta/mccoy.jpg.yaml', "data:\n  focus: 30-60-1\nsize: 160\nlast_modified: 1735000000\nwidth: 1\nheight: 1\nmime_type: image/jpeg\nduration: null\n");
    $container = new AssetContainerInstance;
    $container->handle('portraits');
    $container->disk('wp-portraits');
    $container->save();

    $asset = Asset::find('portraits::mccoy.jpg');
    if (! $asset instanceof AssetInstance) {
        throw new RuntimeException('The portrait is missing.');
    }


    $mccoy = wpMccoy();
    $mccoy->set('portrait', 'mccoy.jpg');
    $mccoy->saveQuietly();

    $post = wpIndex()[0];
    $meta = mustBeArray($post['provider_meta'] ?? null, 'provider_meta');
    foreach (['physician_thumbnail' => [253, 337], 'physician_photo' => [778, 1038]] as $key => [$width, $height]) {
        $url = mustBeString($meta[$key] ?? null, $key);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        expect($url)->toStartWith('http')
            ->and($query)->toMatchArray(['w' => (string) $width, 'h' => (string) $height, 'fit' => 'crop-30-60-1']);
    }

    expect($post['class_list'] ?? null)->toContain('has-post-thumbnail');
});

it('serves only the published, visible locations and linked entries', function (): void {
    wpCast();
    $draft = wpEntry('clinical_conditions', 'cond-draft', ['title' => 'Draft Condition']);
    $draftEntry = wpFind($draft);
    $draftEntry->published(false);
    $draftEntry->saveQuietly();

    $hidden = wpEntry('clinical_conditions', 'cond-hidden', ['title' => 'Hidden Condition', 'editors_only' => true]);
    $mccoy = wpMccoy();
    $mccoy->set('conditions', [...mustBeArray($mccoy->get('conditions'), 'conditions'), $draft, $hidden]);
    $mccoy->saveQuietly();

    $meta = mustBeArray(wpIndex()[0]['provider_meta'] ?? null, 'provider_meta');

    expect($meta['physician_conditions_list'])->toBe('Arrhythmia, Bradycardia')
        ->and(array_keys(mustBeArray($meta['physician_conditions'], 'conditions')))->not->toContain(WordPressPostId::derive('cond-draft'), WordPressPostId::derive('cond-hidden'));
});

it('escapes a location title in the directions link', function (): void {
    wpCast();
    $location = wpFind('loc-heart');
    $location->set('title', 'Clinic "A" & <B>');
    $location->saveQuietly();

    $meta = mustBeArray(wpIndex()[0]['provider_meta'] ?? null, 'provider_meta');
    $heart = mustBeArray(mustBeArray($meta['physician_locations'] ?? null, 'locations')[WordPressPostId::derive('loc-heart')] ?? null, 'the clinic');

    expect($heart['location_directions'])->toContain('aria-label="Get Directions to Clinic &quot;A&quot; &amp; &lt;B&gt;"')
        ->and($heart['title'])->toBe('Clinic "A" & <B>');
});

it('answers an empty list, not an error, for any page of no posts, and reads included ids as numbers', function (): void {
    wpCast();

    $this->getJson('/wp-json/wp/v2/provider?slug=nobody&page=2')->assertOk()->assertExactJson([])->assertHeader('X-WP-Total', '0')->assertHeader('X-WP-TotalPages', '0');

    expect(array_column(wpIndex('?include=004242'), 'id'))->toBe([4242])
        ->and(wpIndex('?include=abc'))->toBe([]);
});
