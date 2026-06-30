<?php

namespace App\Core;

class Response
{
    public static function json(array $data, int $status = 200): never
    {
        // Clear any previous output (warnings, etc.)
        if (ob_get_length()) {
            ob_clean();
        }

        http_response_code($status);

        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            echo json_encode([
                'success' => false,
                'message' => 'JSON Encoding Error: ' . json_last_error_msg()
            ]);
        } else {
            echo $json;
        }

        exit;
    }
}
