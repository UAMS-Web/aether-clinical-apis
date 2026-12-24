<?php

declare(strict_types=1);

use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressPostId;
use UAMSWeb\Aether\ClinicalApis\FindADoc\WordPress\WordPressProviderMeta;

covers(WordPressProviderMeta::class, WordPressPostId::class);

/**
 * The text helpers that reproduce what WordPress does to a provider's values.
 *
 * @command vendor/bin/pest tests/Unit/WordPressProviderMetaTest.php
 */
it('shortens text to its first words with a marker, as wp_trim_words() does', function (string $html, int $words, string $expected): void {
    expect(WordPressProviderMeta::trimWords($html, $words))->toBe($expected);
})->with([
    'longer' => ['<p>one two  three</p> <p>four</p>', 3, 'one two three &hellip;'],
    'tags joined with no space, as WordPress joins them' => ['<p>in</p><p>to</p>', 1, 'into'],
    'exactly as long' => ["one\ttwo\nthree", 3, 'one two three'],
    'shorter' => ['<b>one</b>', 3, 'one'],
    'empty' => ['  ', 3, ''],
    'nothing, with no words kept' => ['', 0, ''],
]);

it('writes a US number as 999-999-9999 and leaves any other as stored', function (mixed $stored, string $expected): void {
    expect(WordPressProviderMeta::phone($stored))->toBe($expected);
})->with([
    'E.164' => ['+15015550111', '501-555-0111'],
    'ten digits' => ['(501) 555-0111', '501-555-0111'],
    'eleven digits not starting with 1' => ['25015550111', '25015550111'],
    'foreign' => [' +442071234567 ', '+442071234567'],
    'empty' => ['', ''],
    'blank' => ['  ', ''],
    'not a string' => [5015550111, ''],
]);

it('escapes text for a JavaScript string as esc_js() does', function (): void {
    expect(WordPressProviderMeta::escapeJs("It's \"Bones\" & <b>\r\nMcCoy"))->toBe('It\\\'s &quot;Bones&quot; &amp; &lt;b&gt;\\nMcCoy')
        ->and(WordPressProviderMeta::escapeJs('&amp; &#039;x&#39;'))->toBe("&amp; \\'x\\'")
        ->and(WordPressProviderMeta::escapeJs("a\nb\rc"))->toBe('a\\nbc');
});

it('embeds the podcast widget with the escaped name', function (): void {
    $widget = WordPressProviderMeta::podcast("O'Hara");

    expect($widget)->toStartWith('<script type="text/javascript" src="https://radiomd.com/widget/easyXDM.js">')
        ->toContain('radiomd_embedded_filtered_doctor("uams","radiomd-embedded-filtered-doctor",303,1837,"O\\\'Hara");')
        ->toEndWith('<div class="content-width mt-8" id="radiomd-embedded-filtered-tag"></div>')
        ->and(WordPressProviderMeta::podcast(''))->toContain(',1837,"");');
});

it('derives an id above every WordPress id and below 2^53, the same each time', function (): void {
    $id = WordPressPostId::derive('prov-mccoy');

    expect($id)->toBeGreaterThanOrEqual(WordPressPostId::DERIVED_FLOOR)
        ->toBeLessThan(2 ** 53)
        ->toBe(WordPressPostId::DERIVED_FLOOR + (int) hexdec(substr(sha1('prov-mccoy'), 0, 10)))
        ->not->toBe(WordPressPostId::derive('prov-kirk'))
        ->and(WordPressPostId::DERIVED_FLOOR + 0xFFFFFFFFFF)->toBeLessThan(2 ** 53)
        ->and(WordPressPostId::DERIVED_FLOOR)->toBe(1_000_000_000_000);
});

it('strips and re-adds backslashes as esc_js() does, so a trailing one cannot end the string', function (): void {
    expect(WordPressProviderMeta::escapeJs('Smith\\'))->toBe('Smith')
        ->and(WordPressProviderMeta::escapeJs('a\\\\b'))->toBe('a\\\\b');
});
