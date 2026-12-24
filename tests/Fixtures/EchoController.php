<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Tests\Fixtures;

use Illuminate\Http\JsonResponse;

/**
 * An endpoint action for the registry tests: it answers with its route
 * parameter, so a test can tell it answered and not another route.
 */
final class EchoController
{
    /**
     * Answer with the route parameter.
     *
     * @param  string  $id  The `{id}` route parameter.
     * @return JsonResponse The parameter, under `echo`.
     */
    public function __invoke(string $id): JsonResponse
    {
        return new JsonResponse(['echo' => $id]);
    }
}
