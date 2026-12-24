<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Listeners;

use Statamic\Entries\Entry;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntryScheduleReached;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;

/**
 * Clears the cached responses of every endpoint that watches the collection of
 * an entry that was saved, deleted or reached its scheduled date.
 *
 * Publishing and unpublishing are saves. An entry whose date passes without
 * Statamic's schedule running fires nothing, so the endpoint's cache time stays
 * the upper bound on how long a response can be out of date.
 *
 * It reads the handle from Statamic's `Entry` class, as the entry contract
 * names no collection method, and ignores an event carrying anything else.
 *
 * Statamic registers it for the three events from the type of `handle()`, as it
 * does every listener in an add-on's `Listeners` folder.
 */
final class ClearWatchingEndpointCaches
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
     * Clear the cache of each endpoint watching the entry's collection.
     *
     * @param  EntrySaved|EntryDeleted|EntryScheduleReached  $event  The entry event.
     */
    public function handle(EntrySaved|EntryDeleted|EntryScheduleReached $event): void
    {
        // Name the collection the entry is in
        $entry = $event->entry;
        if (! $entry instanceof Entry) {
            return;
        }

        $collection = $entry->collectionHandle();

        // Clear every endpoint that reads it
        foreach ($this->registry->all() as $definition) {
            // A watched handle starts with a letter, so it is never a numeric string and a loose comparison with
            // the entry's handle matches exactly what a strict one does: the strict flag's mutant is equivalent
            // @pest-mutate-ignore: TrueToFalse
            if (\in_array($collection, $definition->watches, true)) {
                $this->generation->clear($definition);
            }
        }
    }
}
