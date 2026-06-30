<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class File
{
    public static function create(
        int    $userId,
        string $originalName,
        string $storedName,
        string $toolUsed  = 'upload',
        int    $fileSize  = 0,
        int    $pageCount = 0
    ): bool {
        $db = Database::connect();

        $stmt = $db->prepare('
            INSERT INTO files
                (user_id, original_name, stored_name, tool_used, file_size, page_count)
            VALUES
                (?, ?, ?, ?, ?, ?)
        ');

        return $stmt->execute([
            $userId,
            $originalName,
            $storedName,
            $toolUsed,
            $fileSize,
            $pageCount,
        ]);
    }

    public static function getByUserId(int $userId): array
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            SELECT *
            FROM files
            WHERE user_id = ? AND is_deleted = 0
            ORDER BY id DESC
        ');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function findById(int $id): ?array
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            SELECT * FROM files
            WHERE id = ? AND is_deleted = 0
            LIMIT 1
        ');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function delete(int $id): bool
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            UPDATE files SET is_deleted = 1, updated_at = NOW()
            WHERE id = ?
        ');
        return $stmt->execute([$id]);
    }

    public static function updateName(int $id, string $newName): bool
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            UPDATE files SET original_name = ?, updated_at = NOW()
            WHERE id = ?
        ');
        return $stmt->execute([$newName, $id]);
    }

    public static function all(): array
    {
        $db   = Database::connect();
        $stmt = $db->query('
            SELECT f.*, u.name AS user_name, u.email AS user_email
            FROM files f
            JOIN users u ON u.id = f.user_id
            WHERE f.is_deleted = 0
            ORDER BY f.id DESC
        ');
        return $stmt->fetchAll();
    }

    public static function stats(): array
    {
        $db  = Database::connect();
        $row = $db->query('
            SELECT
                COUNT(*) AS total_files,
                SUM(file_size) AS total_size,
                SUM(CASE WHEN tool_used = "upload" THEN 1 ELSE 0 END) AS uploads,
                SUM(CASE WHEN tool_used = "merge"  THEN 1 ELSE 0 END) AS merges,
                SUM(CASE WHEN tool_used = "split"  THEN 1 ELSE 0 END) AS splits
            FROM files
            WHERE is_deleted = 0
        ')->fetch();
        return $row ?: [];
    }
}
