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
        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            return WordPressError::response(400, 'rest_invalid_param', 'Invalid parameter(s): per_page', ['params' => ['per_page' => 'per_page must be between 1 (inclusive) and 100 (inclusive)']]);
        }

        $page = self::integer($request->query('page'), 1);
        if ($page < 1) {
            return WordPressError::response(400, 'rest_invalid_param', 'Invalid parameter(s): page', ['params' => ['page' => 'page must be greater than or equal to 1']]);
        }

        // Keep the posts the query names by slug or id
        $posts = $this->posts->all();
        $slugs = self::list($request->query('slug'));
        // WordPress reads each included id as a whole number, so `0017` names post 17 and `abc` names none
        $ids = array_map(fn (string $id): string => ctype_digit($id) ? (string) (int) $id : '', self::list($request->query('include')));
        if ($slugs !== []) {
            $posts = array_filter($posts, fn (array $post): bool => \in_array($post['slug'], $slugs, true));
        }

        if ($ids !== []) {
            $posts = array_filter($posts, fn (array $post): bool => \in_array(WordPressProviderPost::idOf($post), $ids, true));
        }

        $total = \count($posts);
        $pages = (int) ceil($total / $perPage);
        // WordPress refuses a page past the last only when there are posts; with none, any page is an empty list
        if ($total > 0 && $page > $pages) {
            return WordPressError::response(400, 'rest_post_invalid_page_number', 'The page number requested is larger than the number of pages available.');
        }

        $response = new JsonResponse(\array_slice(array_values($posts), ($page - 1) * $perPage, $perPage));
        $response->headers->set('X-WP-Total', (string) $total);
        $response->headers->set('X-WP-TotalPages', (string) $pages);

        return WordPressError::withRestHeaders($response);
    }

    /**
     * A query value as an integer, or the default when it is absent; a value that is not a whole number is 0.
     *
     * @param  mixed  $value  The query value.
     * @param  int  $default  The value when it is absent.
     * @return int The integer.
     */
    private static function integer(mixed $value, int $default): int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return \is_string($value) && ctype_digit($value) ? (int) $value : 0;
    }

    /**
     * A query value as a list: an array as it is, or a string split on commas.
     *
     * @param  mixed  $value  The query value.
     * @return list<string> The non-empty values.
     */
    private static function list(mixed $value): array
    {
        $values = \is_array($value) ? $value : (\is_string($value) ? explode(',', $value) : []);

        return array_values(array_filter(array_map(fn (mixed $item): string => \is_string($item) ? trim($item) : '', $values), fn (string $item): bool => $item !== ''));
    }
}
