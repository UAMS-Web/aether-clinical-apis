<?php

declare(strict_types=1);

use Statamic\Facades\Collection as CollectionFacade;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderPosts;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheRoot;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointDispatcher;

covers(EndpointCacheRoot::class, EndpointDispatcher::class, WordPressProviderPosts::class);

/**
 * Cached provider payloads hold the links of the host each request named
 * (#46): under a site whose URL is relative, a payload cached from one host
 * is never served to another.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/ProviderCacheHostTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
    $people = CollectionFacade::find('people') ?? throw new RuntimeException('The people collection is missing.');
    $people->routes('/people/{slug}');
    $people->save();
    fadApiPerson('prov-mccoy', 'leonard-mccoy', 'Leonard', 'McCoy', ['wordpress_source' => ['id' => 4242]]);
});

afterEach(function (): void {
    fadApiTearDown();
});

it('serves each host the links of its own host, whichever host filled the cache', function (string $path, string $link): void {
    foreach (['a.test', 'b.test', 'a.test'] as $host) {
        expect($this->getJson("http://{$host}{$path}")->assertOk()->json($link))->toBe("http://{$host}/people/leonard-mccoy");
    }
})->with([
    'the v1 index' => ['/api/v1/find-a-doc/providers', 'data.0.url'],
    'the v1 provider' => ['/api/v1/find-a-doc/providers/prov-mccoy', 'data.url'],
    'the WordPress list' => ['/wp-json/wp/v2/provider', '0.link'],
    'the WordPress provider' => ['/wp-json/wp/v2/provider/4242', 'link'],
]);

it('reads the root URL Statamic builds links on, or the one a resolver gives', function (): void {
    $this->get('http://a.test/api/v1/find-a-doc/providers');

    expect((new EndpointCacheRoot)->current())->toBe('http://a.test')
        ->and(new EndpointCacheRoot(fn (): string => 'https://given.test')->current())->toBe('https://given.test');
});
