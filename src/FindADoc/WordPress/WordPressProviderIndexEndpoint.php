<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /wp-json/wp/v2/provider`: a page of provider post objects, as a bare
 * list, the way WordPress's REST API answers it.
 *
 * It reads the WordPress query parameters the app sends: `per_page` (1 to 100,
 * default 10), `page`, `slug` and `include` (each one value or a comma-separated
 * list). It sends WordPress's `X-WP-Total` and `X-WP-TotalPages` headers, and a
 * page past the last answers WordPress's 400.
 */
final class WordPressProviderIndexEndpoint
{
    /**
     * The page size WordPress uses when none is asked for, and the largest it allows.
     */
    public const int DEFAULT_PER_PAGE = 10;

    public const int MAX_PER_PAGE = 100;

    /**
     * Hold the list of provider posts.
     *
     * @param  WordPressProviderPosts  $posts  Every provider's post object.
     */
    public function __construct(private readonly WordPressProviderPosts $posts) {}

    /**
     * The page of post objects the query asks for.
     *
     * @param  Request  $request  The request.
     * @return JsonResponse The page, with WordPress's paging headers, or WordPress's 400.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $perPage = self::integer($request->query('per_page'), self::DEFAULT_PER_PAGE);
        if ($perPage === null || $perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            return WordPressError::response(400, 'rest_invalid_param', 'Invalid parameter(s): per_page', ['params' => ['per_page' => 'per_page must be between 1 (inclusive) and 100 (inclusive)']]);
        }

        $page = self::integer($request->query('page'), 1);
        if ($page === null || $page < 1) {
            return WordPressError::response(400, 'rest_invalid_param', 'Invalid parameter(s): page', ['params' => ['page' => 'page must be greater than or equal to 1']]);
        }

        // Keep the posts the query names by slug or id
        $posts = $this->posts->all();
        $slugs = self::list($request->query('slug'));
        // WordPress reads each included id with `absint()`, so `0017` and `-17` name post 17, and `abc` names post 0, which is none
        $ids = array_map(fn (string $id): int => abs((int) $id), self::list($request->query('include')));
        if ($slugs !== []) {
            $posts = array_filter($posts, fn (array $post): bool => \in_array($post['slug'], $slugs, true));
        }

        if ($ids !== []) {
            // Loose and strict comparison agree on two integers
            // @pest-mutate-ignore: TrueToFalse
            $posts = array_filter($posts, fn (array $post): bool => \in_array($post['id'], $ids, true));
        }

        $total = \count($posts);
        $pages = intdiv($total + $perPage - 1, $perPage);
        // WordPress refuses a page past the last only when there are posts; with none, any page is an empty list
        if ($total > 0 && $page > $pages) {
            return WordPressError::response(400, 'rest_post_invalid_page_number', 'The page number requested is larger than the number of pages available.');
        }

        $response = new JsonResponse(\array_slice($posts, ($page - 1) * $perPage, $perPage));
        $response->headers->set('X-WP-Total', (string) $total);
        $response->headers->set('X-WP-TotalPages', (string) $pages);

        return WordPressError::withRestHeaders($response);
    }

    /**
     * A query value as an integer, or the default when it is absent.
     *
     * @param  mixed  $value  The query value.
     * @param  int  $default  The value when it is absent.
     * @return ?int The integer, or null for a value that is not a whole number.
     */
    private static function integer(mixed $value, int $default): ?int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return \is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * A query value as a list: an array as it is, or a string split on commas.
     *
     * @param  mixed  $value  The query value.
     * @return array<string> The non-empty values, trimmed.
     */
    private static function list(mixed $value): array
    {
        $values = \is_array($value) ? $value : (\is_string($value) ? explode(',', $value) : []);

        return array_filter(array_map(fn (mixed $item): string => \is_string($item) ? trim($item) : '', $values), fn (string $item): bool => $item !== '');
    }
}
