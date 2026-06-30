<?php

declare(strict_types=1);

ob_start();

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($autoload)) {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Composer dependencies not installed. Please run "composer install" in the backend directory.'
    ]);
    exit;
}
require_once $autoload;

// Global Error Handler for JSON responses
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return false;
    App\Core\Response::json([
        'success' => false,
        'message' => "PHP Error ($errno): $errstr in $errfile on line $errline"
    ], 500);
});

set_exception_handler(function($e) {
    App\Core\Response::json([
        'success' => false,
        'message' => "PHP Exception: " . $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ], 500);
});

use App\Core\Env;
use App\Core\Router;
use App\Core\Response;
use App\Controllers\UserController;
use App\Controllers\FileController;
use App\Controllers\MergeController;
use App\Controllers\SplitController;
use App\Controllers\RotateController;
use App\Controllers\JpgToPdfController;
use App\Controllers\PdfToJpgController;
use App\Controllers\WatermarkController;
use App\Controllers\ProtectController;
use App\Controllers\AdminController;
use App\Controllers\CompressController;

Env::load(__DIR__ . '/../.env');

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// CORS
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Access-Control-Allow-Credentials: true');
} else {
    header("Access-Control-Allow-Origin: *");
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$router = new Router();

// ── Auth ──────────────────────────────────────────────────────────────────────
$router->post('/register',        [UserController::class, 'register']);
$router->post('/login',           [UserController::class, 'login']);
$router->get('/me',               [UserController::class, 'me']);
$router->post('/change-password', [UserController::class, 'changePassword']);
$router->post('/upload-avatar',   [UserController::class, 'uploadAvatar']);
$router->get('/activity',         [UserController::class, 'activity']);

// ── Files ──────────────────────────────────────────────────────────────────────
$router->post('/upload',    [FileController::class, 'upload']);
$router->get('/files',      [FileController::class, 'list']);
$router->get('/delete',     [FileController::class, 'delete']);
$router->delete('/delete',  [FileController::class, 'delete']);
$router->get('/download',   [FileController::class, 'download']);
$router->post('/rename',    [FileController::class, 'rename']);
$router->post('/duplicate', [FileController::class, 'duplicate']);

// ── PDF Tools ──────────────────────────────────────────────────────────────────
$router->post('/merge',      [MergeController::class,   'merge']);
$router->post('/split',      [SplitController::class,   'split']);
$router->get('/page-count',  [SplitController::class,   'pageCount']);
$router->post('/rotate',     [RotateController::class,  'rotate']);
$router->post('/compress',   [CompressController::class,'compress']);
$router->post('/jpg-to-pdf', [JpgToPdfController::class,'convert']);
$router->post('/pdf-to-jpg', [PdfToJpgController::class,'convert']);
$router->post('/watermark',  [WatermarkController::class,'watermark']);
$router->post('/protect',    [ProtectController::class, 'protect']);
$router->post('/unlock',     [ProtectController::class, 'unlock']);

// ── Admin ──────────────────────────────────────────────────────────────────────
$router->get('/admin/stats',       [AdminController::class, 'stats']);
$router->get('/admin/users',       [AdminController::class, 'users']);
$router->get('/admin/files',       [AdminController::class, 'files']);
$router->get('/admin/logs',        [AdminController::class, 'logs']);
$router->get('/admin/settings',    [AdminController::class, 'getSettings']);
$router->post('/admin/settings',   [AdminController::class, 'updateSettings']);
$router->get('/admin/delete-user', [AdminController::class, 'deleteUser']);
$router->delete('/admin/users',    [AdminController::class, 'deleteUser']);
$router->get('/admin/delete-file', [AdminController::class, 'deleteFile']);
$router->delete('/admin/files',    [AdminController::class, 'deleteFile']);

// ── Health ──────────────────────────────────────────────────────────────────────
$router->get('/', function () {
    Response::json([
        'success' => true,
        'app'     => 'LABSAY PDF 2.0',
        'version' => '2.0.0',
        'status'  => 'running',
    ]);
});

$router->dispatch();
