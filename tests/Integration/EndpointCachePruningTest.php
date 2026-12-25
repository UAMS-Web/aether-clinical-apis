<?php

declare(strict_types=1);

use Illuminate\Cache\FileStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\Console\Commands\PruneEndpointCacheCommand;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheKey;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheStore;
use UAMSWeb\Aether\ClinicalApis\ServiceProvider;

covers(PruneEndpointCacheCommand::class, EndpointCacheStore::class, ServiceProvider::class);

/**
 * `clinical-apis:cache-prune` deletes the responses a clear leaves behind on
 * the file and database stores, and nothing else.
 *
 * The test host's `fixture.cached` endpoint is cached for 60 seconds, so a
 * response cached at the start has expired once the clock has moved 60.
 *
 * @command vendor/bin/pest tests/Integration/EndpointCachePruningTest.php
 */
beforeEach(function (): void {
    config()->set('cache.stores.clinical_apis_files', ['driver' => 'file', 'path' => pruningDirectory(fresh: true)]);
    config()->set('database.connections.clinical_apis_pruning', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    config()->set('cache.stores.clinical_apis_rows', ['driver' => 'database', 'connection' => 'clinical_apis_pruning', 'table' => 'cache']);
    $this->freezeSecond();
});

afterEach(function (): void {
    app('files')->deleteDirectory(pruningDirectory());
});

/**
 * The file store's directory for this test, made new when asked.
 */
function pruningDirectory(bool $fresh = false): string
{
    static $directory = '';

    if ($fresh || $directory === '') {
        $directory = sys_get_temp_dir().'/clinical-apis-pruning-'.uniqid('', true);
    }

    return $directory;
}

/**
 * Create the database store's `cache` table.
 */
function pruningCreateTable(): void
{
    Schema::connection('clinical_apis_pruning')->create('cache', function (Blueprint $table): void {
        $table->string('key')->primary();
        $table->mediumText('value');
        $table->integer('expiration');
    });
}

/**
 * Request `fixture.cached` for one id, so its response is cached.
 */
function pruningRequest(string $id): void
{
    test()->getJson("/api/v1/fixture/cached/{$id}")->assertOk();
}

/**
 * The key `fixture.cached`'s response for one id is cached under now.
 */
function pruningKey(string $id): string
{
    $definition = app(ClinicalApiRegistry::class)->find('fixture.cached') ?? throw new RuntimeException('The fixture is not registered.');

    return EndpointCacheKey::for($definition, ['id' => $id], app(EndpointCacheGeneration::class)->current($definition), 'http://localhost');
}

/**
 * Run `clinical-apis:cache-prune`, for its expectations.
 */
function pruningCommand(): PendingCommand
{
    $command = test()->artisan('clinical-apis:cache-prune');
    if (! $command instanceof PendingCommand) {
        throw new RuntimeException('Artisan returned no pending command.');
    }

    return $command;
}

/**
 * The path the file store keeps a key's item at.
 */
function pruningPath(string $key): string
{
    $store = Cache::store('clinical_apis_files')->getStore();
    if (! $store instanceof FileStore) {
        throw new RuntimeException('The store is not a file store.');
    }

    return $store->path($key);
}

/**
 * The keys of the database store's rows.
 *
 * @return list<string>
 */
function pruningRowKeys(): array
{
    /** @var list<string> */
    return DB::connection('clinical_apis_pruning')->table('cache')->orderBy('key')->pluck('key')->all();
}

it('keeps the responses in the store `clinical_apis.cache_store` names, not the default one', function (): void {
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');
    pruningRequest('1');

    expect(pruningPath(pruningKey('1')))->toBeFile()
        ->and(Cache::store('array')->has(pruningKey('1')))->toBeFalse();
});

it('uses the default store when `clinical_apis.cache_store` is empty', function (): void {
    config()->set('clinical_apis.cache_store', '');
    pruningRequest('1');

    expect(Cache::store('array')->has(pruningKey('1')))->toBeTrue()
        ->and(EndpointCacheStore::name(config()))->toBe('array');
});

it('deletes the cleared responses from a file store of their own once they expire, and keeps the rest', function (): void {
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');
    pruningRequest('1');
    pruningRequest('2');
    $cleared = [pruningPath(pruningKey('1')), pruningPath(pruningKey('2'))];
    expect(Artisan::call('clinical-apis:cache-clear', ['key' => 'fixture.cached']))->toBe(0);
    $definition = app(ClinicalApiRegistry::class)->find('fixture.cached') ?? throw new RuntimeException('The fixture is not registered.');
    $generation = pruningPath(EndpointCacheGeneration::keyFor($definition));
    $stray = pruningDirectory().'/not-a-cache-item.txt';
    file_put_contents($stray, 'not an expiry');
    $short = pruningDirectory().'/short-number.txt';
    file_put_contents($short, '12345');

    // Before the cache time has passed, nothing has expired
    $this->travel(59)->seconds();
    pruningCommand()->expectsOutput('Deleted 0 expired clinical API response(s) from the [clinical_apis_files] cache store.')->assertSuccessful();
    expect($cleared[0])->toBeFile()->and($cleared[1])->toBeFile();

    // At the cache time the cleared responses go, and the live one, the generation and the stray file stay
    $this->travel(1)->seconds();
    pruningRequest('1');
    $live = pruningPath(pruningKey('1'));
    pruningCommand()->expectsOutput('Deleted 2 expired clinical API response(s) from the [clinical_apis_files] cache store.')->assertSuccessful();

    expect($cleared[0])->not->toBeFile()
        ->and($cleared[1])->not->toBeFile()
        ->and($live)->toBeFile()
        ->and($generation)->toBeFile()
        ->and($stray)->toBeFile()
        ->and($short)->toBeFile();
});

it('prunes an empty file store whose directory does not exist yet', function (): void {
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    pruningCommand()->expectsOutput('Deleted 0 expired clinical API response(s) from the [clinical_apis_files] cache store.')->assertSuccessful();
});

it("refuses the application's default file store, whose files are not only the endpoints'", function (): void {
    config()->set('cache.default', 'clinical_apis_files');
    config()->set('clinical_apis.cache_store');

    $file = pruningDirectory().'/aa/bb/expired';
    app('files')->ensureDirectoryExists(dirname($file));
    file_put_contents($file, '0000000001'.serialize('x'));

    pruningCommand()
        ->expectsOutputToContain("the application's default cache store [clinical_apis_files]")
        ->assertFailed();
    expect($file)->toBeFile();
});

it('refuses a file store whose directory another configured store uses, naming it', function (): void {
    config()->set('cache.stores.clinical_apis_twin', ['driver' => 'file', 'path' => pruningDirectory().'/']);
    config()->set('cache.stores.clinical_apis_elsewhere', ['driver' => 'file', 'path' => pruningDirectory().'-elsewhere']);
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    $status = Artisan::call('clinical-apis:cache-prune');

    expect($status)->toBe(1)
        ->and(Artisan::output())->toContain('whose directory overlaps one the [clinical_apis_twin] store also uses')
        ->not->toContain('clinical_apis_elsewhere');
});

it("refuses a file store whose directory holds, or is held in, another store's directory or lock directory", function (string $setting, string $relative): void {
    $other = $relative === '..' ? dirname(pruningDirectory()) : pruningDirectory().'/'.$relative;
    config()->set('cache.stores.clinical_apis_neighbor', ['driver' => 'file', 'path' => sys_get_temp_dir().'/clinical-apis-elsewhere-'.uniqid('', true), $setting => $other]);
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    pruningCommand()
        ->expectsOutputToContain('whose directory overlaps one the [clinical_apis_neighbor] store also uses')
        ->assertFailed();
})->with([
    'a store inside it' => ['path', 'data'],
    'a store holding it' => ['path', '..'],
    'a lock directory inside it' => ['lock_path', 'locks'],
]);

it('names a store once when both its directory and its lock directory overlap', function (): void {
    config()->set('cache.stores.clinical_apis_neighbor', ['driver' => 'file', 'path' => pruningDirectory().'/data', 'lock_path' => pruningDirectory().'/locks']);
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    expect(Artisan::call('clinical-apis:cache-prune'))->toBe(1)
        ->and(Artisan::output())->toContain('one the [clinical_apis_neighbor] store also uses')
        ->not->toContain('[clinical_apis_neighbor], [clinical_apis_neighbor]');
});

it("prunes a store whose directory only shares the start of another store's name", function (): void {
    config()->set('cache.stores.clinical_apis_neighbor', ['driver' => 'file', 'path' => substr(pruningDirectory(), 0, -1)]);
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    pruningCommand()->expectsOutput('Deleted 0 expired clinical API response(s) from the [clinical_apis_files] cache store.')->assertSuccessful();
});

it('refuses a store whose path reaches the same place through `..`', function (): void {
    app('files')->ensureDirectoryExists(pruningDirectory().'-parent/sub');
    config()->set('cache.stores.clinical_apis_files', ['driver' => 'file', 'path' => pruningDirectory().'-parent/store']);
    config()->set('cache.stores.clinical_apis_neighbor', ['driver' => 'file', 'path' => pruningDirectory().'-parent/sub/../store/data']);
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    try {
        pruningCommand()->expectsOutputToContain('one the [clinical_apis_neighbor] store also uses')->assertFailed();
    } finally {
        app('files')->deleteDirectory(pruningDirectory().'-parent');
    }
});

it("refuses a store whose existing directory holds another store's existing directory", function (): void {
    app('files')->ensureDirectoryExists(pruningDirectory().'/data');
    config()->set('cache.stores.clinical_apis_neighbor', ['driver' => 'file', 'path' => pruningDirectory().'/data']);
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    pruningCommand()->expectsOutputToContain('one the [clinical_apis_neighbor] store also uses')->assertFailed();
});

it('refuses a store held in another store at the filesystem root', function (): void {
    // The root of the drive or filesystem the store's directory is on
    $root = pruningDirectory();
    while (dirname($root) !== $root) {
        $root = dirname($root);
    }

    config()->set('cache.stores.clinical_apis_neighbor', ['driver' => 'file', 'path' => $root]);
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    pruningCommand()->expectsOutputToContain('one the [clinical_apis_neighbor] store also uses')->assertFailed();
});

it('prunes a store beside another one under a directory neither has made yet', function (): void {
    app('files')->ensureDirectoryExists(pruningDirectory().'-parent');
    config()->set('cache.stores.clinical_apis_files', ['driver' => 'file', 'path' => pruningDirectory().'-parent/shared/store']);
    config()->set('cache.stores.clinical_apis_neighbor', ['driver' => 'file', 'path' => pruningDirectory().'-parent/shared/other']);
    config()->set('clinical_apis.cache_store', 'clinical_apis_files');

    try {
        pruningCommand()->expectsOutput('Deleted 0 expired clinical API response(s) from the [clinical_apis_files] cache store.')->assertSuccessful();
    } finally {
        app('files')->deleteDirectory(pruningDirectory().'-parent');
    }
});

it('deletes only the expired endpoint rows from a shared database store', function (): void {
    pruningCreateTable();
    config()->set('clinical_apis.cache_store', 'clinical_apis_rows');
    pruningRequest('1');
    pruningRequest('2');
    $prefix = Cache::store('clinical_apis_rows')->getStore()->getPrefix();
    $cleared = [$prefix.pruningKey('1'), $prefix.pruningKey('2')];
    expect(Artisan::call('clinical-apis:cache-clear', ['key' => 'fixture.cached']))->toBe(0);
    $definition = app(ClinicalApiRegistry::class)->find('fixture.cached') ?? throw new RuntimeException('The fixture is not registered.');

    // Another item of the application's that has expired, and one whose key only the LIKE wildcard matches
    DB::connection('clinical_apis_pruning')->table('cache')->insert([
        ['key' => $prefix.'other:item', 'value' => serialize('x'), 'expiration' => 1],
        ['key' => $prefix.'clinical-apis:look-alike', 'value' => serialize('x'), 'expiration' => 1],
    ]);

    // Before the cache time has passed, only the endpoints' unexpired rows are there
    $this->travel(59)->seconds();
    pruningCommand()->expectsOutput('Deleted 0 expired clinical API response(s) from the [clinical_apis_rows] cache store.')->assertSuccessful();
    expect(pruningRowKeys())->toContain(...$cleared);

    // At the cache time the cleared rows go, and every other row stays
    $this->travel(1)->seconds();
    pruningRequest('1');
    $live = $prefix.pruningKey('1');
    $before = pruningRowKeys();
    pruningCommand()->expectsOutput('Deleted 2 expired clinical API response(s) from the [clinical_apis_rows] cache store.')->assertSuccessful();

    expect(pruningRowKeys())->toEqual(array_values(array_diff($before, $cleared)))
        ->and(pruningRowKeys())->toContain($live, $prefix.EndpointCacheGeneration::keyFor($definition), $prefix.'other:item', $prefix.'clinical-apis:look-alike')
        ->and(pruningRowKeys())->toHaveCount(4);
});

it('deletes more expired rows than one statement carries', function (): void {
    pruningCreateTable();
    config()->set('clinical_apis.cache_store', 'clinical_apis_rows');
    $prefix = Cache::store('clinical_apis_rows')->getStore()->getPrefix();
    $rows = array_map(fn (int $i): array => ['key' => $prefix.EndpointCacheStore::KEY_PREFIX."old:{$i}", 'value' => serialize($i), 'expiration' => 1], range(1, 1001));
    foreach (array_chunk($rows, 250) as $chunk) {
        DB::connection('clinical_apis_pruning')->table('cache')->insert($chunk);
    }

    pruningCommand()->expectsOutput('Deleted 1001 expired clinical API response(s) from the [clinical_apis_rows] cache store.')->assertSuccessful();
    expect(pruningRowKeys())->toBe([]);
});

it("reads past a full page of rows that only look like the endpoints'", function (): void {
    pruningCreateTable();
    config()->set('clinical_apis.cache_store', 'clinical_apis_rows');
    $prefix = Cache::store('clinical_apis_rows')->getStore()->getPrefix();

    // The imitations sort before the endpoints' rows (`-` before `_`), so they fill the first page
    $imitations = array_map(fn (int $i): array => ['key' => $prefix.sprintf('clinical-apis:%04d', $i), 'value' => serialize($i), 'expiration' => 1], range(1, 500));
    foreach (array_chunk($imitations, 250) as $chunk) {
        DB::connection('clinical_apis_pruning')->table('cache')->insert($chunk);
    }

    DB::connection('clinical_apis_pruning')->table('cache')->insert(['key' => $prefix.EndpointCacheStore::KEY_PREFIX.'old', 'value' => serialize('x'), 'expiration' => 1]);

    pruningCommand()->expectsOutput('Deleted 1 expired clinical API response(s) from the [clinical_apis_rows] cache store.')->assertSuccessful();
    expect(pruningRowKeys())->toHaveCount(500)->not->toContain($prefix.EndpointCacheStore::KEY_PREFIX.'old');
});

it('has nothing to prune on a store that drops expired items itself', function (): void {
    config()->set('clinical_apis.cache_store', 'array');

    pruningCommand()->expectsOutput('The [array] cache store drops expired items itself; there is nothing to prune.')->assertSuccessful();
});
