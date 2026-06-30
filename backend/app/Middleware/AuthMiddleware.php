<?php

namespace App\Middleware;

use App\Core\Response;
use App\Services\AuthService;

class AuthMiddleware
{
    public static function user(): object
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];

        // Manual header check if getallheaders is missing
        if (empty($headers)) {
            foreach ($_SERVER as $name => $value) {
                if (substr($name, 0, 5) == 'HTTP_') {
                    $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
                }
            }
        }

        $auth = $headers['Authorization']
            ?? $headers['authorization']
            ?? $_GET['token']
            ?? '';

        if (!str_starts_with($auth, 'Bearer ') && !empty($_GET['token'])) {
            $auth = 'Bearer ' . $_GET['token'];
        }

        if (!str_starts_with($auth, 'Bearer ')) {
            Response::json([
                'success' => false,
                'message' => 'Unauthorized – missing token',
            ], 401);
        }

        $token = substr($auth, 7);

        try {
            return AuthService::verifyToken($token);
        } catch (\Throwable $e) {
            Response::json([
                'success' => false,
                'message' => 'Invalid or expired token',
            ], 401);
        }
    }

    public static function admin(): object
    {
        $user = self::user();

        if ($user->role !== 'admin') {
            Response::json([
                'success' => false,
                'message' => 'Access denied – admin only',
            ], 403);
        }

        return $user;
    }
}
