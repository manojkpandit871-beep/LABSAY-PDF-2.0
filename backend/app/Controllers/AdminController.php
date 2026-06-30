<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\ActivityLog;
use App\Models\Setting;

class AdminController
{
    // GET /admin/stats
    public static function stats(): void
    {
        AuthMiddleware::admin();

        $userStats = User::stats();
        $fileStats = File::stats();

        Response::json([
            'success' => true,
            'stats'   => [
                'users'         => $userStats,
                'files'         => $fileStats,
            ],
        ]);
    }

    // GET /admin/users
    public static function users(): void
    {
        AuthMiddleware::admin();

        $users = User::all();

        Response::json(['success' => true, 'users' => $users]);
    }

    // GET /admin/files
    public static function files(): void
    {
        AuthMiddleware::admin();

        $files = File::all();

        Response::json(['success' => true, 'files' => $files]);
    }

    // DELETE /admin/users?id=X
    public static function deleteUser(): void
    {
        AuthMiddleware::admin();

        $id = (int)Request::get('id', 0);

        if ($id <= 0) {
            Response::json(['success' => false, 'message' => 'Invalid user id'], 400);
        }

        User::delete($id);

        Response::json(['success' => true, 'message' => 'User deactivated']);
    }

    // DELETE /admin/files?id=X
    public static function deleteFile(): void
    {
        $auth = AuthMiddleware::admin();

        $id   = (int)Request::get('id', 0);
        $file = File::findById($id);

        if (!$file) {
            Response::json(['success' => false, 'message' => 'File not found'], 404);
        }

        $dir  = __DIR__ . '/../../uploads/';
        $path = $dir . $file['stored_name'];

        if (file_exists($path)) {
            unlink($path);
        }

        File::delete($id);
        User::updateStorageUsed((int)$file['user_id'], -(int)$file['file_size']);
        ActivityLog::log($auth->id, 'admin_delete_file', "Admin deleted file id {$id} belonging to user {$file['user_id']}");

        Response::json(['success' => true, 'message' => 'File deleted']);
    }

    // GET /admin/logs
    public static function logs(): void
    {
        AuthMiddleware::admin();

        $logs = ActivityLog::all(100);

        Response::json(['success' => true, 'logs' => $logs]);
    }

    // GET /admin/settings
    public static function getSettings(): void
    {
        AuthMiddleware::admin();
        $settings = Setting::all();
        Response::json(['success' => true, 'settings' => $settings]);
    }

    // POST /admin/settings
    public static function updateSettings(): void
    {
        AuthMiddleware::admin();
        $data = Request::body();

        foreach ($data as $key => $value) {
            Setting::set($key, (string)$value);
        }

        Response::json(['success' => true, 'message' => 'Settings updated']);
    }
}
