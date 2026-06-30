<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\PdfService;

class FileController
{
    private static function uploadDir(): string
    {
        $dir = __DIR__ . '/../../uploads/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private static function sanitizeFilename(string $name): string
    {
        $name = preg_replace('/[^\w\s.\-]/', '', $name);
        return trim($name) ?: 'file';
    }

    // POST /upload
    public static function upload(): void
    {
        $auth = AuthMiddleware::user();

        if (empty($_FILES['file'])) {
            Response::json(['success' => false, 'message' => 'No file uploaded'], 400);
        }

        $file = $_FILES['file'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'message' => 'Upload error code: ' . $file['error']], 400);
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($ext !== 'pdf') {
            Response::json(['success' => false, 'message' => 'Only PDF files are allowed'], 400);
        }

        // Verify magic bytes
        $fh      = fopen($file['tmp_name'], 'rb');
        $magic   = fread($fh, 4);
        fclose($fh);

        if ($magic !== '%PDF') {
            Response::json(['success' => false, 'message' => 'File is not a valid PDF'], 400);
        }

        $user = User::findById($auth->id);

        if ($user && ($user['storage_used'] + $file['size']) > $user['storage_limit']) {
            Response::json(['success' => false, 'message' => 'Storage limit reached'], 400);
        }

        $dir        = self::uploadDir();
        $original   = self::sanitizeFilename($file['name']);
        $stored     = uniqid('pdf_', true) . '.pdf';
        $target     = $dir . $stored;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            Response::json(['success' => false, 'message' => 'Failed to save file'], 500);
        }

        $pages = PdfService::pageCount($target);

        File::create($auth->id, $original, $stored, 'upload', $file['size'], $pages);
        User::updateStorageUsed($auth->id, $file['size']);
        ActivityLog::log($auth->id, 'upload', "Uploaded: {$original}");

        Response::json([
            'success' => true,
            'message' => 'File uploaded successfully',
            'file'    => [
                'original_name' => $original,
                'stored_name'   => $stored,
                'file_size'     => $file['size'],
                'page_count'    => $pages,
            ],
        ]);
    }

    // GET /files
    public static function list(): void
    {
        $auth  = AuthMiddleware::user();
        $files = File::getByUserId($auth->id);

        Response::json(['success' => true, 'files' => $files]);
    }

    // DELETE /delete?id=X  (also accepts GET for backwards compat)
    public static function delete(): void
    {
        $auth = AuthMiddleware::user();
        $id   = (int)(Request::get('id', 0));

        if ($id <= 0) {
            $data = Request::body();
            $id   = (int)($data['id'] ?? 0);
        }

        $file = File::findById($id);

        if (!$file) {
            Response::json(['success' => false, 'message' => 'File not found'], 404);
        }

        if ((int)$file['user_id'] !== (int)$auth->id && $auth->role !== 'admin') {
            Response::json(['success' => false, 'message' => 'Access denied'], 403);
        }

        $path = self::uploadDir() . $file['stored_name'];

        if (file_exists($path)) {
            unlink($path);
        }

        File::delete($id);
        User::updateStorageUsed((int)$file['user_id'], -(int)$file['file_size']);
        ActivityLog::log($auth->id, 'delete', "Deleted: {$file['original_name']}");

        Response::json(['success' => true, 'message' => 'File deleted']);
    }

    // GET /download?id=X
    public static function download(): void
    {
        $auth = AuthMiddleware::user();
        $idStr = Request::get('id', '0');

        if ($idStr === 'latest') {
            $db = \App\Core\Database::connect();
            $stmt = $db->prepare('SELECT * FROM files WHERE user_id = ? AND is_deleted = 0 ORDER BY id DESC LIMIT 1');
            $stmt->execute([$auth->id]);
            $file = $stmt->fetch() ?: null;
        } else {
            $id = (int)$idStr;
            $file = File::findById($id);
        }

        if (!$file) {
            Response::json(['success' => false, 'message' => 'File not found'], 404);
        }

        if ((int)$file['user_id'] !== (int)$auth->id && $auth->role !== 'admin') {
            Response::json(['success' => false, 'message' => 'Access denied'], 403);
        }

        $path = self::uploadDir() . $file['stored_name'];

        if (!file_exists($path)) {
            Response::json(['success' => false, 'message' => 'Physical file missing'], 404);
        }

        ActivityLog::log($auth->id, 'download', "Downloaded: {$file['original_name']}");

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . rawurlencode($file['original_name']) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private');

        readfile($path);
        exit;
    }

    // POST /rename
    public static function rename(): void
    {
        $auth = AuthMiddleware::user();
        $data = Request::body();

        $id      = (int)($data['id']   ?? 0);
        $newName = trim($data['name']  ?? '');

        if ($newName === '') {
            Response::json(['success' => false, 'message' => 'New name is required'], 400);
        }

        $newName = self::sanitizeFilename($newName);

        if (!str_ends_with(strtolower($newName), '.pdf')) {
            $newName .= '.pdf';
        }

        $file = File::findById($id);

        if (!$file) {
            Response::json(['success' => false, 'message' => 'File not found'], 404);
        }

        if ((int)$file['user_id'] !== (int)$auth->id) {
            Response::json(['success' => false, 'message' => 'Access denied'], 403);
        }

        File::updateName($id, $newName);
        ActivityLog::log($auth->id, 'rename', "Renamed to: {$newName}");

        Response::json(['success' => true, 'message' => 'File renamed', 'name' => $newName]);
    }

    // POST /duplicate
    public static function duplicate(): void
    {
        $auth = AuthMiddleware::user();
        $data = Request::body();
        $id   = (int)($data['id'] ?? 0);

        $file = File::findById($id);

        if (!$file) {
            Response::json(['success' => false, 'message' => 'File not found'], 404);
        }

        if ((int)$file['user_id'] !== (int)$auth->id) {
            Response::json(['success' => false, 'message' => 'Access denied'], 403);
        }

        $dir    = self::uploadDir();
        $src    = $dir . $file['stored_name'];

        if (!file_exists($src)) {
            Response::json(['success' => false, 'message' => 'Physical file missing'], 404);
        }

        $newStored   = uniqid('pdf_', true) . '.pdf';
        $newOriginal = 'Copy of ' . $file['original_name'];

        copy($src, $dir . $newStored);

        File::create($auth->id, $newOriginal, $newStored, $file['tool_used'], $file['file_size'], $file['page_count']);
        User::updateStorageUsed($auth->id, (int)$file['file_size']);
        ActivityLog::log($auth->id, 'duplicate', "Duplicated: {$file['original_name']}");

        Response::json(['success' => true, 'message' => 'File duplicated']);
    }
}
