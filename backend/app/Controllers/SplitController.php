<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\PdfService;
use ZipArchive;

class SplitController
{
    private static function uploadDir(): string
    {
        $dir = __DIR__ . '/../../uploads/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private static function tempDir(): string
    {
        $dir = __DIR__ . '/../../temp/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    // POST /split
    public static function split(): void
    {
        $auth = AuthMiddleware::user();

        if (empty($_FILES['file'])) {
            Response::json(['success' => false, 'message' => 'No PDF file uploaded'], 400);
        }

        $file = $_FILES['file'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'message' => 'Upload error'], 400);
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($ext !== 'pdf') {
            Response::json(['success' => false, 'message' => 'Only PDF files are allowed'], 400);
        }

        $fh    = fopen($file['tmp_name'], 'rb');
        $magic = fread($fh, 4);
        fclose($fh);

        if ($magic !== '%PDF') {
            Response::json(['success' => false, 'message' => 'Invalid PDF file'], 400);
        }

        // Save uploaded file temporarily
        $tmp     = self::uploadDir() . uniqid('split_src_', true) . '.pdf';
        move_uploaded_file($file['tmp_name'], $tmp);

        $totalPages = PdfService::pageCount($tmp);

        if ($totalPages === 0) {
            @unlink($tmp);
            Response::json(['success' => false, 'message' => 'Could not read PDF pages'], 400);
        }

        // Parse ranges from POST
        $rangesRaw = json_decode($_POST['ranges'] ?? '[]', true);

        if (empty($rangesRaw)) {
            // Default: split every page
            $rangesRaw = [];
            for ($p = 1; $p <= $totalPages; $p++) {
                $rangesRaw[] = ['from' => $p, 'to' => $p];
            }
        }

        $tmpDir  = self::tempDir() . uniqid('split_', true) . '/';
        mkdir($tmpDir, 0755, true);

        $parts = PdfService::split($tmp, $tmpDir, $rangesRaw);
        @unlink($tmp);

        if (empty($parts)) {
            Response::json(['success' => false, 'message' => 'Split failed'], 500);
        }

        // Package into ZIP
        $zipName = 'split_' . date('Ymd_His') . '.zip';
        $zipPath = self::uploadDir() . $zipName;

        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);

        foreach ($parts as $i => $part) {
            $zip->addFile($part, 'part_' . ($i + 1) . '.pdf');
        }

        $zip->close();

        // Clean temp parts
        foreach ($parts as $part) {
            @unlink($part);
        }
        @rmdir($tmpDir);

        $zipSize = filesize($zipPath);

        ActivityLog::log($auth->id, 'split', "Split PDF into " . count($parts) . " parts");

        // Stream ZIP
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zipName . '"');
        header('Content-Length: ' . $zipSize);
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }

    // GET /page-count?file=...
    public static function pageCount(): void
    {
        $auth     = AuthMiddleware::user();
        $fileId   = (int)Request::get('id', 0);

        $record = File::findById($fileId);

        if (!$record || (int)$record['user_id'] !== (int)$auth->id) {
            Response::json(['success' => false, 'message' => 'File not found'], 404);
        }

        $path  = self::uploadDir() . $record['stored_name'];
        $pages = PdfService::pageCount($path);

        Response::json(['success' => true, 'pages' => $pages]);
    }
}
