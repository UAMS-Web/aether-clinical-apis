<?php

declare(strict_types=1);

use Statamic\Entries\Entry as EntryInstance;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Stache;

/**
 * The worked example of the wiki's "Register an endpoint" guide, loaded from
 * the page itself, so the guide's code is what the tests run.
 *
 * Each PHP block the page marks with `<!-- guide-example -->` is written to a
 * file of its own and required, the way a host autoloads it.
 */

/**
 * The guide page's path.
 */
function guidePage(): string
{
    return dirname(__DIR__, 2).'/docs/wiki/Register-an-endpoint.md';
}

/**
 * The PHP blocks the guide marks as its worked example, in page order.
 *
 * @return list<string> Each block's source.
 */
function guideExampleBlocks(): array
{
    $page = mustBeString(file_get_contents(guidePage()), 'the guide page');
    preg_match_all('/^<!-- guide-example -->\R```php\R(.*?)^```$/ms', $page, $matches);

    return $matches[1];
}

/**
 * The guide's contract test, the PHP block the page marks with `<!-- guide-contract-test -->`.
 */
function guideContractTest(): string
{
    $page = mustBeString(file_get_contents(guidePage()), 'the guide page');
    preg_match('/^<!-- guide-contract-test -->\R```php\R(.*?)^```$/ms', $page, $match);

    return $match[1] ?? '';
}

/**
 * Load the guide's example classes once per process, and return their names.
 *
 * @return list<class-string> The classes, in page order.
 */
function guideExampleClasses(): array
{
    $directory = sys_get_temp_dir().'/guide-examples-'.uniqid('', true);
    $classes = [];

    foreach (guideExampleBlocks() as $index => $source) {
        preg_match('/^namespace ([\w\\\\]+);/m', $source, $namespace);
        preg_match('/^final class (\w+)/m', $source, $class);
        $name = ($namespace[1] ?? '').'\\'.($class[1] ?? '');

        if (! class_exists($name, false)) {
            if (! is_dir($directory)) {
                mkdir($directory, 0o777, true);
            }

            $file = "{$directory}/{$index}.php";
            file_put_contents($file, $source);
            require $file;
            unlink($file);
        }

        /** @var class-string $name */
        $classes[] = $name;
    }

    if (is_dir($directory)) {
        rmdir($directory);
    }

    return $classes;
}

/**
 * Make the guide's `clinic_locations` collection under a Stache directory of this test's own.
 */
function guideSetUp(): void
{
    $directory = guideStacheDirectory(fresh: true);
    Stache::stores()->each(fn ($store) => $store->directory($directory.'/'.$store->key()));

    $collection = CollectionFacade::make('clinic_locations');
    $collection->title('Clinic Locations');
    $collection->save();
}

/**
 * Remove the test's Stache directory.
 */
function guideTearDown(): void
{
    app('files')->deleteDirectory(guideStacheDirectory());
}

/**
 * The directory this test saves entries under, made new when asked.
 */
function guideStacheDirectory(bool $fresh = false): string
{
    static $directory = '';

    if ($fresh || $directory === '') {
        $directory = sys_get_temp_dir().'/guide-api-'.uniqid('', true);
    }

    return $directory;
}

/**
 * Save a clinic location, firing Statamic's events as an editor's save does.
 */
function guideLocation(string $id, string $title, ?string $city, bool $published = true): EntryInstance
{
    $entry = new EntryInstance;
    $entry->collection('clinic_locations');
    $entry->id($id);
    $entry->slug(str($title)->slug()->toString());
    $entry->published($published);
    $entry->data(['title' => $title, 'city' => $city]);
    $entry->save();

    return $entry;
}
