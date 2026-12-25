<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Feature\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Spatie\Blink\Blink as SpatieBlink;
use Statamic\Facades\Blink;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Fieldset;
use Statamic\Facades\Stache;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Tests\TestCase;

/**
 * Base for host-bound tests that save real Statamic collections and entries.
 *
 * It extends the host's `Tests\TestCase`, which every Laravel application
 * ships, and nothing else of the host's, so a plain Statamic host that installs
 * this add-on can run the tests (#54). Each test gets:
 *
 * - a throwaway Stache root, so saves never read or write the host's content;
 * - a throwaway blueprint directory, so a fixture blueprint saved under a real
 *   handle cannot overwrite the host's file;
 * - its own in-memory cache for the Stache and for this add-on's responses, so
 *   nothing cached here reaches the host's cache store, and nothing the host
 *   (or an earlier run) cached reaches the test;
 * - the Blink memos that mirror the Stache flushed, since they were computed
 *   against the host's content before the stores were re-rooted;
 * - a stand-in for each fieldset the add-on blueprints reference that the host
 *   does not have (see {@see self::hostFieldsetReferences()}).
 *
 * Adapted from `Tests\Support\StacheIsolatedTestCase` in `UAMS-Web/uams-statamic`,
 * which this add-on's tests used before they could run outside that host.
 *
 * This file is loaded with `require_once` from each test that uses it: a host
 * does not autoload a dependency's `autoload-dev`, so the class cannot be
 * autoloaded from there.
 */
abstract class HostStacheTestCase extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    /**
     * The cache store the Stache is pointed at for the duration of a test.
     */
    private const string ISOLATED_CACHE_STORE = 'aether_clinical_apis_stache';

    /**
     * Named Blink stores derived from the Stache, stale once the stores are
     * re-rooted.
     *
     * @var list<string>
     */
    private const array STACHE_DERIVED_BLINK_STORES = [
        'entry-uris',
        'structure-uris',
        'structure-entries',
        'collection-mounts',
    ];

    /**
     * Host fieldset references found in the installed `uams-web/*` add-ons,
     * read once per process: fieldset handle => field handles.
     *
     * @var array<string, list<string>>|null
     */
    private static ?array $hostFieldsetReferences = null;

    /**
     * Throwaway Stache root. It ends in `/dev-null` because the Statamic trait
     * splits on that segment to re-root each store under it.
     */
    protected string $fakeStacheDirectory;

    /**
     * Throwaway blueprint root.
     */
    private string $fakeBlueprintDirectory;

    /**
     * The host's blueprint directory, restored in tearDown.
     */
    private string $originalBlueprintDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        // Point the Stache and this add-on's response cache at an in-memory store
        // of their own before anything indexes or answers. Left on the host's
        // default store, a cached response outlives the test and the run, and a
        // later run reads a payload an older build of the add-on wrote.
        config([
            'cache.stores.'.self::ISOLATED_CACHE_STORE => ['driver' => 'array', 'serialize' => true],
            'statamic.stache.cache_store' => self::ISOLATED_CACHE_STORE,
            'clinical_apis.cache_store' => self::ISOLATED_CACHE_STORE,
        ]);

        // A per-test root, so two runs (or two workers) never share one.
        $this->fakeStacheDirectory = storage_path('framework/testing/aether-clinical-apis/'.uniqid('stache-', true).'/dev-null');
        File::ensureDirectoryExists(\dirname($this->fakeStacheDirectory));

        $this->preventSavingStacheItemsToDisk();

        $this->originalBlueprintDirectory = Blueprint::directory();
        $this->fakeBlueprintDirectory = storage_path('framework/testing/aether-clinical-apis/'.uniqid('blueprints-', true));
        Blueprint::setDirectory($this->fakeBlueprintDirectory);

        $this->registerHostFieldsetStandIns();

        // Rebuild the index from the empty root, then drop what was memoized
        // against the host's content. The flush must follow the clear, which
        // repopulates the memos.
        Stache::clear();
        Blink::flush();

        foreach (self::STACHE_DERIVED_BLINK_STORES as $store) {
            $blinkStore = Blink::store($store);

            if ($blinkStore instanceof SpatieBlink) {
                $blinkStore->flush();
            }
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(\dirname($this->fakeStacheDirectory));
        Blueprint::setDirectory($this->originalBlueprintDirectory);
        File::deleteDirectory($this->fakeBlueprintDirectory);
        Stache::clear();

        parent::tearDown();
    }

    /**
     * Register a stand-in for each referenced fieldset the host does not define.
     *
     * The add-on blueprints reference fieldset handles that `UAMS-Web/uams-statamic`
     * defines in its own resources and no add-on ships, so in a plain host a
     * blueprint fails to resolve (`Field <handle>.keywords not found`, for the
     * schema fieldset). A host that has a fieldset keeps its own.
     *
     * The repository memoizes a saved fieldset, so each stand-in is saved into a
     * throwaway directory and the host's directory is restored at once: every
     * fieldset the host defines still resolves, and nothing is written to them.
     */
    private function registerHostFieldsetStandIns(): void
    {
        // Decided against the host's directory, before it is repointed.
        $missing = array_filter(
            self::hostFieldsetReferences(),
            static fn (string $handle): bool => ! Fieldset::exists($handle),
            ARRAY_FILTER_USE_KEY,
        );

        if ($missing === []) {
            return;
        }

        $original = Fieldset::directory();
        $throwaway = \dirname($this->fakeStacheDirectory).'/fieldset-stand-ins';
        File::ensureDirectoryExists($throwaway);
        Fieldset::setDirectory($throwaway);

        try {
            foreach ($missing as $handle => $fields) {
                Fieldset::make($handle)->setContents([
                    'title' => $handle,
                    'fields' => array_map(
                        static fn (string $field): array => ['handle' => $field, 'field' => ['type' => 'text']],
                        $fields,
                    ),
                ])->save();
            }
        } finally {
            Fieldset::setDirectory($original);
        }
    }

    /**
     * Every un-namespaced fieldset an installed `uams-web/*` add-on references
     * from its `resources` YAML, as `field: <fieldset>.<field>` or
     * `import: <fieldset>`, with the fields read from it.
     *
     * @return array<string, list<string>>
     */
    private static function hostFieldsetReferences(): array
    {
        if (self::$hostFieldsetReferences !== null) {
            return self::$hostFieldsetReferences;
        }

        $references = [];

        foreach (File::directories(base_path('vendor/uams-web')) as $package) {
            if (! is_dir($package.'/resources')) {
                continue;
            }

            foreach (File::allFiles($package.'/resources') as $file) {
                if ($file->getExtension() !== 'yaml') {
                    continue;
                }

                preg_match_all(
                    '/^\s*-?\s*(field|import):\s*[\'"]?([a-z0-9_]+)(?:\.([a-z0-9_]+))?[\'"]?\s*$/m',
                    $file->getContents(),
                    $matches,
                    PREG_SET_ORDER,
                );

                foreach ($matches as $match) {
                    $fieldset = $match[2];
                    $field = $match[3] ?? '';

                    // A bare `field: <handle>` names a field, not a fieldset.
                    if ($match[1] === 'field' && $field === '') {
                        continue;
                    }

                    $references[$fieldset] ??= [];

                    if ($field !== '' && ! \in_array($field, $references[$fieldset], true)) {
                        $references[$fieldset][] = $field;
                    }
                }
            }
        }

        return self::$hostFieldsetReferences = $references;
    }

    /**
     * Empty this test's cache store (the Stache's and the responses'), and
     * only that store.
     *
     * A test that needs a cold cache calls this rather than `Cache::flush()`,
     * which would empty the host's default store as well.
     */
    protected function flushIsolatedCache(): void
    {
        Cache::store(self::ISOLATED_CACHE_STORE)->flush();
    }
}
