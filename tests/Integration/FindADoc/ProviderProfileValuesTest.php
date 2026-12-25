<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryInstance;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderProfileValues;

covers(ProviderProfileValues::class);

/**
 * The readers both provider payloads share, at the edges the payload tests do
 * not reach: a stored number read as text, and a specialty given only as free
 * text.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/ProviderProfileValuesTest.php
 */
beforeEach(function (): void {
    fadApiSetUp();
});

afterEach(function (): void {
    fadApiTearDown();
});

it('reads a stored number as its decimal text, and anything else not text as empty', function (mixed $stored, string $expected): void {
    expect((new ProviderProfileValues)->text($stored))->toBe($expected);
})->with([
    'a string' => ['Vaccines', 'Vaccines'],
    'an integer' => [7, '7'],
    'a float' => [1.5, '1.5'],
    'a list' => [['x'], ''],
    'null' => [null, ''],
]);

it("reads a row's free-text specialty, and the field of study only when there is none", function (array $row, string $expected): void {
    $person = new EntryInstance;
    $person->collection('people');
    $person->data(['education' => [['type' => 'post_secondary', ...$row]]]);

    $rows = (new ProviderProfileValues)->education($person);

    expect(array_column($rows, 'specialty'))->toBe([$expected]);
})->with([
    'a specialty only' => [['specialty_free_text' => 'Surgery'], 'Surgery'],
    'a field of study only' => [['field_of_study_free_text' => 'Biology'], 'Biology'],
    'both' => [['specialty_free_text' => 'Surgery', 'field_of_study_free_text' => 'Biology'], 'Surgery'],
    'neither' => [[], ''],
]);

it("reads a row's degree from its credential, and from the free text only when there is none", function (array $row, string $expected): void {
    $person = new EntryInstance;
    $person->collection('people');
    $person->data(['education' => [['type' => 'post_secondary', ...$row]]]);

    expect(array_column((new ProviderProfileValues)->education($person), 'degree'))->toBe([$expected]);
})->with([
    'free text only' => [['degree_free_text' => 'BSN'], 'BSN'],
    'a credential and free text' => [['activity' => ['unknown-degree'], 'degree_free_text' => 'Ignored'], 'unknown-degree'],
    'neither' => [[], ''],
]);
