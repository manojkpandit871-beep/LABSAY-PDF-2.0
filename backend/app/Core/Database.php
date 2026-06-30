<?php

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $pdo = null;

    public static function connect(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $host    = $_ENV['MYSQL_HOST']     ?? 'localhost';
        $db      = $_ENV['MYSQL_DATABASE'] ?? 'labsay_pdf';
        $user    = $_ENV['MYSQL_USER']     ?? 'root';
        $pass    = $_ENV['MYSQL_PASSWORD'] ?? '';

        try {
            self::$pdo = new PDO(
                "mysql:host={$host};dbname={$db};charset=utf8mb4",
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            Response::json([
                'success' => false,
                'message' => 'Database connection failed',
            ], 500);
            exit;
        }

        return self::$pdo;
    }
}
