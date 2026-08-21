<?php

declare(strict_types=1);

namespace App\Support;

use PDO;

// Connexion PDO unique vers MariaDB (pas d'ORM — requêtes préparées directes).
class Database
{
    private static ?PDO $instance = null;

    public static function connection(): PDO
    {
        if (self::$instance === null) {
            $host = Config::get('DB_HOST', 'mariadb');
            $name = Config::get('DB_NAME', 'outil_interne');
            $user = Config::get('DB_USER', 'outil_interne');
            $password = Config::get('DB_PASSWORD', '');

            self::$instance = new PDO(
                "mysql:host={$host};dbname={$name};charset=utf8mb4",
                $user,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        }

        return self::$instance;
    }
}
