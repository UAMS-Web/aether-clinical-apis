<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\FindADoc;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Term;
use Statamic\Fields\Value;
use Statamic\Taxonomies\LocalizedTerm;
use UAMSWeb\Aether\Enums\LanguageBCP47;
use UAMSWeb\Aether\People\Support\RoleTitleValue;

/**
 * Reads the public profile fields of a `people` entry the way both provider
 * payloads need them: the versioned `v1` payload and the temporary
 * WordPress-shaped one (#44, #52).
 *
 * Each method narrows what Statamic stores to plain values (strings, lists and
 * rows), leaving the payload to choose its own keys and shape, so the two
 * payloads cannot read the same field two ways.
 */
final class ProviderProfileValues
{
    /**
     * A field's HTML: a Bard or rich-text field rendered by its fieldtype, or text as stored.
     *
     * @param  Entry  $person  The person.
     * @param  string  $handle  The field's handle.
     * @return string The HTML, or empty.
     */
    public function html(Entry $person, string $handle): string
    {
        // Statamic gives a `Value` here; its return is untyped, so anything else is read as it is
        $augmented = $person->augmentedValue($handle);
        // @pest-mutate-ignore: InstanceOfToTrue
        $value = $augmented instanceof Value ? $augmented->value() : $augmented;
        if (\is_string($value)) {
            return $value;
        }

        // A Bard field with sets augments to a list of sets; keep the text ones' HTML
        if (\is_array($value)) {
            $html = '';
            foreach ($value as $set) {
                $text = \is_array($set) ? ($set['text'] ?? null) : null;
                // Concatenation converts a stringable object as the cast does; the cast keeps the type explicit
                // @pest-mutate-ignore: RemoveStringCast
                $html .= \is_string($text) ? $text : (\is_object($text) && method_exists($text, '__toString') ? (string) $text : '');
            }

            return $html;
        }

        return \is_object($value) && method_exists($value, '__toString') ? (string) $value : '';
    }

    /**
     * The person's languages, from their BCP 47 codes.
     *
     * @param  mixed  $value  The stored codes.
     * @return list<array{code: string, name: string}> The languages, in stored order; a code with no name is named as stored.
     */
    public function languages(mixed $value): array
    {
        return array_map(
            fn (string $code): array => ['code' => $code, 'name' => LanguageBCP47::tryFrom($code)?->description() ?? $code],
            $this->stringList($value),
        );
    }

    /**
     * The person's education and training rows: education first, then training.
     *
     * Disabled rows and anything that is not a row are left out.
     *
     * @param  Entry  $person  The person.
     * @return list<array{set: string, school: string, degree: string, specialty: string, description: string}> The rows; `set` is the row's set handle.
     */
    public function education(Entry $person): array
    {
        $rows = [];
        foreach (['education', 'training'] as $field) {
            $stored = $person->get($field);
            foreach (\is_array($stored) ? $stored : [] as $row) {
                if (! \is_array($row) || ($row['enabled'] ?? true) === false) {
                    continue;
                }

                $specialties = $this->termTitles($row['specialty'] ?? null, 'specialties');
                $rows[] = [
                    'set' => $this->text($row['type'] ?? null),
                    'school' => $this->termTitles($row['organization'] ?? null, 'education_organizations', keepUnknown: true)[0] ?? '',
                    'degree' => $this->termTitles($row['activity'] ?? null, 'credentials', keepUnknown: true)[0] ?? $this->text($row['degree_free_text'] ?? null),
                    'specialty' => $specialties !== [] ? implode(', ', $specialties) : $this->text($row['specialty_free_text'] ?? $row['field_of_study_free_text'] ?? null),
                    'description' => $this->text($row['notes'] ?? null),
                ];
            }
        }

        return $rows;
    }

    /**
     * The person's roles of one set from `job_title`: each department and composed title.
     *
     * @param  Entry  $person  The person.
     * @param  string  $set  The set: `faculty_role_title` or `academic_leadership_role`.
     * @return list<array{department: string, title: string}> The roles.
     */
    public function roles(Entry $person, string $set): array
    {
        $roles = [];
        $stored = $person->get('job_title');
        foreach (\is_array($stored) ? $stored : [] as $row) {
            if (! \is_array($row) || ($row['type'] ?? null) !== $set || ($row['enabled'] ?? true) === false) {
                continue;
            }

            $title = $row['title'] ?? null;
            $composed = \is_array($title) && ($title['mode'] ?? null) === RoleTitleValue::MODE_UNSTRUCTURED
                ? trim($this->text($title['value'] ?? null))
                : RoleTitleValue::composeFromMixed($title);
            $roles[] = [
                'department' => $this->entryTitles($row['department'] ?? null)[0] ?? '',
                'title' => \is_string($title) ? $title : $composed,
            ];
        }

        return $roles;
    }

    /**
     * The titles of the terms one column of a list of rows names, in row order.
     *
     * @param  mixed  $rows  The stored rows.
     * @param  string  $column  The column naming a term.
     * @param  string  $taxonomy  The terms' taxonomy.
     * @return list<string> The titles.
     */
    public function rowTermTitles(mixed $rows, string $column, string $taxonomy): array
    {
        $titles = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (\is_array($row) && ($row['enabled'] ?? true) !== false) {
                array_push($titles, ...$this->termTitles($row[$column] ?? null, $taxonomy));
            }
        }

        return $titles;
    }

    /**
     * The selected publications' citations, in stored order.
     *
     * Statamic stores a PubMed id and the citation it fetched; a row with no citation is left out.
     *
     * @param  mixed  $rows  The stored rows.
     * @return list<string> The citations.
     */
    public function publications(mixed $rows): array
    {
        $publications = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            $information = \is_array($row) ? $this->text($row['pubmed_information'] ?? null) : '';
            if ($information !== '') {
                $publications[] = $information;
            }
        }

        return $publications;
    }

    /**
     * The patient portal of the provider's first published location.
     *
     * Only the first published location is read, and a location that names no
     * portal term ends the search, as WordPress copies only the first one.
     *
     * @param  Entry  $person  The person.
     * @return ?array{name: string, url: string} The portal's name and website (empty when it has none), or null.
     */
    public function portal(Entry $person): ?array
    {
        foreach ($this->publishedEntries($person->get('clinical_locations')) as $location) {
            $term = $this->term($this->stringList($location->get('portals'))[0] ?? null, 'portals');
            if (! $term instanceof LocalizedTerm) {
                return null;
            }

            return [
                'name' => $this->text($term->get('title')),
                'url' => $this->text($term->get('official_website')),
            ];
        }

        return null;
    }

    /**
     * The published, live entries a relationship names, in stored order.
     *
     * @param  mixed  $value  The stored entry ids.
     * @return list<Entry> The entries.
     */
    public function publishedEntries(mixed $value): array
    {
        $entries = [];
        foreach ($this->stringList($value) as $id) {
            $entry = EntryFacade::find($id);
            if ($entry instanceof Entry && $entry->status() === 'published' && $entry->value('editors_only') !== true) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * The titles of the entries a relationship names, in stored order; one that does not exist is left out.
     *
     * @param  mixed  $value  The stored entry ids.
     * @return list<string> The titles.
     */
    public function entryTitles(mixed $value): array
    {
        $titles = [];
        foreach ($this->stringList($value) as $id) {
            $entry = EntryFacade::find($id);
            $title = $entry instanceof Entry ? $this->text($entry->get('title')) : '';
            if ($title !== '') {
                $titles[] = $title;
            }
        }

        return $titles;
    }

    /**
     * The titles of the terms a field names, in stored order.
     *
     * @param  mixed  $value  The stored slugs, bare or as `taxonomy::slug`.
     * @param  string  $taxonomy  The taxonomy a bare slug belongs to.
     * @param  bool  $keepUnknown  Whether a slug that names no term is given as stored rather than left out.
     * @return list<string> The titles.
     */
    public function termTitles(mixed $value, string $taxonomy, bool $keepUnknown = false): array
    {
        $titles = [];
        foreach ($this->stringList($value) as $reference) {
            $term = $this->term($reference, $taxonomy);
            $title = $term instanceof LocalizedTerm ? $this->text($term->get('title')) : '';
            if ($title !== '') {
                $titles[] = $title;
            } elseif ($keepUnknown) {
                $titles[] = $reference;
            }
        }

        return $titles;
    }

    /**
     * The term a stored reference names.
     *
     * @param  ?string  $reference  A slug, bare or as `taxonomy::slug`.
     * @param  string  $taxonomy  The taxonomy a bare slug belongs to.
     * @return ?LocalizedTerm The term, or null.
     */
    public function term(?string $reference, string $taxonomy): ?LocalizedTerm
    {
        if ($reference === null) {
            return null;
        }

        // `Term::find()` gives a localized term or null; its return is untyped, so anything else is read as none
        $found = Term::find(str_contains($reference, '::') ? $reference : $taxonomy.'::'.$reference);

        // @pest-mutate-ignore: InstanceOfToTrue
        return $found instanceof LocalizedTerm ? $found : null;
    }

    /**
     * A stored scalar as text: a string as it is, a number in decimal, anything else empty.
     *
     * @param  mixed  $value  The stored value.
     * @return string The text.
     */
    public function text(mixed $value): string
    {
        return \is_string($value) || \is_int($value) || \is_float($value) ? (string) $value : '';
    }

    /**
     * Whether a stored yes/no value is yes.
     *
     * @param  mixed  $value  The stored value.
     * @return bool Whether it is yes.
     */
    public function truthy(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * A stored scalar or list as a list of non-empty strings.
     *
     * @param  mixed  $value  The stored value.
     * @return list<string> The strings.
     */
    public function stringList(mixed $value): array
    {
        $values = \is_array($value) ? $value : [$value];

        return array_values(array_filter($values, fn (mixed $item): bool => \is_string($item) && $item !== ''));
    }
}
