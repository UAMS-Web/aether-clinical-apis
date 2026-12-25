<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Statamic\Events\TermDeleted;
use Statamic\Events\TermSaved;
use Statamic\Facades\Stache;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Taxonomies\Term as TermInstance;
use UAMSWeb\Aether\ClinicalApis\Listeners\ClearTermWatchingEndpointCaches;

covers(ClearTermWatchingEndpointCaches::class);

/**
 * An endpoint's cached responses are cleared when a term in a taxonomy it
 * watches is saved or deleted (#57).
 *
 * The test host's `fixture.cached` endpoint watches the `fixture_terms`
 * taxonomy and counts its handler's calls, so a rebuilt response shows as a
 * higher `call`.
 *
 * @command vendor/bin/pest tests/Integration/TermCacheClearingTest.php
 */
beforeEach(function (): void {
    Cache::flush();

    // Save the terms under a directory of this test's own, so no worker reads another's
    $directory = termCacheClearingDirectory(fresh: true);
    Stache::stores()->each(fn ($store) => $store->directory($directory.'/'.$store->key()));

    foreach (['fixture_terms', 'fixture_other_terms'] as $handle) {
        $taxonomy = Taxonomy::make($handle);
        $taxonomy->title($handle);
        $taxonomy->save();
    }
});

afterEach(function (): void {
    app('files')->deleteDirectory(termCacheClearingDirectory());
});

/**
 * The directory this test saves terms under, made new when asked.
 */
function termCacheClearingDirectory(bool $fresh = false): string
{
    static $directory = '';

    if ($fresh || $directory === '') {
        $directory = sys_get_temp_dir().'/clinical-apis-term-cache-clearing-'.uniqid('', true);
    }

    return $directory;
}

/**
 * Save a term in a taxonomy.
 */
function termCacheClearingTerm(string $taxonomy, string $slug): TermInstance
{
    $term = Term::make();
    if (! $term instanceof TermInstance) {
        throw new LogicException('Statamic made a term of another class.');
    }

    $term->taxonomy($taxonomy);
    $term->slug($slug);
    $term->data(['title' => $slug]);
    $term->save();

    return $term;
}

/**
 * The handler call that answered a GET of the cached fixture endpoint.
 */
function termCacheClearingCall(): mixed
{
    return test()->getJson('/api/v1/fixture/cached/a')->assertOk()->json('data.call');
}

it('rebuilds the response after a term in a watched taxonomy is saved or deleted', function (): void {
    $term = termCacheClearingTerm('fixture_terms', 'board');
    $calls = [termCacheClearingCall(), termCacheClearingCall()];

    // Rename it
    $term->set('title', 'Renamed');
    $term->save();
    $calls[] = termCacheClearingCall();

    // Rename it on the default site, through its localization
    $localized = $term->in('default');
    $localized->set('title', 'Localized');
    $localized->save();
    $calls[] = termCacheClearingCall();

    // Delete it
    $term->delete();
    $calls[] = termCacheClearingCall();

    expect($calls)->toBe([1, 1, 2, 3, 4]);
});

it('keeps the response when a term in a taxonomy it does not watch changes', function (): void {
    $first = termCacheClearingCall();

    $term = termCacheClearingTerm('fixture_other_terms', 'elsewhere');
    $term->set('title', 'Renamed');
    $term->save();
    $term->delete();

    expect([$first, termCacheClearingCall()])->toBe([1, 1]);
});

it('ignores a term event that carries no term', function (string $class): void {
    $first = termCacheClearingCall();

    // Built without its constructor, which takes the term
    $event = new ReflectionClass($class)->newInstanceWithoutConstructor();
    $event->term = 'not a term';

    app(ClearTermWatchingEndpointCaches::class)->handle($event);

    expect([$first, termCacheClearingCall()])->toBe([1, 1]);
})->with([TermSaved::class, TermDeleted::class]);
