<?php

declare(strict_types=1);

if (! function_exists('mustBeArray')) {
    /**
     * Narrow a value to an array, failing by name when it is not one.
     *
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, named for the failure message.
     * @return array<mixed> The value, typed as an array.
     *
     * @throws RuntimeException When the value is not an array.
     */
    function mustBeArray(mixed $value, string $subject): array
    {
        // Refuse anything but an array, naming the subject and the type found
        if (! is_array($value)) {
            throw new RuntimeException(sprintf('Expected %s to be an array, got %s.', $subject, get_debug_type($value)));
        }

        return $value;
    }
}

if (! function_exists('throwableFrom')) {
    /**
     * Run a callback once and return what it threw, or null when it threw nothing.
     *
     * @param  callable  $callback  The subject, run exactly once so a Mockery call-count expectation holds.
     */
    function throwableFrom(callable $callback): ?Throwable
    {
        // Run the subject once and hand back whatever it threw
        try {
            $callback();
        } catch (Throwable $throwable) {
            return $throwable;
        }

        return null;
    }
}
