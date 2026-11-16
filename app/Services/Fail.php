<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** One way to stop a business action with a 422 and a field-keyed message. */
class Fail
{
    public static function with(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => __($message)]);
    }

    public static function unless(bool $condition, string $key, string $message): void
    {
        if (! $condition) {
            static::with($key, $message);
        }
    }
}
