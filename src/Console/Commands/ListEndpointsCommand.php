<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Console\Commands;

use DateTimeInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;
use UAMSWeb\Aether\ClinicalApis\ClinicalApiRegistry;
use UAMSWeb\Aether\ClinicalApis\EndpointDefinition;

/**
 * `php artisan clinical-apis:list`: prints every registered endpoint, from
 * this add-on and from any other package, as a table or as JSON.
 *
 * The version filter is `--api-version`, because Artisan already takes
 * `--version` for its own version. Statamic registers the command from the
 * add-on's `Console/Commands` folder.
 */
#[Description('List the registered clinical API endpoints')]
#[Signature('clinical-apis:list
    {--api-version= : Only the endpoints of this API version, such as v1}
    {--json : Print the endpoints as a JSON array, one object per endpoint}')]
final class ListEndpointsCommand extends Command
{
    /**
     * Print the registered endpoints, or say there are none.
     *
     * @param  ClinicalApiRegistry  $registry  The registered endpoints.
     * @return int `0`, with endpoints or without; `1` when `--api-version` is given empty.
     */
    public function handle(ClinicalApiRegistry $registry): int
    {
        // Refuse an empty version, which would otherwise read as a version with no endpoints
        $version = $this->option('api-version');
        if ($version === '') {
            $this->error('The --api-version option needs a version, such as v1.');

            return self::FAILURE;
        }

        // Keep the requested version's endpoints, in the order they were registered
        $definitions = array_values(array_filter(
            $registry->all(),
            fn (EndpointDefinition $definition): bool => ! \is_string($version) || $definition->version === $version,
        ));
        $rows = array_map(fn (EndpointDefinition $definition): array => $this->row($registry, $definition), $definitions);

        // Print JSON for scripts, an empty array included, raw so the console formatter cannot rewrite a `<tag>` or `\<` in it
        if ($this->option('json') === true) {
            $this->output->writeln(
                json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                OutputInterface::OUTPUT_RAW,
            );

            return self::SUCCESS;
        }

        // Otherwise say there are none, or print the table
        if ($rows === []) {
            $this->info(\is_string($version)
                ? "No clinical API endpoints are registered for the version [{$version}]."
                : 'No clinical API endpoints are registered.');

            return self::SUCCESS;
        }

        $this->table(
            ['Key', 'Set', 'Version', 'Method', 'Path', 'Cache (s)', 'Throttle (/min)', 'Deprecation'],
            array_map(fn (array $row, EndpointDefinition $definition): array => [
                $row['key'],
                $row['set'],
                $row['version'],
                $row['method'],
                $row['path'],
                $row['cache_ttl'],
                $row['throttle_per_minute'],
                $this->deprecation($definition),
            ], $rows, $definitions),
        );

        return self::SUCCESS;
    }

    /**
     * One endpoint's details, as the JSON prints them.
     *
     * @param  ClinicalApiRegistry  $registry  Resolves the configured defaults and prefix.
     * @param  EndpointDefinition  $definition  The endpoint.
     * @return array{key: string, set: string, version: string, method: string, path: string, cache_ttl: int, throttle_per_minute: int, deprecated: bool, deprecated_at: ?string, sunset: ?string, watches: list<string>, watches_taxonomies: list<string>, description: string} The details.
     */
    private function row(ClinicalApiRegistry $registry, EndpointDefinition $definition): array
    {
        $prefix = $registry->prefix();

        return [
            'key' => $definition->key,
            'set' => $definition->set,
            'version' => $definition->version,
            'method' => $definition->method,
            'path' => '/'.$definition->servedPath($prefix),
            'cache_ttl' => $registry->cacheTtlFor($definition),
            'throttle_per_minute' => $registry->throttleFor($definition),
            'deprecated' => $definition->deprecated !== false,
            'deprecated_at' => $definition->deprecated instanceof DateTimeInterface ? $definition->deprecated->format(DATE_ATOM) : null,
            'sunset' => $definition->sunset?->format(DATE_ATOM),
            'watches' => $definition->watches,
            'watches_taxonomies' => $definition->watchesTaxonomies,
            'description' => $definition->description,
        ];
    }

    /**
     * The table's deprecation cell: current, or deprecated with its moment and sunset.
     *
     * @param  EndpointDefinition  $definition  The endpoint.
     * @return string The cell, such as `deprecated 2027-01-01T00:00:00+00:00, sunset 2027-06-01T00:00:00+00:00`.
     */
    private function deprecation(EndpointDefinition $definition): string
    {
        if ($definition->deprecated === false) {
            return 'current';
        }

        $cell = $definition->deprecated instanceof DateTimeInterface ? 'deprecated '.$definition->deprecated->format(DATE_ATOM) : 'deprecated';

        return $definition->sunset instanceof DateTimeInterface ? "{$cell}, sunset {$definition->sunset->format(DATE_ATOM)}" : $cell;
    }
}
