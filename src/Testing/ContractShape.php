<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\ClinicalApis\Testing;

use stdClass;

/**
 * What the contract assertions check in a decoded JSON payload: the keys it
 * holds that were not declared, the keys it holds that no endpoint may
 * return, and its shape (key names and value types, not values).
 *
 * An object is a `stdClass`, as `json_decode()` gives one without its
 * associative flag, or an array whose keys are not `0` to `n`; a list is an
 * array whose keys are. A path names a value from the payload's top, such as
 * `locations[0].city`.
 */
final class ContractShape
{
    /**
     * Key names no registered endpoint's payload may hold at any depth, compared without regard to case.
     *
     * A key is denied when its name is one of these or ends in one after an underscore, so
     * `physician_email` is denied as `email` is. Each is a field no public page shows: the
     * contact fields and the Epic and Workday identifiers (`docs/DECISIONS.md`, #45).
     *
     * @var list<string>
     */
    public const array DENIED_KEYS = [
        'email',
        'telephone',
        'fax',
        'epic_ser_id',
        'uams_workday_id',
        'workday_universal_id',
        'workday_employee_id',
        'workday_contingent_worker_id',
        'workday_student_id',
    ];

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
        // Read each element of a list against the same keys
        if (self::isList($payload)) {
            $found = [];
            foreach ($payload as $index => $value) {
                array_push($found, ...self::undeclaredPaths($value, $allowed, "{$path}[{$index}]"));
            }

            return $found;
        }

        // Name an object's key the tree does not hold, else read its value against the key's own tree
        $found = [];
        foreach (self::properties($payload) ?? [] as $name => $value) {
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
        if (self::isList($payload)) {
            $found = [];
            foreach ($payload as $index => $value) {
                array_push($found, ...self::deniedPaths($value, "{$path}[{$index}]"));
            }

            return $found;
        }

        $found = [];
        foreach (self::properties($payload) ?? [] as $name => $value) {
            $child = self::child($path, (string) $name);
            if (self::isDenied((string) $name)) {
                $found[] = $child;
            }

            array_push($found, ...self::deniedPaths($value, $child));
        }

        return $found;
    }

    /**
     * Whether a key name is denied: one of `DENIED_KEYS`, or one of them after an underscore.
     *
     * @param  string  $name  The key name.
     * @return bool Whether no endpoint may return it.
     */
    private static function isDenied(string $name): bool
    {
        $name = strtolower($name);
        foreach (self::DENIED_KEYS as $denied) {
            if ($name === $denied || str_ends_with($name, '_'.$denied)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The payload's shape, as a snapshot stores it.
     *
     * An object becomes an object of its keys, sorted, each with its value's
     * shape. A list becomes a list of one shape, its elements' merged, or an
     * empty list when it has none. A scalar becomes `string`, `number` (an
     * integer or a float, which JSON does not tell apart), `bool` or `null`.
     * Merging keeps what the elements show: `null` gives way to any other
     * shape, two scalar types become both (`number|string`), and two objects
     * keep every key either holds.
     *
     * @param  mixed  $payload  The decoded payload.
     * @return mixed The shape: a string, a list of at most one shape, or a `stdClass`.
     */
    public static function shape(mixed $payload): mixed
    {
        // A list: one shape for all its elements
        if (self::isList($payload)) {
            $merged = null;
            foreach ($payload as $value) {
                $shape = self::shape($value);
                $merged = $merged === null ? $shape : self::merge($merged, $shape);
            }

            return $merged === null ? [] : [$merged];
        }

        // An object: its keys in order, each with its value's shape
        $properties = self::properties($payload);
        if ($properties === null) {
            return self::scalarType($payload);
        }

        ksort($properties, SORT_STRING);
        $shape = new stdClass;
        foreach ($properties as $name => $value) {
            $shape->{$name} = self::shape($value);
        }

        return $shape;
    }

    /**
     * How a payload departs from a stored shape: a key renamed, missing or added, or a value of another type.
     *
     * A null value, and an empty list, match any shape, as do a value whose
     * stored shape is `null` and the elements of a list stored empty: those
     * record values, not types.
     *
     * @param  mixed  $shape  The stored shape, as `shape()` gives it and `json_decode()` reads it back without its associative flag.
     * @param  mixed  $payload  The decoded payload.
     * @param  string  $path  Where the payload sits; empty at the top.
     * @return list<string> Each departure, naming its path.
     */
    public static function mismatches(mixed $shape, mixed $payload, string $path = ''): array
    {
        $where = $path === '' ? 'the payload' : $path;
        if ($payload === null || $shape === 'null') {
            return [];
        }

        // A stored list: each element against its one element shape
        if (\is_array($shape)) {
            if (! self::isList($payload)) {
                return ["{$where}: a list in the snapshot, ".self::describe($payload).' now'];
            }

            $found = [];
            if ($shape !== []) {
                foreach ($payload as $index => $value) {
                    array_push($found, ...self::mismatches($shape[0], $value, "{$path}[{$index}]"));
                }
            }

            return $found;
        }

        // A stored object: the same keys, each matching
        if ($shape instanceof stdClass) {
            $properties = self::properties($payload);
            if ($properties === null || self::isList($payload)) {
                return ["{$where}: an object in the snapshot, ".self::describe($payload).' now'];
            }

            $found = [];
            $stored = get_object_vars($shape);
            foreach ($stored as $name => $value) {
                $child = self::child($path, (string) $name);
                $found = [...$found, ...(\array_key_exists($name, $properties) ? self::mismatches($value, $properties[$name], $child) : ["{$child}: missing"])];
            }

            foreach (array_keys($properties) as $name) {
                if (! \array_key_exists($name, $stored)) {
                    $found[] = self::child($path, (string) $name).': not in the snapshot';
                }
            }

            return $found;
        }

        // A stored scalar type: the value's type among those recorded
        $type = self::describe($payload);

        // A type name is never a numeric string, so a loose comparison matches exactly what a strict one does:
        // the strict flag's mutant is equivalent
        // @pest-mutate-ignore: TrueToFalse
        return \is_string($shape) && \in_array($type, explode('|', $shape), true) ? [] : ["{$where}: ".(\is_string($shape) ? $shape : get_debug_type($shape))." in the snapshot, {$type} now"];
    }

    /**
     * Merge two shapes into one that both match.
     *
     * @param  mixed  $first  A shape.
     * @param  mixed  $second  Another shape.
     * @return mixed The merged shape.
     */
    private static function merge(mixed $first, mixed $second): mixed
    {
        // Null tells nothing beyond the other shape
        if ($first === 'null' || $second === 'null') {
            return $first === 'null' ? $second : $first;
        }

        // Two scalar types: every type either records
        if (\is_string($first) && \is_string($second)) {
            $types = array_unique([...explode('|', $first), ...explode('|', $second)]);
            sort($types);

            return implode('|', $types);
        }

        // Two lists: their element shapes merged, an empty one adding nothing
        if (\is_array($first) && \is_array($second)) {
            return $first === [] || $second === [] ? [...$first, ...$second] : [self::merge($first[0], $second[0])];
        }

        // Two objects: every key either holds
        if ($first instanceof stdClass && $second instanceof stdClass) {
            $keys = [...array_keys(get_object_vars($first)), ...array_keys(get_object_vars($second))];
            sort($keys, SORT_STRING);
            $merged = new stdClass;
            foreach ($keys as $key) {
                $merged->{$key} = property_exists($first, $key) && property_exists($second, $key)
                    ? self::merge($first->{$key}, $second->{$key})
                    : ($first->{$key} ?? $second->{$key});
            }

            return $merged;
        }

        // A scalar and a structure, or a list and an object: anything
        return 'mixed';
    }

    /**
     * Whether a value is a list: an array whose keys are `0` to `n`.
     *
     * @param  mixed  $value  The value.
     * @return bool True for a list.
     *
     * @phpstan-assert-if-true list<mixed> $value
     */
    private static function isList(mixed $value): bool
    {
        return \is_array($value) && array_is_list($value);
    }

    /**
     * An object's keys and values, or null when the value is not an object.
     *
     * @param  mixed  $value  The value.
     * @return ?array<array-key, mixed> The keys and values.
     */
    private static function properties(mixed $value): ?array
    {
        if ($value instanceof stdClass) {
            return get_object_vars($value);
        }

        return \is_array($value) && ! array_is_list($value) ? $value : null;
    }

    /**
     * A scalar's type as a snapshot records it.
     *
     * @param  mixed  $value  The value.
     * @return string `string`, `number`, `bool`, `null`, or the PHP type of anything else.
     */
    private static function scalarType(mixed $value): string
    {
        return \is_int($value) || \is_float($value) ? 'number' : get_debug_type($value);
    }

    /**
     * What a value is, for a message: its scalar type, `a list` or `an object`.
     *
     * @param  mixed  $value  The value.
     * @return string The description.
     */
    private static function describe(mixed $value): string
    {
        if (self::isList($value)) {
            return 'a list';
        }

        return self::properties($value) === null ? self::scalarType($value) : 'an object';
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
