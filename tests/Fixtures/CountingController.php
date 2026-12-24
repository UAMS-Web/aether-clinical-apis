<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Fixtures;

use Illuminate\Support\Collection;

/**
 * An endpoint handler that counts its calls, so a test can tell a cached
 * answer from a fresh one. It returns an `Arrayable`, which the dispatcher
 * turns into an array.
 */
final class CountingController
{
    /**
     * Hold the call count.
     *
     * @param  HandlerCalls  $calls  The count for this application.
     */
    public function __construct(private readonly HandlerCalls $calls) {}

    /**
     * Count the call and return the parameter with the call number.
     *
     * @param  string  $id  The `{id}` route parameter.
     * @return Collection<string, int|string> The parameter and the call number.
     */
    public function __invoke(string $id): Collection
    {
        $this->calls->count++;

        return new Collection(['id' => $id, 'call' => $this->calls->count]);
    }
}
