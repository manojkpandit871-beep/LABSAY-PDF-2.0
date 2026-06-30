<?php

namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\PdfService;

class CompressController
{
    private static function uploadDir(): string
    {
        $dir = __DIR__ . '/../../uploads/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private static function getGsPath(): string
    {
        $env = $_ENV['GHOSTSCRIPT_PATH'] ?? getenv('GHOSTSCRIPT_PATH');

        if (!empty($env) && file_exists($env)) {
            return $env;
        }

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            return 'gswin64c';
        }

        return trim(shell_exec('which gs 2>/dev/null') ?: 'gs');
    }

    // POST /compress
    public static function compress(): void
    {
        $auth = AuthMiddleware::user();

        if (empty($_FILES['file'])) {
            Response::json(['success' => false, 'message' => 'No PDF file uploaded'], 400);
        }

        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'message' => 'Upload error'], 400);
        }

        $level = $_POST['level'] ?? 'medium'; // low, medium, high
        $gsLevel = '/ebook';
        if ($level === 'low') $gsLevel = '/screen';
        if ($level === 'high') $gsLevel = '/printer';

        $dir     = self::uploadDir();
        $tmp     = $dir . uniqid('comp_src_', true) . '.pdf';
        $outPath = $dir . uniqid('comp_out_', true) . '.pdf';

        move_uploaded_file($file['tmp_name'], $tmp);

        $gs = self::getGsPath();
        $cmd = sprintf(
            '%s -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dPDFSETTINGS=%s -dNOPAUSE -dQUIET -dBATCH -sOutputFile=%s %s 2>&1',
            escapeshellarg($gs),
            escapeshellarg($gsLevel),
            escapeshellarg($outPath),
            escapeshellarg($tmp)
        );

        exec($cmd, $output, $returnCode);
        @unlink($tmp);

        if ($returnCode !== 0 || !file_exists($outPath)) {
            Response::json(['success' => false, 'message' => 'Compression failed. Ensure Ghostscript is installed.'], 500);
        }

        $storedName   = 'compressed_' . uniqid() . '.pdf';
        $originalName = 'compressed_' . preg_replace('/\.pdf$/i', '', $file['name']) . '.pdf';
        rename($outPath, $dir . $storedName);

        $size  = filesize($dir . $storedName);
        $pages = PdfService::pageCount($dir . $storedName);

        File::create($auth->id, $originalName, $storedName, 'compress', $size, $pages);
        User::updateStorageUsed($auth->id, $size);
        ActivityLog::log($auth->id, 'compress', "Compressed PDF: {$file['name']} (Level: {$level})");

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . rawurlencode($originalName) . '"');
        header('Content-Length: ' . $size);
        readfile($dir . $storedName);
        exit;
    }
}
