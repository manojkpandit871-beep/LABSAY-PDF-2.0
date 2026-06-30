<?php

namespace App\Models;

use App\Core\Database;
use App\Core\Request;

class ActivityLog
{
    public static function log(
        int    $userId,
        string $action,
        string $detail = ''
    ): void {
        try {
            $db   = Database::connect();
            $stmt = $db->prepare('
                INSERT INTO activity_logs (user_id, action, detail, ip_address)
                VALUES (?, ?, ?, ?)
            ');
            $stmt->execute([$userId, $action, $detail, Request::ip()]);
        } catch (\Throwable) {
            // Non-critical — never throw
        }
    }

    public static function getByUserId(int $userId, int $limit = 20): array
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            SELECT * FROM activity_logs
            WHERE user_id = ?
            ORDER BY id DESC
            LIMIT ?
        ');
        $stmt->bindValue(1, $userId, \PDO::PARAM_INT);
        $stmt->bindValue(2, $limit,  \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function all(int $limit = 50): array
    {
        $db   = Database::connect();
        $stmt = $db->prepare('
            SELECT a.*, u.name AS user_name
            FROM activity_logs a
            JOIN users u ON u.id = a.user_id
            ORDER BY a.id DESC
            LIMIT ?
        ');
        $stmt->bindValue(1, $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
