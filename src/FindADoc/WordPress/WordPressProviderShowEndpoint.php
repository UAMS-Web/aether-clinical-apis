<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress;

use Illuminate\Http\JsonResponse;

/**
 * `GET /wp-json/wp/v2/provider/{id}`: one provider's post object, by the id
 * the WordPress-shaped payload gives it, or WordPress's 404.
 */
final class WordPressProviderShowEndpoint
{
    /**
     * Hold the list of provider posts.
     *
     * @param  WordPressProviderPosts  $posts  Every provider's post object.
     */
    public function __construct(private readonly WordPressProviderPosts $posts) {}

    /**
     * The post object with the id, or WordPress's 404 when no exposable provider has it.
     *
     * @param  string  $id  The `{id}` route parameter.
     * @return JsonResponse The post object, or the 404.
     */
    public function __invoke(string $id): JsonResponse
    {
        // WordPress reads the id as a whole number, so `004242` names post 4242; any other id names none
        $wanted = ctype_digit($id) ? (int) $id : null;
        foreach ($this->posts->all() as $post) {
            if ($post['id'] === $wanted) {
                return WordPressError::withRestHeaders(new JsonResponse($post));
            }
        }

        return WordPressError::response(404, 'rest_post_invalid_id', 'Invalid post ID.');
    }
}
