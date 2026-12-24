<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointCacheGeneration;

/**
 * `php artisan clinical-apis:cache-clear [key]`: clears the cached responses of
 * every registered endpoint, or of the one named, for a deploy or by hand.
 *
 * Statamic registers it from the add-on's `Console/Commands` folder.
 */
#[Description("Clear the clinical API endpoints' cached responses")]
#[Signature('clinical-apis:cache-clear {key? : The key of the one endpoint to clear, such as find-a-doc.providers.index}')]
final class ClearEndpointCacheCommand extends Command
{
    /**
     * Clear every endpoint's cache, or the named one's.
     *
     * @param  ClinicalApiRegistry  $registry  The registered endpoints.
     * @param  EndpointCacheGeneration  $generation  Clears an endpoint's cached responses.
     * @return int `0` when cleared, `1` when the key names no registered endpoint.
     */
    public function handle(ClinicalApiRegistry $registry, EndpointCacheGeneration $generation): int
    {
        // Clear the one endpoint named, if any
        $key = $this->argument('key');
        if (\is_string($key)) {
            $definition = $registry->find($key);
            if (! $definition instanceof EndpointDefinition) {
                $this->error("No clinical API endpoint is registered with the key [{$key}].");

                return self::FAILURE;
            }

            $generation->clear($definition);
            $this->info("Cleared the cached responses of [{$key}].");

            return self::SUCCESS;
        }

        // Otherwise clear every registered endpoint
        $definitions = $registry->all();
        foreach ($definitions as $definition) {
            $generation->clear($definition);
        }

        $this->info(\sprintf('Cleared the cached responses of %d clinical API endpoint(s).', \count($definitions)));

        return self::SUCCESS;
    }
}
