<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Http;

use Illuminate\Http\JsonResponse;

/**
 * The responses a clinical API endpoint answers with.
 *
 * A handler returns its data and the dispatcher wraps it with `envelope()`. A
 * handler that cannot answer returns `notFound()` or `unavailable()`, whose
 * `{"message": ...}` body matches the one Laravel renders for a thrown HTTP
 * exception, so a client reads every error the same way.
 */
final class EndpointResponse
{
    /**
     * Wrap an endpoint's data in the shared envelope.
     *
     * @param  string  $version  The endpoint's version, such as `v1`.
     * @param  mixed  $data  The endpoint's data.
     * @return JsonResponse The `{"version": ..., "data": ...}` response.
     */
    public static function envelope(string $version, mixed $data): JsonResponse
    {
        return new JsonResponse(['version' => $version, 'data' => $data]);
    }

    /**
     * Answer that the requested record does not exist or is not published.
     *
     * @param  string  $message  What was not found.
     * @return JsonResponse A 404 response.
     */
    public static function notFound(string $message = 'Not found.'): JsonResponse
    {
        return self::error(404, $message);
    }

    /**
     * Answer that the record cannot be served right now.
     *
     * @param  string  $message  What is unavailable.
     * @return JsonResponse A 503 response.
     */
    public static function unavailable(string $message = 'Temporarily unavailable.'): JsonResponse
    {
        return self::error(503, $message);
    }

    /**
     * Answer with an error status and message.
     *
     * @param  int  $status  The HTTP status.
     * @param  string  $message  What went wrong.
     * @return JsonResponse The `{"message": ...}` response.
     */
    public static function error(int $status, string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status);
    }
}
