<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Statamic\Entries\Entry;
use Statamic\Facades\URL;

/**
 * Builds the post object WordPress's REST API answers for a `provider` post:
 * the core post fields, the taxonomy id lists, `provider_meta` and `_links`,
 * with WordPress's keys and value types. Every URL in it is made absolute the
 * way Statamic makes an entry's, so the links, the portraits and the profile
 * agree on one host.
 *
 * WordPress's term ids, author and featured-media attachment have no Statamic
 * counterpart, so the taxonomy lists are empty, `author` and `featured_media`
 * are 0, and `acf` is empty, as WordPress answers it. `_links` names the post
 * and its collection only.
 */
final class WordPressProviderPost
{
    /**
     * The REST path of the provider collection, which the endpoints are served at.
     */
    public const string ROUTE = 'wp-json/wp/v2/provider';

    /**
     * The taxonomy fields WordPress adds to a provider post, each a list of term ids.
     *
     * @var list<string>
     */
    public const array TAXONOMIES = [
        'affiliation',
        'institute_affiliation',
        'clinical_title',
        'medical_degree',
        'language',
        'patient_type',
        'portal',
        'service_line',
        'academic_admin_title',
        'clinical_admin_title',
        'academic_title',
    ];

    /**
     * Hold the id resolver, the `provider_meta` builder and the URL generator.
     *
     * @param  WordPressPostId  $postIds  The WordPress id of an entry.
     * @param  WordPressProviderMeta  $meta  Builds `provider_meta`.
     */
    public function __construct(
        private readonly WordPressPostId $postIds,
        private readonly WordPressProviderMeta $meta,
    ) {}

    /**
     * The post object for one provider.
     *
     * @param  Entry  $person  An exposable `people` entry.
     * @return array<string, mixed> The post object, in WordPress's key order.
     */
    public function toArray(Entry $person): array
    {
        $id = $this->postIds->of($person);
        $link = $person->absoluteUrl();
        $link = \is_string($link) ? $link : '';

        $modified = $person->lastModified();
        $modified = $modified instanceof CarbonInterface ? $modified : Carbon::now();

        $date = $person->hasDate() ? $person->date() : null;
        $date = $date instanceof CarbonInterface ? $date : $modified;

        $slug = $person->slug();
        $title = $person->get('title');
        $meta = $this->meta->toArray($person);

        $post = [
            'id' => $id,
            'date' => self::local($date),
            'date_gmt' => self::gmt($date),
            'guid' => ['rendered' => $link],
            'modified' => self::local($modified),
            'modified_gmt' => self::gmt($modified),
            'slug' => \is_string($slug) ? $slug : '',
            'status' => 'publish',
            'type' => 'provider',
            'link' => $link,
            'title' => ['rendered' => \is_string($title) ? $title : ''],
            'author' => 0,
            'featured_media' => 0,
            'template' => '',
        ];

        foreach (self::TAXONOMIES as $taxonomy) {
            $post[$taxonomy] = [];
        }

        $post['class_list'] = ["post-{$id}", 'provider', 'type-provider', 'status-publish', ...($meta['physician_photo'] !== null ? ['has-post-thumbnail'] : []), 'hentry'];
        $post['acf'] = [];
        $post['provider_meta'] = $meta;
        $post['_links'] = [
            'self' => [['href' => URL::makeAbsolute('/'.self::ROUTE.'/'.$id)]],
            'collection' => [['href' => URL::makeAbsolute('/'.self::ROUTE)]],
        ];

        return $post;
    }

    /**
     * The id of a post object this class built, as text.
     *
     * @param  array<string, mixed>  $post  The post object.
     * @return string The id, or empty when it has none.
     */
    public static function idOf(array $post): string
    {
        return \is_int($post['id'] ?? null) ? (string) $post['id'] : '';
    }

    /**
     * A moment as WordPress writes a post's local date: the application's time zone, no offset.
     *
     * @param  CarbonInterface  $moment  The moment.
     * @return string The date, such as `2026-12-24T10:00:00`.
     */
    private static function local(CarbonInterface $moment): string
    {
        $zone = config('app.timezone');

        return $moment->copy()->setTimezone(\is_string($zone) && $zone !== '' ? $zone : 'UTC')->format('Y-m-d\TH:i:s');
    }

    /**
     * A moment as WordPress writes a post's GMT date.
     *
     * @param  CarbonInterface  $moment  The moment.
     * @return string The date in UTC, such as `2026-12-24T16:00:00`.
     */
    private static function gmt(CarbonInterface $moment): string
    {
        return $moment->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s');
    }
}
