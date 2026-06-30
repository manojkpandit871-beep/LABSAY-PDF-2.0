<?php

namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\ActivityLog;
use App\Services\PdfService;
use ZipArchive;

class PdfToJpgController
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

    // POST /pdf-to-jpg
    public static function convert(): void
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
            Response::json(['success' => false, 'message' => 'Only PDF files allowed'], 400);
        }

        $dpi    = in_array((int)($_POST['dpi'] ?? 150), [72, 150, 300, 600], true) ? (int)$_POST['dpi'] : 150;
        $format = ($_POST['format'] ?? 'jpg') === 'png' ? 'png' : 'jpg';

        $dir     = self::uploadDir();
        $tmpPdf  = $dir . uniqid('p2j_src_', true) . '.pdf';

        move_uploaded_file($file['tmp_name'], $tmpPdf);

        $totalPages = PdfService::pageCount($tmpPdf);

        if ($totalPages === 0) {
            @unlink($tmpPdf);
            Response::json(['success' => false, 'message' => 'Could not read PDF pages'], 400);
        }

        $tmpDir = self::tempDir() . uniqid('p2j_', true) . '/';
        mkdir($tmpDir, 0755, true);

        // Try Ghostscript
        $device = ($format === 'png') ? 'pngalpha' : 'jpeg';
        $outPattern = $tmpDir . 'page_%04d.' . $format;

        $gsPath = "C:\\Program Files\\gs\\gs10.07.1\\bin\\gswin64c.exe";
        if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
            $gsPath = trim(shell_exec('which gs 2>/dev/null') ?: 'gs');
        }

        if (!$gsPath) {
            @unlink($tmpPdf);
            @rmdir($tmpDir);
            Response::json([
                'success' => false,
                'message' => 'PDF to image conversion requires Ghostscript (gs) installed on the server.',
            ], 501);
        }

        $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

        $cmd = sprintf(
            '"%s" -dBATCH -dNOPAUSE -dSAFER -sDEVICE=%s -r%d -sOutputFile="%s" "%s"',
            $gsPath,
            $device,
            $dpi,
            $outPattern,
            $tmpPdf
        );

        if ($isWindows) {
            $cmd .= " 2>&1";
        } else {
            $cmd .= " 2>/dev/null";
        }

        exec($cmd, $out, $ret);

        if ($ret !== 0) {
            Response::json([
                "success" => false,
                "message" => "Ghostscript conversion failed",
                "command" => $cmd,
                "output" => implode("\n", $out)
            ], 500);
        }
        @unlink($tmpPdf);

        if ($ret !== 0) {
            @rmdir($tmpDir);
            Response::json(['success' => false, 'message' => 'Ghostscript conversion failed'], 500);
        }

        $images = glob($tmpDir . '*.' . $format);

        if (empty($images)) {
            @rmdir($tmpDir);
            Response::json(['success' => false, 'message' => 'No images generated'], 500);
        }

        // Bundle into ZIP
        $zipPath = $dir . 'pdf_pages_' . date('Ymd_His') . '.zip';
        $zip     = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE);

        foreach ($images as $img) {
            $zip->addFile($img, basename($img));
        }

        $zip->close();

        // Clean up
        foreach ($images as $img) {
            @unlink($img);
        }
        @rmdir($tmpDir);

        ActivityLog::log($auth->id, 'pdf_to_jpg', "Converted {$file['name']} to {$totalPages} {$format} images");

        $zipSize = filesize($zipPath);

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="pdf_pages.' . $format . '.zip"');
        header('Content-Length: ' . $zipSize);
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }
}
