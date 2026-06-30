<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\AuthService;
use App\Middleware\AuthMiddleware;

class UserController
{
    // POST /register
    public static function register(): void
    {
        $data = Request::body();

        $name     = trim($data['name']     ?? '');
        $email    = trim($data['email']    ?? '');
        $password = trim($data['password'] ?? '');

        if ($name === '' || $email === '' || $password === '') {
            Response::json(['success' => false, 'message' => 'All fields are required'], 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::json(['success' => false, 'message' => 'Invalid email address'], 400);
        }

        if (strlen($password) < 6) {
            Response::json(['success' => false, 'message' => 'Password must be at least 6 characters'], 400);
        }

        if (User::emailExists($email)) {
            Response::json(['success' => false, 'message' => 'Email already registered'], 409);
        }

        $created = User::create($name, $email, $password);

        if (!$created) {
            Response::json(['success' => false, 'message' => 'Registration failed'], 500);
        }

        $user  = User::findByEmail($email);
        $token = AuthService::generateToken($user);

        ActivityLog::log($user['id'], 'register', 'New account created');

        Response::json([
            'success' => true,
            'message' => 'Account created successfully',
            'token'   => $token,
            'user'    => [
                'id'    => $user['id'],
                'name'  => $user['name'],
                'email' => $user['email'],
                'role'  => $user['role'],
            ],
        ]);
    }

    // POST /login
    public static function login(): void
    {
        $data     = Request::body();
        $email    = trim($data['email']    ?? '');
        $password = trim($data['password'] ?? '');

        if ($email === '' || $password === '') {
            Response::json(['success' => false, 'message' => 'Email and password required'], 400);
        }

        $user = User::findByEmail($email);

        if (!$user || !password_verify($password, $user['password'])) {
            Response::json(['success' => false, 'message' => 'Invalid email or password'], 401);
        }

        $token = AuthService::generateToken($user);

        ActivityLog::log($user['id'], 'login', 'User logged in');

        Response::json([
            'success' => true,
            'token'   => $token,
            'user'    => [
                'id'            => $user['id'],
                'name'          => $user['name'],
                'email'         => $user['email'],
                'role'          => $user['role'],
                'avatar'        => $user['avatar'],
                'storage_used'  => $user['storage_used'],
                'storage_limit' => $user['storage_limit'],
            ],
        ]);
    }

    // GET /me
    public static function me(): void
    {
        $auth = AuthMiddleware::user();
        $user = User::findById($auth->id);

        if (!$user) {
            Response::json(['success' => false, 'message' => 'User not found'], 404);
        }

        Response::json(['success' => true, 'user' => $user]);
    }

    // POST /change-password
    public static function changePassword(): void
    {
        $auth = AuthMiddleware::user();
        $data = Request::body();

        $current = trim($data['current_password'] ?? '');
        $newPass  = trim($data['new_password']     ?? '');

        if ($current === '' || $newPass === '') {
            Response::json(['success' => false, 'message' => 'Both passwords required'], 400);
        }

        if (strlen($newPass) < 6) {
            Response::json(['success' => false, 'message' => 'New password must be at least 6 characters'], 400);
        }

        $user = User::findById($auth->id);
        $full = \App\Core\Database::connect()->prepare('SELECT password FROM users WHERE id = ?');
        $full->execute([$auth->id]);
        $row = $full->fetch();

        if (!$row || !password_verify($current, $row['password'])) {
            Response::json(['success' => false, 'message' => 'Current password is incorrect'], 401);
        }

        User::updatePassword($auth->id, $newPass);
        ActivityLog::log($auth->id, 'change_password', 'Password updated');

        Response::json(['success' => true, 'message' => 'Password updated successfully']);
    }

    // POST /upload-avatar
    public static function uploadAvatar(): void
    {
        $auth = AuthMiddleware::user();

        if (empty($_FILES['avatar'])) {
            Response::json(['success' => false, 'message' => 'No file uploaded'], 400);
        }

        $file  = $_FILES['avatar'];
        $allow = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        if (!in_array($file['type'], $allow, true)) {
            Response::json(['success' => false, 'message' => 'Invalid image type'], 400);
        }

        if ($file['size'] > 2 * 1024 * 1024) {
            Response::json(['success' => false, 'message' => 'Image too large (max 2MB)'], 400);
        }

        $ext   = pathinfo($file['name'], PATHINFO_EXTENSION);
        $name  = 'avatar_' . $auth->id . '_' . time() . '.' . $ext;
        $dir   = __DIR__ . '/../../public/assets/images/avatars/';

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
            Response::json(['success' => false, 'message' => 'Upload failed'], 500);
        }

        User::updateAvatar($auth->id, $name);

        Response::json([
            'success' => true,
            'avatar'  => $name,
            'message' => 'Avatar updated',
        ]);
    }

    // GET /activity
    public static function activity(): void
    {
        $auth = AuthMiddleware::user();
        $logs = \App\Models\ActivityLog::getByUserId($auth->id, 30);

        Response::json(['success' => true, 'logs' => $logs]);
    }
}
