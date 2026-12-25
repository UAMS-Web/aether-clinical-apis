<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocProviderRepository;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressError;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressPostId;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderEndpoints;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderIndexEndpoint;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderPost;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderPosts;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderShowEndpoint;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheKey;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheRoot;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;
use UAMSWeb\Aether\ClinicalApis\Tests\TestCase;

covers(
    WordPressError::class,
    WordPressPostId::class,
    WordPressProviderIndexEndpoint::class,
    WordPressProviderShowEndpoint::class,
    WordPressProviderPost::class,
    WordPressProviderPosts::class,
    ServiceProvider::class,
);

/**
 * The post objects and the list of the WordPress-shaped set (#44): each post
 * object whole, the order WordPress lists posts in, how long the list is kept,
 * and the paging and filtering WordPress's query parameters ask for.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/WordPressProviderListTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
});

afterEach(function (): void {
    fadApiTearDown();
});

/**
 * Save exposable providers last modified at the given times, each with the WordPress id it was imported with.
 *
 * @param  array<int, int>  $modifiedById  The Unix time each was last modified, by WordPress id.
 */
function wpProviders(array $modifiedById): void
{
    foreach ($modifiedById as $id => $modified) {
        fadApiPerson("prov-{$id}", "provider-{$id}", 'Provider', (string) $id, ['wordpress_source' => ['id' => $id], 'updated_at' => $modified]);
    }
}

/**
 * The ids of a successful index request's posts, in the order given.
 *
 * @return list<mixed>
 */
function wpIds(TestCase $case, string $query = ''): array
{
    return array_column(wpIndex($case, $query), 'id');
}

it('builds the whole post object, its dates in the application time zone and in GMT', function (): void {
    config()->set('app.timezone', 'America/Chicago');
    $people = CollectionFacade::find('people') ?? throw new RuntimeException('The people collection is missing.');
    $people->routes('/people/{slug}');
    $people->save();

    $chapel = wpChapel(['wordpress_source' => ['id' => 77], 'updated_at' => 1766570400]);
    $post = app(WordPressProviderPost::class)->toArray($chapel);

    expect($post)->toBe([
        'id' => 77,
        'date' => '2025-12-24T04:00:00',
        'date_gmt' => '2025-12-24T10:00:00',
        'guid' => ['rendered' => 'http://localhost/people/christine-chapel'],
        'modified' => '2025-12-24T04:00:00',
        'modified_gmt' => '2025-12-24T10:00:00',
        'slug' => 'christine-chapel',
        'status' => 'publish',
        'type' => 'provider',
        'link' => 'http://localhost/people/christine-chapel',
        'title' => ['rendered' => 'Christine Chapel'],
        'author' => 0,
        'featured_media' => 0,
        'template' => '',
        ...array_fill_keys(WordPressProviderPost::TAXONOMIES, []),
        'class_list' => ['post-77', 'provider', 'type-provider', 'status-publish', 'hentry'],
        'acf' => [],
        'provider_meta' => wpMeta($chapel),
        '_links' => [
            'self' => [['href' => 'http://localhost/wp-json/wp/v2/provider/77']],
            'collection' => [['href' => 'http://localhost/wp-json/wp/v2/provider']],
        ],
    ]);
});

it('writes local dates in UTC when the time zone is not one, and an empty link for an entry with no URL', function (mixed $zone): void {
    config()->set('app.timezone', $zone);

    $chapel = wpChapel(['updated_at' => 1766570400]);
    $post = app(WordPressProviderPost::class)->toArray($chapel);
    expect([$post['date'], $post['modified']])->toBe(['2025-12-24T10:00:00', '2025-12-24T10:00:00'])
        ->and([$post['link'], $post['guid'], $post['title'], $post['slug']])->toBe(['', ['rendered' => ''], ['rendered' => 'Christine Chapel'], 'christine-chapel']);
})->with([
    'not a string' => [5],
    'missing' => [null],
]);

it('dates a post by its entry date in a dated collection', function (): void {
    $people = CollectionFacade::find('people') ?? throw new RuntimeException('The people collection is missing.');
    $people->dated(true);
    $people->save();

    $chapel = wpChapel(['updated_at' => 1766570400]);
    $chapel->date(Carbon::parse('2020-01-02 03:04:05', 'UTC'));

    $post = app(WordPressProviderPost::class)->toArray($chapel);

    expect([$post['date_gmt'], $post['modified_gmt']])->toBe(['2020-01-02T03:04:05', '2025-12-24T10:00:00']);
});

it('lists the newest post first, a tie by the higher id first', function (): void {
    wpProviders([10 => 1_700_000_000, 30 => 1_700_000_500, 20 => 1_700_000_500, 40 => 1_600_000_000]);

    expect(wpIds($this))->toBe([30, 20, 10, 40]);
});

it('pages ten posts by default, counts the pages, and offsets each page', function (): void {
    wpProviders(array_combine(range(1, 11), range(1_700_000_011, 1_700_000_001, -1)));

    $this->getJson('/wp-json/wp/v2/provider')->assertOk()->assertJsonCount(10)->assertHeader('X-WP-Total', '11')->assertHeader('X-WP-TotalPages', '2');
    $this->getJson('/wp-json/wp/v2/provider?per_page=')->assertOk()->assertJsonCount(10);

    expect(wpIds($this, '?per_page=2&page=1'))->toBe([1, 2])
        ->and(wpIds($this, '?per_page=2&page=2'))->toBe([3, 4])
        ->and(wpIds($this, '?per_page=5&page=3'))->toBe([11]);

    $this->getJson('/wp-json/wp/v2/provider?per_page=5')->assertHeader('X-WP-TotalPages', '3');
    $this->getJson('/wp-json/wp/v2/provider?per_page=11')->assertHeader('X-WP-TotalPages', '1');
});

it('refuses a page past the last of one post', function (): void {
    wpProviders([5 => 1_700_000_000]);

    $this->getJson('/wp-json/wp/v2/provider?page=2')->assertStatus(400)->assertExactJson([
        'code' => 'rest_post_invalid_page_number',
        'message' => 'The page number requested is larger than the number of pages available.',
        'data' => ['status' => 400],
    ]);
});

it('answers WordPress 400 for a page size or page that is not allowed', function (string $query, string $parameter, string $reason): void {
    $this->getJson("/wp-json/wp/v2/provider?{$query}")->assertStatus(400)->assertHeader('Allow', 'GET')->assertExactJson([
        'code' => 'rest_invalid_param',
        'message' => "Invalid parameter(s): {$parameter}",
        'data' => ['status' => 400, 'params' => [$parameter => $reason]],
    ]);
})->with([
    'a page size of 0' => ['per_page=0', 'per_page', 'per_page must be between 1 (inclusive) and 100 (inclusive)'],
    'a page size over 100' => ['per_page=101', 'per_page', 'per_page must be between 1 (inclusive) and 100 (inclusive)'],
    'a page size with letters after its digits' => ['per_page=5abc', 'per_page', 'per_page must be between 1 (inclusive) and 100 (inclusive)'],
    'a page size given twice' => ['per_page[]=5', 'per_page', 'per_page must be between 1 (inclusive) and 100 (inclusive)'],
    'a page of 0' => ['page=0', 'page', 'page must be greater than or equal to 1'],
    'a page that is not a number' => ['page=first', 'page', 'page must be greater than or equal to 1'],
]);

it('filters by slug exactly, trimmed, and ignores an empty one', function (): void {
    wpProviders([1 => 1_700_000_001, 2 => 1_700_000_002]);
    fadApiPerson('prov-numeric', '100', 'Numeric', 'Slug', ['wordpress_source' => ['id' => 3], 'updated_at' => 1_700_000_000]);

    expect(wpIds($this, '?slug=%20provider-1%20'))->toBe([1])
        ->and(wpIds($this, '?slug=1e2'))->toBe([])
        ->and(wpIds($this, '?slug=100'))->toBe([3])
        ->and(wpIds($this, '?slug='))->toBe([2, 1, 3])
        ->and(wpIds($this, '?slug=,provider-2'))->toBe([2]);
});

it('reads included ids as WordPress absint() reads them', function (): void {
    wpProviders([17 => 1_700_000_001, 4 => 1_700_000_000]);

    expect(wpIds($this, '?include=-17'))->toBe([17])
        ->and(wpIds($this, '?include=17abc,4'))->toBe([17, 4])
        ->and(wpIds($this, '?include=0'))->toBe([])
        ->and(wpIds($this, '?include='))->toBe([17, 4]);
});

it('answers one post by its id read as a number, and no post for an id that is not one', function (): void {
    wpProviders([1 => 1_700_000_001, 4242 => 1_700_000_000]);

    $this->getJson('/wp-json/wp/v2/provider/004242')->assertOk()->assertJsonPath('id', 4242);

    foreach (['abc', '0', '1x'] as $missing) {
        $this->getJson("/wp-json/wp/v2/provider/{$missing}")->assertNotFound()->assertJsonPath('code', 'rest_post_invalid_id');
    }
});

it('keeps the list for the configured time, and not at all for none', function (int $ttl, bool $kept): void {
    config()->set('find_a_doc_api.index_cache_ttl', $ttl);
    wpProviders([5 => 1_700_000_000]);
    expect(wpIds($this))->toBe([5]);

    // A change saved without events clears nothing, so only a list that was not kept shows it
    $person = wpFind('prov-5');
    $person->set('wordpress_source', ['id' => 6]);
    $person->saveQuietly();

    expect(wpIds($this))->toBe($kept ? [5] : [6]);
})->with([
    'one second' => [1, true],
    'none' => [0, false],
]);

it('builds the list when the index is not registered, without keeping it', function (): void {
    wpProviders([5 => 1_700_000_000]);
    $posts = new WordPressProviderPosts(
        app(FindADocProviderRepository::class),
        app(WordPressProviderPost::class),
        new ClinicalApiRegistry(new Repository(['clinical_apis' => ['route_prefix' => 'api']])),
        Cache::store(),
        app(EndpointCacheGeneration::class),
        config(),
        new EndpointCacheRoot,
    );

    expect(array_column($posts->all(), 'id'))->toBe([5]);
});

it('keeps the list in the store `clinical_apis.cache_store` names', function (): void {
    config()->set('cache.stores.wp_endpoints', ['driver' => 'array']);
    config()->set('clinical_apis.cache_store', 'wp_endpoints');
    wpProviders([5 => 1_700_000_000]);

    expect(wpIds($this))->toBe([5]);

    $index = app(ClinicalApiRegistry::class)->find(WordPressProviderEndpoints::INDEX) ?? throw new RuntimeException('The index is not registered.');
    $key = EndpointCacheKey::for($index, ['posts' => 'all'], app(EndpointCacheGeneration::class)->current($index), 'http://localhost');

    expect(Cache::store('wp_endpoints')->has($key))->toBeTrue()
        ->and(Cache::store('array')->has($key))->toBeFalse();
});

it('writes an empty slug and title for an entry with neither', function (): void {
    $chapel = wpChapel(['title' => ['not' => 'a title']]);
    $chapel->slug(null);

    $post = app(WordPressProviderPost::class)->toArray($chapel);

    expect([$post['slug'], $post['title']])->toBe(['', ['rendered' => '']]);
});

it('reads the query as WordPress does where no middleware has trimmed it or emptied it to null', function (array $query, int $count): void {
    wpProviders([1 => 1_700_000_001, 2 => 1_700_000_002]);
    $response = app(WordPressProviderIndexEndpoint::class)(Request::create('/wp-json/wp/v2/provider', 'GET', $query));

    expect($response->getStatusCode())->toBe(200)
        ->and(mustBeArray($response->getData(true), 'the post list'))->toHaveCount($count);
})->with([
    'an empty page size and page' => [['per_page' => '', 'page' => ''], 2],
    'a slug with spaces around it' => [['slug' => [' provider-1 ']], 1],
    'a slug list of nothing but blanks and arrays' => [['slug' => ['', ' ', ['provider-1']]], 2],
    'an include list of a blank and an id' => [['include' => ['', '2']], 1],
]);

it('takes a WordPress id only when it is a whole number above 0, and derives one otherwise', function (mixed $stored, ?int $expected): void {
    $chapel = wpChapel(['wordpress_source' => ['id' => $stored]]);

    expect(app(WordPressPostId::class)->of($chapel))->toBe($expected ?? WordPressPostId::derive('prov-chapel'));
})->with([
    'one' => [1, 1],
    'one as a string' => ['1', 1],
    'zero' => [0, null],
    'zero as a string' => ['0', null],
    'below zero' => [-5, null],
    'digits then letters' => ['5abc', null],
    'true' => [true, null],
]);

it('derives an id from an empty entry id for an entry with none', function (): void {
    $entry = new EntryInstance;
    $entry->collection('people');

    expect(app(WordPressPostId::class)->of($entry))->toBe(WordPressPostId::derive(''));
});
