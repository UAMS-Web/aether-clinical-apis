<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress;

use Illuminate\Http\JsonResponse;

/**
 * The error body and headers WordPress's REST API answers with.
 */
final class WordPressError
{
    /**
     * An error as WordPress answers it: `{"code", "message", "data": {"status", ...}}`.
     *
     * @param  int  $status  The HTTP status.
     * @param  string  $code  WordPress's error code.
     * @param  string  $message  WordPress's message.
     * @param  array<string, mixed>  $data  Further members of `data`.
     * @return JsonResponse The error.
     */
    public static function response(int $status, string $code, string $message, array $data = []): JsonResponse
    {
        return self::withRestHeaders(new JsonResponse(['code' => $code, 'message' => $message, 'data' => ['status' => $status, ...$data]], $status));
    }

    /**
     * Add the headers WordPress sends on every REST response the app could read.
     *
     * @param  JsonResponse  $response  The response.
     * @return JsonResponse The response, with WordPress's content type, `Allow` and the exposed-header list.
     */
    public static function withRestHeaders(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Content-Type', 'application/json; charset=UTF-8');
        $response->headers->set('Allow', 'GET');
        $response->headers->set('Access-Control-Expose-Headers', 'X-WP-Total, X-WP-TotalPages, Link');

        return $response;
    }
}
