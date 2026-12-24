<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Statamic\Contracts\Imaging\ImageManipulator;
use Statamic\Facades\Image;
use Statamic\Imaging\GlideImageManipulator;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderMeta;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderPost;

covers(WordPressProviderMeta::class, WordPressProviderPost::class);

/**
 * The portrait URLs of the WordPress-shaped set (#44): cropped on the focal
 * point to WordPress's two sizes, and left out, logged when it fails, when no
 * URL can be built.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/WordPressProviderPortraitTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
    wpPortrait();
});

afterEach(function (): void {
    fadApiTearDown();
});

it('crops the portrait on its focal point to both WordPress sizes, as absolute URLs, from the first one stored', function (): void {
    wpCast();
    $mccoy = wpMccoy();
    $mccoy->set('portrait', ['mccoy.jpg', 'missing.jpg']);
    $mccoy->saveQuietly();

    $post = wpIndex($this)[0];
    $meta = mustBeArray($post['provider_meta'] ?? null, 'provider_meta');
    foreach (['physician_thumbnail' => [253, 337], 'physician_photo' => [778, 1038]] as $key => [$width, $height]) {
        $url = mustBeString($meta[$key] ?? null, $key);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        expect($url)->toStartWith('http')
            ->and($query)->toMatchArray(['w' => (string) $width, 'h' => (string) $height, 'fit' => 'crop-30-60-1']);
    }

    expect($post['class_list'] ?? null)->toContain('has-post-thumbnail');
});

it('leaves out, and logs, a portrait whose URL cannot be built', function (): void {
    Image::shouldReceive('manipulate')->andThrow(new RuntimeException('No image driver.'));
    Log::shouldReceive('warning')->twice()->with('The WordPress-shaped provider payload left out a portrait whose image URL could not be built.', [
        'person' => 'prov-chapel',
        'portrait' => 'mccoy.jpg',
        'exception' => 'No image driver.',
    ]);

    expect(wpMeta(wpChapel(['portrait' => 'mccoy.jpg'])))->toMatchArray(['physician_thumbnail' => null, 'physician_photo' => null]);
});

it('leaves out a portrait that is missing, or that a manipulator other than Glide, or an empty URL, would give', function (Closure $arrange, mixed $portrait): void {
    $arrange();

    expect(wpMeta(wpChapel(['portrait' => $portrait])))->toMatchArray(['physician_thumbnail' => null, 'physician_photo' => null]);
})->with([
    'a missing image' => [fn (): null => null, 'missing.jpg'],
    'an empty path first' => [fn (): null => null, ['', 'mccoy.jpg']],
    'no path' => [fn (): null => null, ['not' => 'a path']],
    'a manipulator other than Glide, which is not asked for a URL' => [function (): void {
        Image::shouldReceive('manipulate')->andReturn(Mockery::mock(ImageManipulator::class));
        Log::shouldReceive('warning')->never();
    }, 'mccoy.jpg'],
    'an empty URL' => [function (): void {
        $glide = Mockery::mock(GlideImageManipulator::class);
        $glide->shouldReceive('width')->andReturnSelf();
        $glide->shouldReceive('height')->andReturnSelf();
        $glide->shouldReceive('fit')->andReturnSelf();
        $glide->shouldReceive('build')->andReturn('');
        Image::shouldReceive('manipulate')->andReturn($glide);
    }, 'mccoy.jpg'],
]);
