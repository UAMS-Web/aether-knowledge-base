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

if (! function_exists('mustBe')) {
    /**
     * Narrow a value to a class, failing by name when it is not an instance of it.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class  The class the value must be an instance of.
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, named for the failure message.
     * @return T The value, typed as the class.
     *
     * @throws RuntimeException When the value is not an instance of the class.
     */
    function mustBe(string $class, mixed $value, string $subject): object
    {
        // Refuse anything that is not an instance, naming the subject and the type found
        if (! $value instanceof $class) {
            throw new RuntimeException(sprintf('Expected %s to be %s, got %s.', $subject, $class, get_debug_type($value)));
        }

        return $value;
    }
}

if (! function_exists('mustBeString')) {
    /**
     * Narrow a value to a string, failing by name when it is not one.
     *
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, named for the failure message.
     * @return string The value, typed as a string.
     *
     * @throws RuntimeException When the value is not a string.
     */
    function mustBeString(mixed $value, string $subject): string
    {
        // Refuse anything but a string, naming the subject and the type found
        if (! is_string($value)) {
            throw new RuntimeException(sprintf('Expected %s to be a string, got %s.', $subject, get_debug_type($value)));
        }

        return $value;
    }
}

if (! function_exists('mustBeStringKeyed')) {
    /**
     * Narrow a value to an array with string keys, failing by name when it is not one.
     *
     * @param  mixed  $value  The value to narrow.
     * @param  string  $subject  What the value is, named for the failure message.
     * @return array<string, mixed> The value, typed as a string-keyed array.
     *
     * @throws RuntimeException When the value is not an array, or has a key that is not a string.
     */
    function mustBeStringKeyed(mixed $value, string $subject): array
    {
        // Refuse anything but an array
        if (! is_array($value)) {
            throw new RuntimeException(sprintf('Expected %s to be an array, got %s.', $subject, get_debug_type($value)));
        }

        // Refuse a key that is not a string
        foreach (array_keys($value) as $key) {
            if (! is_string($key)) {
                throw new RuntimeException(sprintf('Expected %s to have string keys, found %s.', $subject, get_debug_type($key)));
            }
        }

        /** @var array<string, mixed> $value */
        return $value;
    }
}
