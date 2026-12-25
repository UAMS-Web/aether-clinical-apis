<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Listeners;

use Statamic\Events\TermDeleted;
use Statamic\Events\TermSaved;
use Statamic\Taxonomies\Term;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;

/**
 * Clears the cached responses of every endpoint that watches the taxonomy of a
 * term that was saved or deleted.
 *
 * A localized term saves and deletes through its term, so a change on any site
 * fires these events too. It reads the handle from Statamic's `Term` class and
 * ignores an event carrying anything else.
 *
 * Statamic registers it for both events from the type of `handle()`, as it
 * does every listener in an add-on's `Listeners` folder.
 */
final class ClearTermWatchingEndpointCaches
{
    /**
     * Hold the registered endpoints and their cache generations.
     *
     * @param  ClinicalApiRegistry  $registry  The registered endpoints.
     * @param  EndpointCacheGeneration  $generation  Clears an endpoint's cached responses.
     */
    public function __construct(
        private readonly ClinicalApiRegistry $registry,
        private readonly EndpointCacheGeneration $generation,
    ) {}

    /**
     * Clear the cache of each endpoint watching the term's taxonomy.
     *
     * @param  TermSaved|TermDeleted  $event  The term event.
     */
    public function handle(TermSaved|TermDeleted $event): void
    {
        // Name the taxonomy the term is in
        $term = $event->term;
        if (! $term instanceof Term) {
            return;
        }

        $taxonomy = $term->taxonomyHandle();

        // Clear every endpoint that reads it
        foreach ($this->registry->all() as $definition) {
            // A watched handle starts with a letter, so it is never a numeric string and a loose comparison with
            // the term's handle matches exactly what a strict one does: the strict flag's mutant is equivalent
            // @pest-mutate-ignore: TrueToFalse
            if (\in_array($taxonomy, $definition->watchesTaxonomies, true)) {
                $this->generation->clear($definition);
            }
        }
    }
}
