<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class Setting
{
    public static function get(string $key, $default = null)
    {
        $db = Database::connect();
        $stmt = $db->prepare('SELECT value FROM settings WHERE `key` = ? LIMIT 1');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        return $row ? $row['value'] : $default;
    }

    public static function set(string $key, string $value): bool
    {
        $db = Database::connect();
        $stmt = $db->prepare('
            INSERT INTO settings (`key`, `value`)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ');
        return $stmt->execute([$key, $value]);
    }

    public static function all(): array
    {
        $db = Database::connect();
        $stmt = $db->query('SELECT * FROM settings');
        return $stmt->fetchAll();
    }
}
