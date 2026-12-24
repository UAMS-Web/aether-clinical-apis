<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Fixtures;

/**
 * An endpoint handler for the registry tests: it returns its route parameter
 * as data, so a test can tell it answered and not another route.
 */
final class EchoController
{
    /**
     * Return the route parameter.
     *
     * @param  string  $id  The `{id}` route parameter.
     * @return array{echo: string} The parameter, under `echo`.
     */
    public function __invoke(string $id): array
    {
        return ['echo' => $id];
    }
}
