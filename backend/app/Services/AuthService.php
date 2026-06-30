<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;

class AuthService
{
    private static function secret(): string
    {
        return $_ENV['JWT_SECRET'] ?? 'fallback_secret_key_change_in_production';
    }

    private static function expiry(): int
    {
        return (int)($_ENV['JWT_EXPIRY'] ?? 86400);
    }

    public static function generateToken(array $user): string
    {
        $payload = [
            'iss'  => 'labsay-pdf',
            'sub'  => $user['id'],
            'id'   => $user['id'],
            'name' => $user['name'],
            'email'=> $user['email'],
            'role' => $user['role'],
            'iat'  => time(),
            'exp'  => time() + self::expiry(),
        ];

        return JWT::encode($payload, self::secret(), 'HS256');
    }

    public static function verifyToken(string $token): object
    {
        return JWT::decode($token, new Key(self::secret(), 'HS256'));
    }
}
