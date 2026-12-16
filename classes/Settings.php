<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

final class Settings
{
    public static function usesLinkedCards(): bool
    {
        return self::get('mode') === 'linked';
    }

    public static function get(string $name): string
    {
        $value = config('logingrupa.customercards::'.$name);

        return is_string($value) ? trim($value) : '';
    }

    public static function file(string $name): ?string
    {
        $path = self::get($name);
        if ($path === '' || str_contains($path, '://')) {
            return null;
        }
        $file = realpath($path);
        if (! $file || ! is_file($file) || ! is_readable($file) || str_starts_with(strtolower($file), strtolower(base_path().DIRECTORY_SEPARATOR))) {
            return null;
        }

        return $file;
    }

    public static function read(string $name): string
    {
        $path = self::file($name);

        return $path ? (string) file_get_contents($path) : '';
    }
}
