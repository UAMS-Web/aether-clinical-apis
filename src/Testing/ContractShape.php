<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Testing;

/**
 * What the contract assertions check in a decoded JSON payload: the keys it
 * holds that were not declared, the keys it holds that no endpoint may
 * return, and its shape (key names and value types, not values).
 *
 * A path names a value from the payload's top, such as `locations[0].city`.
 */
final class ContractShape
{
    /**
     * Key names no registered endpoint's payload may hold at any depth, compared without regard to case.
     *
     * @var list<string>
     */
    public const array DENIED_KEYS = ['npi', 'email', 'telephone', 'epic_ser_id', 'uams_workday_id', 'gender'];

    /**
     * The paths of the keys a payload holds that the tree does not declare.
     *
     * A list is read element by element against the same tree. A key the tree
     * maps to null may hold a scalar or a list of scalars; an object under it
     * has undeclared keys.
     *
     * @param  mixed  $payload  The decoded payload.
     * @param  ?array<array-key, mixed>  $allowed  The allowed-key tree, as `EndpointDefinition::$allowedKeys` holds it; null for none.
     * @param  string  $path  Where the payload sits; empty at the top.
     * @return list<string> The undeclared keys' paths, in the order they occur.
     */
    public static function undeclaredPaths(mixed $payload, ?array $allowed, string $path = ''): array
    {
        if (! \is_array($payload)) {
            return [];
        }

        $found = [];
        foreach ($payload as $name => $value) {
            // Read each element of a list against the same keys
            if (array_is_list($payload)) {
                array_push($found, ...self::undeclaredPaths($value, $allowed, "{$path}[{$name}]"));

                continue;
            }

            // Name an object's key the tree does not hold, else read its value against the key's own tree
            $child = self::child($path, (string) $name);
            if ($allowed === null || ! \array_key_exists($name, $allowed)) {
                $found[] = $child;

                continue;
            }

            $tree = $allowed[$name];
            array_push($found, ...self::undeclaredPaths($value, \is_array($tree) ? $tree : null, $child));
        }

        return $found;
    }

    /**
     * The paths of the keys a payload holds, at any depth, whose names are denied.
     *
     * @param  mixed  $payload  The decoded payload.
     * @param  string  $path  Where the payload sits; empty at the top.
     * @return list<string> The denied keys' paths, in the order they occur.
     */
    public static function deniedPaths(mixed $payload, string $path = ''): array
    {
        if (! \is_array($payload)) {
            return [];
        }

        $found = [];
        $isList = array_is_list($payload);
        foreach ($payload as $name => $value) {
            $child = $isList ? "{$path}[{$name}]" : self::child($path, (string) $name);
            if (! $isList && \in_array(strtolower((string) $name), self::DENIED_KEYS, true)) {
                $found[] = $child;
            }

            array_push($found, ...self::deniedPaths($value, $child));
        }

        return $found;
    }

    /**
     * The payload's shape: each value's type in place of the value.
     *
     * An object maps its keys, sorted, to their shapes; a list becomes the
     * distinct shapes of its elements, sorted; a scalar becomes its type name
     * (`string`, `int`, `float`, `bool` or `null`).
     *
     * @param  mixed  $payload  The decoded payload.
     * @return mixed The shape.
     */
    public static function shape(mixed $payload): mixed
    {
        if (! \is_array($payload)) {
            return get_debug_type($payload);
        }

        // A list: each distinct element shape once, in a stable order
        if (array_is_list($payload)) {
            $shapes = [];
            foreach ($payload as $value) {
                $shape = self::shape($value);
                $shapes[json_encode($shape, JSON_THROW_ON_ERROR)] = $shape;
            }

            ksort($shapes, SORT_STRING);

            return array_values($shapes);
        }

        // An object: its keys in order, each with its value's shape
        $shape = [];
        foreach ($payload as $name => $value) {
            $shape[(string) $name] = self::shape($value);
        }

        ksort($shape, SORT_STRING);

        return $shape;
    }

    /**
     * The path of an object's key.
     *
     * @param  string  $path  The object's path; empty at the top.
     * @param  string  $name  The key.
     * @return string The key's path.
     */
    private static function child(string $path, string $name): string
    {
        return $path === '' ? $name : "{$path}.{$name}";
    }
}
