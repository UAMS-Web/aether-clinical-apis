<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Fixtures;

use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\ClinicalApis\Http\EndpointResponse;

/**
 * An endpoint handler that cannot find most records: it answers `present` with
 * data, `thrown` by aborting with a 404, and anything else with the not-found
 * helper. It counts its calls, so a test can tell an error was not cached.
 */
final class MissingController
{
    /**
     * Hold the call count.
     *
     * @param  HandlerCalls  $calls  The count for this application.
     */
    public function __construct(private readonly HandlerCalls $calls) {}

    /**
     * Answer the record, or say it is missing.
     *
     * @param  string  $id  The `{id}` route parameter.
     * @return array{id: string}|Response The record, or a 404.
     */
    public function __invoke(string $id): array|Response
    {
        $this->calls->count++;

        // Throw for `thrown`, so the exception handler renders the 404
        if ($id === 'thrown') {
            abort(404, 'Thrown record not found.');
        }

        return $id === 'present' ? ['id' => $id] : EndpointResponse::notFound("No record [{$id}].");
    }
}
