<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Console\Commands;

use Illuminate\Cache\CacheManager;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\FileStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheStore;

/**
 * `php artisan clinical-apis:cache-prune`: deletes the expired responses the
 * endpoints left on the file or database store, for a host's schedule.
 *
 * A cleared endpoint's earlier responses are never read again, and the file and
 * database stores delete an expired item only when its key is read, so without
 * this they stay until the cache is flushed. The command deletes only the
 * endpoints' own expired items: on the database store, the expired rows whose
 * key begins with the endpoints' prefix; on the file store, the expired files of
 * a store the endpoints have to themselves, because a file's name does not say
 * whose item it holds. A live response and the endpoints' cache generations,
 * which never expire, are kept. Redis, Memcached and the other stores drop
 * expired items themselves, so there is nothing to prune on them.
 *
 * Statamic registers it from the add-on's `Console/Commands` folder.
 */
#[Description("Delete the clinical API endpoints' expired cached responses from the file or database store")]
#[Signature('clinical-apis:cache-prune')]
final class PruneEndpointCacheCommand extends Command
{
    /**
     * Rows read and deleted at a time on the database store.
     */
    // The page size bounds memory and statement length only: any size deletes the same rows, so a
    // size one larger or smaller is an equivalent mutant
    // @pest-mutate-ignore: DecrementInteger, IncrementInteger
    private const int DELETE_CHUNK = 500;

    /**
     * Delete the endpoints' expired responses from the store they are kept in.
     *
     * @param  CacheManager  $cache  The application's cache stores.
     * @param  Config  $config  The cache stores' configuration.
     * @return int `0` when pruned or nothing needs pruning, `1` when the endpoints share a file store.
     */
    public function handle(CacheManager $cache, Config $config): int
    {
        // Find the store the endpoints' responses are kept in
        $name = EndpointCacheStore::name($config);
        $store = $cache->store($name)->getStore();

        // Prune it as its kind of store needs
        if ($store instanceof DatabaseStore) {
            return $this->pruneDatabase($store, $config, $name);
        }

        if ($store instanceof FileStore) {
            return $this->pruneFiles($store, $config, $name);
        }

        $this->info("The [{$name}] cache store drops expired items itself; there is nothing to prune.");

        return self::SUCCESS;
    }

    /**
     * Delete the expired rows whose key begins with the endpoints' prefix.
     *
     * The rows are found with `LIKE` and checked again in PHP, so a `_` or `%`
     * in the store's prefix, or a database that compares without case, can only
     * widen the query, never delete a row outside the prefix. They are read a
     * page at a time in key order, so a long backlog is never held whole, and
     * each delete repeats the expiry condition, so a row a request cached again
     * since it was read is kept.
     *
     * @param  DatabaseStore  $store  The store.
     * @param  Config  $config  The cache stores' configuration.
     * @param  string  $name  The store's name.
     * @return int `0`.
     */
    private function pruneDatabase(DatabaseStore $store, Config $config, string $name): int
    {
        $table = $config->string("cache.stores.{$name}.table", 'cache');
        $prefix = $store->getPrefix().EndpointCacheStore::KEY_PREFIX;
        $now = Carbon::now()->getTimestamp();
        $deleted = 0;

        // Read the expired rows under the prefix a page at a time, in key order after the last key read.
        // The LIKE only narrows what is read: every key is checked against the prefix before it is
        // deleted, so matching every key instead deletes the same rows, more slowly
        // @pest-mutate-ignore: ConcatRemoveLeft
        $store->getConnection()->table($table)
            ->select('key')
            ->where('expiration', '<=', $now)
            ->where('key', 'like', $prefix.'%')
            ->chunkById(self::DELETE_CHUNK, function (Collection $rows) use ($store, $table, $prefix, $now, &$deleted): void {
                // Delete the page's rows that are the endpoints' and still expired
                $keys = $rows->pluck('key')->filter(fn (mixed $key): bool => \is_string($key) && str_starts_with($key, $prefix))->values()->all();
                if ($keys !== []) {
                    $deleted += $store->getConnection()->table($table)->whereIn('key', $keys)->where('expiration', '<=', $now)->delete();
                }
            }, 'key');

        $this->info(\sprintf('Deleted %d expired clinical API response(s) from the [%s] cache store.', $deleted, $name));

        return self::SUCCESS;
    }

    /**
     * Delete the expired files of a file store the endpoints have to themselves.
     *
     * A file holds its item's expiry as the first ten digits and no key, so a
     * file in a directory the rest of the application also writes to could be
     * anyone's item: the application's default store, and a store whose
     * directory holds, or is held in, another configured file store's directory
     * or lock directory, are refused. A file a request writes again between the
     * expiry read and the delete is still deleted, which costs that request's
     * successor one call to the handler.
     *
     * @param  FileStore  $store  The store.
     * @param  Config  $config  The cache stores' configuration.
     * @param  string  $name  The store's name.
     * @return int `0` when pruned, `1` when the store is the default one or shares its directory.
     */
    private function pruneFiles(FileStore $store, Config $config, string $name): int
    {
        // Refuse the application's default store, which the rest of the application writes to
        if ($name === $config->string('cache.default')) {
            $this->error("The clinical API responses are kept in the application's default cache store [{$name}], so its files cannot be told apart from the rest of the application's. Set CLINICAL_APIS_CACHE_STORE to a file store with a directory of its own.");

            return self::FAILURE;
        }

        // Refuse a directory that overlaps one another configured store writes to
        $directory = $store->getDirectory();
        $sharedWith = $this->storesSharing($config, $name, $directory);
        if ($sharedWith !== []) {
            $this->error(\sprintf(
                'The clinical API responses are kept in the [%s] file store, whose directory overlaps one the [%s] store also uses, so its files cannot be told apart. Set CLINICAL_APIS_CACHE_STORE to a file store with a directory of its own.',
                $name,
                implode('], [', $sharedWith),
            ));

            return self::FAILURE;
        }

        // Delete each file whose expiry has passed
        $now = Carbon::now()->getTimestamp();
        $files = $store->getFilesystem();
        $deleted = 0;
        foreach ($files->isDirectory($directory) ? $files->allFiles($directory) : [] as $file) {
            $expiry = self::expiryOf($file->getPathname());
            if ($expiry !== null && $expiry <= $now && $files->delete($file->getPathname())) {
                $deleted++;
            }
        }

        $this->info(\sprintf('Deleted %d expired clinical API response(s) from the [%s] cache store.', $deleted, $name));

        return self::SUCCESS;
    }

    /**
     * The other configured file stores whose directory or lock directory is the
     * given one, holds it, or is held in it.
     *
     * @param  Config  $config  The cache stores' configuration.
     * @param  string  $name  The endpoints' store, which is left out.
     * @param  string  $directory  The endpoints' store's directory.
     * @return list<array-key> The names of the stores that overlap it.
     */
    private function storesSharing(Config $config, string $name, string $directory): array
    {
        $sharing = [];
        foreach ($config->array('cache.stores') as $other => $settings) {
            if ($other === $name || ! \is_array($settings) || ($settings['driver'] ?? null) !== 'file') {
                continue;
            }

            foreach ([$settings['path'] ?? null, $settings['lock_path'] ?? null] as $path) {
                if (\is_string($path) && self::overlaps($path, $directory)) {
                    $sharing[] = $other;

                    break;
                }
            }
        }

        return $sharing;
    }

    /**
     * Whether one directory is the other or holds it.
     *
     * Each path is resolved through `realpath()` as far as it exists, so a
     * symbolic link or a `..` names the directory it leads to, and compared with
     * `/` as its separator and no trailing one.
     *
     * @param  string  $one  A directory path.
     * @param  string  $other  Another directory path.
     * @return bool True when they are the same directory or one holds the other.
     */
    private static function overlaps(string $one, string $other): bool
    {
        $a = self::normalizedPath($one).'/';
        $b = self::normalizedPath($other).'/';

        return str_starts_with($a, $b) || str_starts_with($b, $a);
    }

    /**
     * A directory path resolved and written one way, for comparing.
     *
     * A directory that does not exist yet is resolved through its nearest
     * ancestor that does, so it compares equal with the same directory reached
     * another way (on Windows, a short `RUNNER~1` name and the long one). A `..`
     * below the part that exists is kept as written, not collapsed.
     *
     * @param  string  $path  A directory path.
     * @return string The path, resolved as far as it exists, with `/` separators and no trailing one, so `/` itself comes back empty.
     */
    private static function normalizedPath(string $path): string
    {
        // Walk up to the nearest ancestor that exists, keeping the names below it
        $current = $path;
        $below = '';
        while (($resolved = realpath($current)) === false && \dirname($current) !== $current) {
            $below = '/'.basename($current).$below;
            $current = \dirname($current);
        }

        // Write it with `/` separators: `realpath()` answers with `\` on Windows. Only Windows paths
        // carry one, so dropping the replacement is equivalent on Linux, where the mutation run is,
        // and two existing nested store directories catch it on Windows. The walk stops at a root,
        // which exists, so the unresolved fallback is reached only by a path with no existing ancestor
        // @pest-mutate-ignore: UnwrapStrReplace, FalseToTrue
        return rtrim(str_replace('\\', '/', ($resolved === false ? $current : $resolved).$below), '/');
    }

    /**
     * The expiry a file store's file begins with, or null when it does not begin with one.
     *
     * @param  string  $path  The file.
     * @return ?int The expiry, a UNIX timestamp, or null for a file that is not a cache item.
     */
    private static function expiryOf(string $path): ?int
    {
        // The path is absolute, from the store's own listing, so searching the include path finds the
        // same file and the flag's mutant is equivalent
        // @pest-mutate-ignore: FalseToTrue
        $head = @file_get_contents($path, false, null, 0, 10);

        return \is_string($head) && \strlen($head) === 10 && ctype_digit($head) ? (int) $head : null;
    }
}
