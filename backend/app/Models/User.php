<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class User
{
    public static function create(
        string $name,
        string $email,
        string $password
    ): bool {
        $db = Database::connect();

        $stmt = $db->prepare('
            INSERT INTO users (name, email, password)
            VALUES (?, ?, ?)
        ');

        return $stmt->execute([
            htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            strtolower(trim($email)),
            password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
        ]);
    }

    public static function findByEmail(string $email): ?array
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            SELECT * FROM users
            WHERE email = ? AND is_active = 1
            LIMIT 1
        ');
        $stmt->execute([strtolower(trim($email))]);
        return $stmt->fetch() ?: null;
    }

    public static function findById(int $id): ?array
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            SELECT id, name, email, role, avatar, storage_used, storage_limit, created_at
            FROM users
            WHERE id = ? AND is_active = 1
            LIMIT 1
        ');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function emailExists(string $email): bool
    {
        $db   = Database::connect();
        $stmt = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([strtolower(trim($email))]);
        return (bool)$stmt->fetch();
    }

    public static function updatePassword(int $id, string $password): bool
    {
        $db   = Database::connect();
        $stmt = $db->prepare('UPDATE users SET password = ? WHERE id = ?');
        return $stmt->execute([
            password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
            $id,
        ]);
    }

    public static function updateAvatar(int $id, string $avatar): bool
    {
        $db   = Database::connect();
        $stmt = $db->prepare('UPDATE users SET avatar = ? WHERE id = ?');
        return $stmt->execute([$avatar, $id]);
    }

    public static function updateStorageUsed(int $id, int $bytes): bool
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            UPDATE users
            SET storage_used = GREATEST(0, storage_used + ?)
            WHERE id = ?
        ');
        return $stmt->execute([$bytes, $id]);
    }

    public static function all(): array
    {
        $db   = Database::connect();
        $stmt = $db->query('
            SELECT id, name, email, role, storage_used, storage_limit, is_active, created_at
            FROM users
            ORDER BY id DESC
        ');
        return $stmt->fetchAll();
    }

    public static function delete(int $id): bool
    {
        $db   = Database::connect();
        $stmt = $db->prepare('UPDATE users SET is_active = 0 WHERE id = ?');
        return $stmt->execute([$id]);
    }

    public static function stats(): array
    {
        $db  = Database::connect();
        $row = $db->query('
            SELECT
                COUNT(*) AS total_users,
                SUM(CASE WHEN role = "admin" THEN 1 ELSE 0 END) AS admin_count,
                SUM(storage_used) AS total_storage
            FROM users
            WHERE is_active = 1
        ')->fetch();
        return $row ?: [];
    }
}
