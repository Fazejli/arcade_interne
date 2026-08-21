<?php

declare(strict_types=1);

namespace App\Support;

// Lit les variables d'environnement, et pour toute clé XXX dont la variable
// XXX_FILE est définie (secrets Docker montés sous /run/secrets), lit plutôt
// le contenu de ce fichier.
class Config
{
    /** @var array<string, string|null> */
    private static array $cache = [];

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        $filePath = self::env($key . '_FILE');
        if ($filePath !== null && is_readable($filePath)) {
            return self::$cache[$key] = trim((string) file_get_contents($filePath));
        }

        return self::$cache[$key] = self::env($key) ?? $default;
    }

    private static function env(string $key): ?string
    {
        $value = $_ENV[$key] ?? getenv($key);

        return $value === false || $value === null ? null : (string) $value;
    }
}
