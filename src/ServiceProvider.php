<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\ClinicalApis\FindADoc\FindADocEndpoints;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderEndpoints;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderPosts;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheStore;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointDispatcher;
use UAMSWeb\Aether\ClinicalApis\Routing\EndpointRouteMounter;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * The configuration file, merged under the `clinical_apis` key.
     *
     * Statamic's own config handling looks for `config/aether-clinical-apis.php`, a
     * file named after the add-on's handle, and finds none, so the provider merges
     * and publishes this one itself under the key the endpoint sets read.
     */
    public const string CONFIG_FILE = __DIR__.'/../config/clinical_apis.php';

    /**
     * The Find a Doc endpoint set's configuration file, merged under `find_a_doc_api`.
     */
    public const string FIND_A_DOC_CONFIG_FILE = __DIR__.'/../config/find_a_doc_api.php';

    /**
     * Merge the add-on's configuration, so a host that publishes no copy still
     * reads every default and one that publishes a partial copy keeps the rest,
     * and give the endpoints the cache store it names.
     */
    #[\Override]
    public function register(): void
    {
        // Merge the package defaults under the host's own values
        $this->mergeConfigFrom(self::CONFIG_FILE, 'clinical_apis');
        $this->mergeConfigFrom(self::FIND_A_DOC_CONFIG_FILE, 'find_a_doc_api');

        // Keep the endpoints' responses and cache generations in the configured store
        $this->app->when([EndpointDispatcher::class, EndpointCacheGeneration::class, WordPressProviderPosts::class])
            ->needs(Cache::class)
            ->give(fn (): Cache => $this->app->make(CacheFactory::class)->store(EndpointCacheStore::name($this->app->make(Config::class))));
    }

    /**
     * Mount the registered endpoints, then boot the add-on as Statamic does.
     *
     * The endpoints are mounted here, while the providers boot, and not from
     * `bootAddon()`, which Statamic runs once the application has booted. The host's
     * `routes/web.php` and Statamic's own front-end catch-all load in between, and
     * Laravel takes the first route that matches, so a greedy front-end route such
     * as `{entry}/{section}` would otherwise answer an endpoint's URL. The mounter
     * also moves the endpoints ahead of any route a provider added before this one
     * booted. With the routes cached, the cache already holds the endpoints, so
     * nothing is mounted. Either way the registry closes, so a definition
     * registered later fails loudly.
     *
     * The registry is not bound here: it is a singleton by its own attribute, and
     * binding it would drop the instance a provider registered before this one has
     * already filled.
     */
    #[\Override]
    public function boot(): void
    {
        // Register the add-on's own endpoint sets, then mount every endpoint, unless the route cache already holds them, and close the registry
        $this->registerFindADocEndpoints();
        $this->registerWordPressProviderEndpoints();
        $this->app->make(EndpointRouteMounter::class)->mount();
        $this->app->make(ClinicalApiRegistry::class)->close();

        // Boot the add-on's Statamic parts
        parent::boot();
    }

    /**
     * Register the Find a Doc provider endpoints, unless `uams-web/aether-clinical`
     * still serves the same routes itself.
     *
     * They are registered here rather than from `register()`, because whether
     * that add-on's provider is loaded is known only once every provider has
     * registered. Its own routes are then left as the only ones at those paths.
     */
    private function registerFindADocEndpoints(): void
    {
        // Leave the set to `uams-web/aether-clinical` while it still serves it
        if (FindADocEndpoints::servedByAetherClinical($this->app->getLoadedProviders(), class_exists(FindADocEndpoints::AETHER_CLINICAL_CONTROLLER))) {
            return;
        }

        // Register the index and show endpoints
        $registry = $this->app->make(ClinicalApiRegistry::class);
        foreach (FindADocEndpoints::definitions($this->app->make('config')) as $definition) {
            $registry->register($definition);
        }
    }

    /**
     * Register the temporary WordPress-shaped provider endpoints.
     *
     * They are served at the WordPress REST paths, which no other route uses, so
     * they are registered whichever add-on serves the Find a Doc set.
     */
    private function registerWordPressProviderEndpoints(): void
    {
        $registry = $this->app->make(ClinicalApiRegistry::class);
        foreach (WordPressProviderEndpoints::definitions($this->app->make('config')) as $definition) {
            $registry->register($definition);
        }
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Offer the configuration file to `vendor:publish`
        $this->publishes([
            self::CONFIG_FILE => config_path('clinical_apis.php'),
        ], 'aether-clinical-apis-config');
    }
}
