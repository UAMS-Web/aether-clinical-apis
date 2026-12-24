<?php

declare(strict_types=1);

/**
 * Narrowing helpers for values a test reads from a response, which fail the
 * test with the subject named rather than letting a wrong type pass through.
 */
if (! function_exists('mustBeString')) {
    /**
     * The value, when it is a string.
     *
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, for the failure message.
     * @return string The value.
     *
     * @throws RuntimeException When the value is not a string.
     */
    function mustBeString(mixed $value, string $subject): string
    {
        if (! is_string($value)) {
            throw new RuntimeException(sprintf('Expected %s to be a string, got %s.', $subject, get_debug_type($value)));
        }

        return $value;
    }
}

if (! function_exists('mustBeArray')) {
    /**
     * The value, when it is an array.
     *
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, for the failure message.
     * @return array<array-key, mixed> The value.
     *
     * @throws RuntimeException When the value is not an array.
     */
    function mustBeArray(mixed $value, string $subject): array
    {
        if (! is_array($value)) {
            throw new RuntimeException(sprintf('Expected %s to be an array, got %s.', $subject, get_debug_type($value)));
        }

        return $value;
    }
}
