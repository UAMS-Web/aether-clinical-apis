<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\PendingCommand;
use Statamic\Entries\Entry as EntryInstance;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntryScheduleReached;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\Console\Commands\ClearEndpointCacheCommand;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Listeners\ClearWatchingEndpointCaches;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;

covers(ClearWatchingEndpointCaches::class, ClearEndpointCacheCommand::class, EndpointCacheGeneration::class, ServiceProvider::class);

/**
 * An endpoint's cached responses are cleared when an entry in a collection it
 * watches changes, and on command; its cache time still bounds them otherwise.
 *
 * The test host's `fixture.cached` endpoint watches `fixture_watched` and
 * counts its handler's calls, so a rebuilt response shows as a higher `call`.
 *
 * @command vendor/bin/pest tests/Integration/EndpointCacheClearingTest.php
 */
beforeEach(function (): void {
    Cache::flush();

    // Save the entries under a directory of this test's own, so no worker reads another's
    $directory = cacheClearingStacheDirectory(fresh: true);
    Stache::stores()->each(fn ($store) => $store->directory($directory.'/'.$store->key()));

    foreach (['fixture_watched', 'fixture_other'] as $handle) {
        $collection = CollectionFacade::make($handle);
        $collection->title($handle);
        $collection->save();
    }
});

afterEach(function (): void {
    app('files')->deleteDirectory(cacheClearingStacheDirectory());
});

/**
 * The directory this test saves entries under, made new when asked.
 */
function cacheClearingStacheDirectory(bool $fresh = false): string
{
    static $directory = '';

    if ($fresh || $directory === '') {
        $directory = sys_get_temp_dir().'/clinical-apis-cache-clearing-'.uniqid('', true);
    }

    return $directory;
}

/**
 * Save a published entry in a collection.
 */
function cacheClearingEntry(string $collection, string $id): EntryInstance
{
    $entry = new EntryInstance;
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->data(['title' => $id]);
    $entry->save();

    return $entry;
}

/**
 * Run `clinical-apis:cache-clear` with the given arguments, for its expectations.
 *
 * @param  array<string, string>  $arguments  The command's arguments.
 */
function cacheClearingArtisan(array $arguments = []): PendingCommand
{
    $command = test()->artisan('clinical-apis:cache-clear', $arguments);

    return $command instanceof PendingCommand ? $command : throw new LogicException('Artisan ran the command without expectations.');
}

/**
 * The handler call that answered a GET of the cached fixture endpoint.
 */
function cacheClearingCall(string $path = '/api/v1/fixture/cached/a'): mixed
{
    return test()->getJson($path)->assertOk()->json('data.call');
}

it('keeps answering from the cache while nothing changes', function (): void {
    expect([cacheClearingCall(), cacheClearingCall()])->toBe([1, 1]);
});

it('rebuilds the response after an entry in a watched collection is saved, unpublished or deleted', function (): void {
    $entry = cacheClearingEntry('fixture_watched', 'watched-1');
    $calls = [cacheClearingCall()];

    // Save it again
    $entry->set('title', 'Changed');
    $entry->save();
    $calls[] = cacheClearingCall();
    $calls[] = cacheClearingCall();

    // Unpublish it
    $entry->published(false);
    $entry->save();
    $calls[] = cacheClearingCall();

    // Delete it
    $entry->delete();
    $calls[] = cacheClearingCall();

    expect($calls)->toBe([1, 2, 2, 3, 4]);
});

it('rebuilds the response after an entry in a watched collection reaches its scheduled date', function (): void {
    $entry = cacheClearingEntry('fixture_watched', 'watched-2');
    $first = cacheClearingCall();

    EntryScheduleReached::dispatch($entry);

    expect([$first, cacheClearingCall()])->toBe([1, 2]);
});

it('ignores an entry event that carries no entry', function (): void {
    $first = cacheClearingCall();

    // Built without its constructor, which reads the entry
    $event = new ReflectionClass(EntrySaved::class)->newInstanceWithoutConstructor();
    $event->entry = 'not an entry';

    app(ClearWatchingEndpointCaches::class)->handle($event);

    expect([$first, cacheClearingCall()])->toBe([1, 1]);
});

it('leaves the cache alone for an entry in a collection no endpoint watches', function (): void {
    $first = cacheClearingCall();

    $entry = cacheClearingEntry('fixture_other', 'other-1');
    $entry->set('title', 'Changed');
    $entry->save();
    $entry->delete();

    expect([$first, cacheClearingCall()])->toBe([1, 1]);
});

it('clears only the endpoints that watch the collection', function (): void {
    // `fixture.cached.v2` shares the handler but watches nothing
    $before = [cacheClearingCall(), cacheClearingCall('/api/v2/fixture/cached/a')];

    cacheClearingEntry('fixture_watched', 'watched-3');

    expect($before)->toBe([1, 2])
        ->and([cacheClearingCall(), cacheClearingCall('/api/v2/fixture/cached/a')])->toBe([3, 2]);
});

it('still lets a response lapse at the cache time when no event arrives', function (): void {
    $first = cacheClearingCall();

    $this->travel(59)->seconds();
    $within = cacheClearingCall();

    $this->travel(2)->seconds();

    expect([$first, $within, cacheClearingCall()])->toBe([1, 1, 2]);
});

it('clears every endpoint with `clinical-apis:cache-clear`', function (): void {
    $before = [cacheClearingCall(), cacheClearingCall('/api/v2/fixture/cached/a')];

    $count = \count(app(ClinicalApiRegistry::class)->all());

    cacheClearingArtisan()
        ->expectsOutput("Cleared the cached responses of {$count} clinical API endpoint(s).")
        ->assertExitCode(0);

    expect($before)->toBe([1, 2])
        ->and([cacheClearingCall(), cacheClearingCall('/api/v2/fixture/cached/a')])->toBe([3, 4]);
});

it('clears one endpoint with `clinical-apis:cache-clear <key>`', function (): void {
    $before = [cacheClearingCall(), cacheClearingCall('/api/v2/fixture/cached/a')];

    cacheClearingArtisan(['key' => 'fixture.cached.v2'])
        ->expectsOutput('Cleared the cached responses of [fixture.cached.v2].')
        ->assertExitCode(0);

    expect($before)->toBe([1, 2])
        ->and([cacheClearingCall(), cacheClearingCall('/api/v2/fixture/cached/a')])->toBe([1, 3]);
});

it('fails, naming the key, for a key no endpoint is registered under', function (): void {
    $first = cacheClearingCall();

    cacheClearingArtisan(['key' => 'no.such.endpoint'])
        ->expectsOutput('No clinical API endpoint is registered with the key [no.such.endpoint].')
        ->assertExitCode(1);

    expect([$first, cacheClearingCall()])->toBe([1, 1]);
});
