<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis;

use Statamic\Providers\AddonServiceProvider;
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
     * Merge the add-on's configuration, so a host that publishes no copy still
     * reads every default and one that publishes a partial copy keeps the rest.
     */
    #[\Override]
    public function register(): void
    {
        // Merge the package defaults under the host's own values
        $this->mergeConfigFrom(self::CONFIG_FILE, 'clinical_apis');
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
        // Mount the endpoints, unless the route cache already holds them, and close the registry
        $this->app->make(EndpointRouteMounter::class)->mount();
        $this->app->make(ClinicalApiRegistry::class)->close();

        // Boot the add-on's Statamic parts
        parent::boot();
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
