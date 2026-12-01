<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class Environment
{
    public static function get(string $name, string $default): string
    {
        $value = getenv($name);
        return $value !== false ? $value : (string) ($_ENV[$name] ?? $default);
    }

    public static function integer(string $name, int $default, int $min, int $max): int
    {
        $value = filter_var(self::get($name, (string) $default), FILTER_VALIDATE_INT);
        if ($value === false || $value < $min || $value > $max) {
            throw new RuntimeException("Invalid integer configuration: {$name}");
        }
        return $value;
    }
}
