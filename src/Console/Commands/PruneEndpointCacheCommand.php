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
     * Rows deleted in one statement on the database store.
     */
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
     * widen the query, never delete a row outside the prefix.
     *
     * @param  DatabaseStore  $store  The store.
     * @param  Config  $config  The cache stores' configuration.
     * @param  string  $name  The store's name.
     * @return int `0`.
     */
    private function pruneDatabase(DatabaseStore $store, Config $config, string $name): int
    {
        // Find the endpoints' expired rows
        $table = $config->string("cache.stores.{$name}.table", 'cache');
        $prefix = $store->getPrefix().EndpointCacheStore::KEY_PREFIX;
        $keys = $store->getConnection()->table($table)
            ->where('expiration', '<=', Carbon::now()->getTimestamp())
            ->where('key', 'like', $prefix.'%')
            ->pluck('key')
            ->filter(fn (mixed $key): bool => \is_string($key) && str_starts_with($key, $prefix))
            ->values();

        // Delete them in chunks, so no statement carries an unbounded list
        foreach ($keys->chunk(self::DELETE_CHUNK) as $chunk) {
            $store->getConnection()->table($table)->whereIn('key', $chunk->all())->delete();
        }

        $this->info(\sprintf('Deleted %d expired clinical API response(s) from the [%s] cache store.', $keys->count(), $name));

        return self::SUCCESS;
    }

    /**
     * Delete the expired files of a file store the endpoints have to themselves.
     *
     * A file holds its item's expiry as the first ten digits and no key, so a
     * file in a directory the rest of the application also writes to could be
     * anyone's item: the application's default store, and a store sharing its
     * directory with another configured store, are refused.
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

        // Refuse a directory another configured store also writes to
        $directory = $store->getDirectory();
        $sharedWith = $this->storesSharing($config, $name, $directory);
        if ($sharedWith !== []) {
            $this->error(\sprintf(
                'The clinical API responses are kept in the [%s] file store, whose directory the [%s] store also uses, so its files cannot be told apart. Set CLINICAL_APIS_CACHE_STORE to a file store with a directory of its own.',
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
     * The other configured file stores whose directory is the given one.
     *
     * @param  Config  $config  The cache stores' configuration.
     * @param  string  $name  The endpoints' store, which is left out.
     * @param  string  $directory  The endpoints' store's directory.
     * @return list<string> The names of the stores that share it.
     */
    private function storesSharing(Config $config, string $name, string $directory): array
    {
        $sharing = [];
        foreach ($config->array('cache.stores') as $other => $settings) {
            if ($other === $name || ! \is_array($settings) || ($settings['driver'] ?? null) !== 'file') {
                continue;
            }

            if (\is_string($settings['path'] ?? null) && self::samePath($settings['path'], $directory)) {
                $sharing[] = (string) $other;
            }
        }

        return $sharing;
    }

    /**
     * Whether two directory paths name the same directory, ignoring a trailing separator and the separator's kind.
     *
     * @param  string  $one  A directory path.
     * @param  string  $other  Another directory path.
     * @return bool True when they match.
     */
    private static function samePath(string $one, string $other): bool
    {
        $normalize = static fn (string $path): string => rtrim(str_replace('\\', '/', $path), '/');

        return $normalize($one) === $normalize($other);
    }

    /**
     * The expiry a file store's file begins with, or null when it does not begin with one.
     *
     * @param  string  $path  The file.
     * @return ?int The expiry, a UNIX timestamp, or null for a file that is not a cache item.
     */
    private static function expiryOf(string $path): ?int
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }

        $head = fread($handle, 10);
        fclose($handle);

        return \is_string($head) && \strlen($head) === 10 && ctype_digit($head) ? (int) $head : null;
    }
}
