<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use UAMSWeb\Aether\Clinical\Computeds\ProviderPeople\ClinicalTitleResolver;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderPayloadTransformer;
use UAMSWeb\Aether\ClinicalApis\FindADoc\ProviderProfileValues;
use UAMSWeb\Aether\People\ComputedFields\ProviderPeople\ProviderPeoplePersonNameComputedValues;

/**
 * Pins the provider payload `ProviderPayloadTransformer` builds for the Find-a-Doc read
 * API (UAMS-Web/uams-statamic-archive#1043), field by field, including how each stored
 * value is narrowed.
 *
 * `ProviderApiTest` covers the endpoints and the allow-list end to end; this file drives
 * the transformer directly so every narrowing rule is asserted on its own: empty and
 * non-string values become null, a stored list keeps only its non-empty strings, a
 * specialization id outside `clinical_specializations` is dropped, and a stored
 * `true_false` value becomes a strict bool. The name services are stubbed, so a name
 * pair the real service never produces (a non-string `text`) can be fed in; the
 * clinical title runs through the real resolver.
 *
 * Ported from the host's `tests/Feature/Services/Api/FindADoc/ProviderPayloadTransformerTest.php`,
 * where it drove the copy in `uams-web/aether-clinical`.
 *
 * @command vendor/bin/pest tests/Integration/FindADoc/ProviderPayloadTransformerTest.php
 */
covers(ProviderPayloadTransformer::class);

beforeEach(function (): void {
    // Save the entries under a directory of this test's own, so no worker reads another's
    $directory = payloadTransformerStacheDirectory(fresh: true);
    Stache::stores()->each(fn ($store) => $store->directory($directory.'/'.$store->key()));

    $people = CollectionFacade::make('people');
    $people->title('People');
    $people->routes('/people/{slug}');
    $people->save();

    $specializations = CollectionFacade::make('clinical_specializations');
    $specializations->title('Clinical Specializations');
    $specializations->sites(['default']);
    $specializations->save();

    $other = CollectionFacade::make('payload_transformer_other');
    $other->title('Other');
    $other->save();
});

afterEach(function (): void {
    app('files')->deleteDirectory(payloadTransformerStacheDirectory());
});

/**
 * The directory this test saves entries under, made new when asked.
 */
function payloadTransformerStacheDirectory(bool $fresh = false): string
{
    static $directory = '';

    if ($fresh || $directory === '') {
        $directory = sys_get_temp_dir().'/fad-transformer-'.uniqid('', true);
    }

    return $directory;
}

/**
 * Persist an entry in the given collection and return its id.
 *
 * @param  array<string, mixed>  $data
 */
function payloadTransformerEntry(string $collection, string $slug, array $data = []): string
{
    /** @var EntryInstance $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale('default');
    $entry->slug($slug);
    $entry->published(true);
    $entry->data(['title' => ucfirst($slug), ...$data]);
    $entry->saveQuietly();

    return mustBeString($entry->id(), "the {$slug} id");
}

/**
 * A saved `people` entry carrying the given fields.
 *
 * @param  array<string, mixed>  $fields
 */
function payloadTransformerPerson(string $slug, array $fields = []): EntryInstance
{
    /** @var EntryInstance $entry */
    $entry = Entry::make();
    $entry->collection('people');
    $entry->slug($slug);
    $entry->published(true);
    $entry->data(['title' => '', ...$fields]);
    $entry->saveQuietly();

    return $entry;
}

/**
 * The transformer with each name computed returning the given `text`.
 *
 * @param  array{full?: mixed, with_credentials?: mixed, short?: mixed, prefix?: mixed}  $texts
 */
function payloadTransformerTransformer(array $texts = []): ProviderPayloadTransformer
{
    // Stand in for each name computed with a fixed pair, so a pair the real service never builds can be fed in
    $names = new class($texts) extends ProviderPeoplePersonNameComputedValues
    {
        /**
         * Hold the texts to answer with.
         *
         * @param  array{full?: mixed, with_credentials?: mixed, short?: mixed, prefix?: mixed}  $texts  The `text` of each name.
         */
        public function __construct(private readonly array $texts)
        {
            parent::__construct();
        }

        /**
         * The full name.
         *
         * @param  EntryInstance  $entry  The person.
         * @return array<string, mixed> The name pair.
         */
        #[Override]
        public function getDisplayNameFull(EntryInstance $entry): array
        {
            return ['text' => $this->texts['full'] ?? 'Leonard McCoy', 'phonetic_text' => ''];
        }

        /**
         * The full name with credentials.
         *
         * @param  EntryInstance  $entry  The person.
         * @return array<string, mixed> The name pair.
         */
        #[Override]
        public function getDisplayNameFullWithCredentials(EntryInstance $entry): array
        {
            return ['text' => $this->texts['with_credentials'] ?? 'Leonard McCoy, MD', 'phonetic_text' => ''];
        }

        /**
         * The short name with its prefix.
         *
         * @param  EntryInstance  $entry  The person.
         * @return array<string, mixed> The name pair.
         */
        #[Override]
        public function getDisplayNameShortWithPrefix(EntryInstance $entry): array
        {
            return ['text' => $this->texts['short'] ?? 'Dr. McCoy', 'phonetic_text' => ''];
        }

        /**
         * The prefix.
         *
         * @param  EntryInstance  $entry  The person.
         * @return array<string, mixed> The name pair.
         */
        #[Override]
        public function getPrefixValue(EntryInstance $entry): array
        {
            return ['text' => $this->texts['prefix'] ?? 'Dr.', 'phonetic_text' => ''];
        }
    };

    return new ProviderPayloadTransformer($names, new ClinicalTitleResolver, new ProviderProfileValues);
}

it('builds the full allow-listed payload from a filled-in person', function (): void {
    $cardiology = payloadTransformerEntry('clinical_specializations', 'cardiology', ['title_specialization_patient' => 'Heart Doctor']);
    $surgery = payloadTransformerEntry('clinical_specializations', 'thoracic-surgery');

    $person = payloadTransformerPerson('leonard-mccoy', [
        'credentials' => ['md', 'phd'],
        'clinical_specializations' => [$cardiology, $surgery],
        'service_line' => ['heart', 'lungs'],
        'pronouns' => 'he-him',
        'accepting_patients_query' => true,
        'referral_required' => true,
        'trainee_type' => 'resident',
        'portrait' => 'portraits/mccoy-3x4.jpg',
        'portrait_wide' => 'portraits/mccoy-16x9.jpg',
        'npi' => '1234567890',
        'gender' => 'Female',
    ]);

    expect(payloadTransformerTransformer()->toArray($person))->toBe([
        'id' => $person->id(),
        'slug' => 'leonard-mccoy',
        'url' => $person->absoluteUrl(),
        'name' => [
            'full' => 'Leonard McCoy',
            'full_with_credentials' => 'Leonard McCoy, MD',
            'short_with_prefix' => 'Dr. McCoy',
            'prefix' => 'Dr.',
        ],
        'credentials' => ['md', 'phd'],
        'clinical_title' => 'Heart Doctor',
        'specialties' => ['cardiology', 'thoracic-surgery'],
        'service_line' => ['heart', 'lungs'],
        'pronouns' => 'he-him',
        'gender' => 'Female',
        'npi' => '1234567890',
        'languages' => [],
        'patient_types' => [],
        'appointments' => [
            'accepting_new_patients' => true,
            'referral_required' => true,
            'eligible' => false,
            'second_opinion' => false,
            'primary_care' => false,
        ],
        'portal' => null,
        'is_resident' => true,
        'portrait' => [
            'headshot' => 'portraits/mccoy-3x4.jpg',
            'wide' => 'portraits/mccoy-16x9.jpg',
        ],
        'biography' => ['clinical_short' => null, 'clinical' => null, 'academic' => null, 'research' => null],
        'clinical_focus' => null,
        'media' => ['video_url' => null, 'podcast_guest_name' => null],
        'education' => [],
        'boards' => [],
        'associations' => [],
        'academic' => ['appointments' => [], 'leadership_roles' => []],
        'research' => ['interests' => null, 'profile_url' => null, 'publications' => [], 'pubmed_author_id' => null],
        'locations' => [],
        'expertise' => [],
        'conditions' => [],
        'treatments' => [],
        'regions' => [],
    ])
        ->and($person->absoluteUrl())->toEndWith('/people/leonard-mccoy');
});

it('emits null or empty values for a person with nothing filled in', function (): void {
    $person = payloadTransformerPerson('blank');

    expect(payloadTransformerTransformer(['full' => '', 'with_credentials' => '', 'short' => '', 'prefix' => ''])->toArray($person))->toBe([
        'id' => $person->id(),
        'slug' => 'blank',
        'url' => $person->absoluteUrl(),
        'name' => [
            'full' => null,
            'full_with_credentials' => null,
            'short_with_prefix' => null,
            'prefix' => null,
        ],
        'credentials' => [],
        'clinical_title' => null,
        'specialties' => [],
        'service_line' => [],
        'pronouns' => null,
        'gender' => null,
        'npi' => null,
        'languages' => [],
        'patient_types' => [],
        'appointments' => [
            'accepting_new_patients' => false,
            'referral_required' => false,
            'eligible' => false,
            'second_opinion' => false,
            'primary_care' => false,
        ],
        'portal' => null,
        'is_resident' => false,
        'portrait' => [
            'headshot' => null,
            'wide' => null,
        ],
        'biography' => ['clinical_short' => null, 'clinical' => null, 'academic' => null, 'research' => null],
        'clinical_focus' => null,
        'media' => ['video_url' => null, 'podcast_guest_name' => null],
        'education' => [],
        'boards' => [],
        'associations' => [],
        'academic' => ['appointments' => [], 'leadership_roles' => []],
        'research' => ['interests' => null, 'profile_url' => null, 'publications' => [], 'pubmed_author_id' => null],
        'locations' => [],
        'expertise' => [],
        'conditions' => [],
        'treatments' => [],
        'regions' => [],
    ]);
});

it('emits the stored NPI as its digits, whether YAML loaded it as a string or an integer', function (mixed $stored, ?string $expected): void {
    $payload = payloadTransformerTransformer()->toArray(payloadTransformerPerson('npi-'.md5(var_export($stored, true)), ['npi' => $stored]));

    expect($payload['npi'])->toBe($expected);
})->with([
    'a string' => ['1234567890', '1234567890'],
    'an integer' => [1234567890, '1234567890'],
    'an empty string' => ['', null],
    'a list' => [['1234567890'], null],
]);

it('emits the stored gender, or null when none is a string', function (mixed $stored, ?string $expected): void {
    $payload = payloadTransformerTransformer()->toArray(payloadTransformerPerson('gender-'.md5(var_export($stored, true)), ['gender' => $stored]));

    expect($payload['gender'])->toBe($expected);
})->with([
    'a value' => ['Other', 'Other'],
    'an empty string' => ['', null],
    'an integer' => [1, null],
]);

it('emits null for a name whose text is not a string', function (): void {
    $payload = payloadTransformerTransformer(['full' => 42, 'with_credentials' => ['x'], 'short' => true, 'prefix' => 1.5])
        ->toArray(payloadTransformerPerson('odd-names'));

    expect($payload['name'])->toBe([
        'full' => null,
        'full_with_credentials' => null,
        'short_with_prefix' => null,
        'prefix' => null,
    ]);
});

it('emits null for a non-string or empty scalar field', function (mixed $stored): void {
    $payload = payloadTransformerTransformer()->toArray(payloadTransformerPerson('scalar', [
        'pronouns' => $stored,
        'portrait' => $stored,
        'portrait_wide' => $stored,
    ]));

    expect($payload['pronouns'])->toBeNull()
        ->and($payload['portrait'])->toBe(['headshot' => null, 'wide' => null]);
})->with([
    'an empty string' => [''],
    'a list' => [['he-him']],
    'an integer' => [7],
]);

it('narrows a stored list to its non-empty strings, in order', function (mixed $stored, array $expected): void {
    $payload = payloadTransformerTransformer()->toArray(payloadTransformerPerson('lists', [
        'credentials' => $stored,
        'service_line' => $stored,
    ]));

    expect($payload['credentials'])->toBe($expected)
        ->and($payload['service_line'])->toBe($expected);
})->with([
    'a single string' => ['md', ['md']],
    'an empty string' => ['', []],
    'a mixed list' => [['md', '', 7, null, ['x'], 'do'], ['md', 'do']],
    'an integer' => [7, []],
    'a boolean' => [true, []],
]);

it('emits the slug of each stored specialization in the collection, and drops every other id', function (): void {
    $cardiology = payloadTransformerEntry('clinical_specializations', 'cardiology');
    $elsewhere = payloadTransformerEntry('payload_transformer_other', 'oncology');
    $surgery = payloadTransformerEntry('clinical_specializations', 'thoracic-surgery');

    $payload = payloadTransformerTransformer()->toArray(payloadTransformerPerson('specialist', [
        'clinical_specializations' => [$surgery, 'no-such-id', $elsewhere, '', 7, $cardiology],
    ]));

    expect($payload['specialties'])->toBe(['thoracic-surgery', 'cardiology']);
});

it('drops a specialization whose slug is null or empty', function (?string $stored, ?string $read): void {
    // Statamic's slug getter returns null for a falsy slug and `Str::slug()` of anything
    // else, which is '' for a slug made only of punctuation. A saved entry does not keep
    // such a slug, so the lookup is pointed at an unsaved one.
    /** @var EntryInstance $noSlug */
    $noSlug = Entry::make();
    $noSlug->collection('clinical_specializations');
    $noSlug->locale('default');
    $noSlug->id('payload-transformer-no-slug');
    $noSlug->slug($stored);
    $noSlug->data(['title' => 'No Slug']);

    $cardiologyId = payloadTransformerEntry('clinical_specializations', 'cardiology');
    $cardiology = Entry::find($cardiologyId);
    if (! $cardiology instanceof EntryInstance) {
        throw new RuntimeException('The cardiology entry was not saved.');
    }
    $person = payloadTransformerPerson('no-slug-specialty', [
        'clinical_specializations' => ['payload-transformer-no-slug', $cardiologyId],
    ]);

    Entry::shouldReceive('find')->andReturnUsing(fn (string $id): ?EntryInstance => match ($id) {
        'payload-transformer-no-slug' => $noSlug,
        $cardiologyId => $cardiology,
        default => null,
    });

    expect($noSlug->slug())->toBe($read)
        ->and(payloadTransformerTransformer()->toArray($person)['specialties'])->toBe(['cardiology']);
})->with([
    'no slug' => [null, null],
    'a punctuation-only slug' => ['!!!', ''],
]);

it('reads a single stored specialization id as a one-item list', function (): void {
    $cardiology = payloadTransformerEntry('clinical_specializations', 'cardiology');

    $payload = payloadTransformerTransformer()->toArray(payloadTransformerPerson('one-specialty', [
        'clinical_specializations' => $cardiology,
    ]));

    expect($payload['specialties'])->toBe(['cardiology']);
});

it('reads the stored true_false forms as strict booleans', function (mixed $stored, bool $expected): void {
    $payload = payloadTransformerTransformer()->toArray(payloadTransformerPerson('flags', [
        'accepting_patients_query' => $stored,
        'referral_required' => $stored,
        'appointments_query' => $stored,
        'second_opinions_query' => $stored,
        'primary_care_query' => $stored,
    ]));

    expect($payload['appointments'])->toBe([
        'accepting_new_patients' => $expected,
        'referral_required' => $expected,
        'eligible' => $expected,
        'second_opinion' => $expected,
        'primary_care' => $expected,
    ]);
})->with([
    'true' => [true, true],
    'the string "1"' => ['1', true],
    'the string "true"' => ['true', true],
    'false' => [false, false],
    'the string "0"' => ['0', false],
    'the string "false"' => ['false', false],
    'null' => [null, false],
]);

it('reports a resident from the trainee type, and nobody else', function (mixed $traineeType, bool $expected): void {
    // `is_resident` reads `trainee_type`, which replaced the yes/no `resident_query` (#696)
    $payload = payloadTransformerTransformer()->toArray(payloadTransformerPerson('trainee', array_filter(
        ['trainee_type' => $traineeType],
        static fn (mixed $value): bool => $value !== null,
    )));

    expect($payload['is_resident'])->toBe($expected);
})->with([
    'a resident' => ['resident', true],
    'a fellow' => ['fellow', false],
    'not a trainee' => ['none', false],
    'never asked' => [null, false],
]);
