<?php

declare(strict_types=1);

use UAMSWeb\Aether\ClinicalApis\Http\EndpointResponse;

/**
 * The envelope and the error responses an endpoint answers with.
 *
 * @command  vendor/bin/pest tests/Unit/EndpointResponseTest.php
 */
it('wraps data in the version envelope with a 200', function (): void {
    $response = EndpointResponse::envelope('v2', ['a' => 1]);

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true))->toBe(['version' => 'v2', 'data' => ['a' => 1]]);
});

it('answers a missing record with a JSON 404', function (): void {
    expect(EndpointResponse::notFound('No provider [x].'))
        ->getStatusCode()->toBe(404)
        ->getData(true)->toBe(['message' => 'No provider [x].'])
        ->and(EndpointResponse::notFound()->getData(true))->toBe(['message' => 'Not found.']);
});

it('answers an unavailable record with a JSON 503', function (): void {
    expect(EndpointResponse::unavailable('Down for maintenance.'))
        ->getStatusCode()->toBe(503)
        ->getData(true)->toBe(['message' => 'Down for maintenance.'])
        ->and(EndpointResponse::unavailable()->getData(true))->toBe(['message' => 'Temporarily unavailable.']);
});

it('answers any error status with the same message shape', function (): void {
    expect(EndpointResponse::error(410, 'Gone.'))
        ->getStatusCode()->toBe(410)
        ->getData(true)->toBe(['message' => 'Gone.']);
});
