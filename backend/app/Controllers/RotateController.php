<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\PdfService;

class RotateController
{
    private static function uploadDir(): string
    {
        $dir = __DIR__ . '/../../uploads/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function rotate(): void
    {
        $auth = AuthMiddleware::user();

        if (empty($_FILES['file'])) {
            Response::json(['success' => false, 'message' => 'No PDF file uploaded', 'debug' => ['_FILES' => $_FILES]], 400);
        }

        $file = $_FILES['file'];
        $degrees = (int)($_POST['degrees'] ?? 90);

        if (!in_array($degrees, [90, 180, 270], true)) {
            Response::json(['success' => false, 'message' => 'Invalid rotation angle.'], 400);
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'message' => 'Upload error', 'debug' => ['error_code' => $file['error']]], 400);
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            Response::json(['success' => false, 'message' => 'Only PDF files are allowed', 'debug' => ['extension' => $ext]], 400);
        }

        $dir = self::uploadDir();
        $sourcePdf = $dir . uniqid('rot_src_', true) . '.pdf';
        $outputPdf = $dir . uniqid('rot_out_', true) . '.pdf';

        if (!move_uploaded_file($file['tmp_name'], $sourcePdf)) {
            Response::json(['success' => false, 'message' => 'Failed to save uploaded file'], 500);
        }

        $gsPath = $_ENV['GHOSTSCRIPT_PATH'] ?? '';
        $gsPath = trim($gsPath, '"\'');

        if (empty($gsPath)) {
            $gsPath = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') ? 'gswin64c.exe' : 'gs';
        }

        $orientation = $degrees / 90;

        // Wrapped paths in quotes and escaped for safety
        $cmd = sprintf(
            '"%s" -dBATCH -dNOPAUSE -q ' .
            '-sDEVICE=pdfwrite ' .
            '-sOutputFile="%s" ' .
            '-dAutoRotatePages=/None ' .
            '-c "<</Orientation %d>> setpagedevice" ' .
            '-f "%s" 2>&1',

            $gsPath,
            $outputPdf,
            $orientation,
            $sourcePdf
        );

        $outputLines = [];
        $returnCode = -1;
        exec($cmd, $outputLines, $returnCode);

        $debugInfo = [
            'gs_path_env' => $_ENV['GHOSTSCRIPT_PATH'] ?? 'NOT_SET',
            'gs_path_used' => $gsPath,
            'command' => $cmd,
            'stdout_stderr' => implode("\n", $outputLines),
            'exit_code' => $returnCode,
            'source_exists' => file_exists($sourcePdf),
            'source_size' => file_exists($sourcePdf) ? filesize($sourcePdf) : 0,
            'output_exists' => file_exists($outputPdf),
            'output_size' => file_exists($outputPdf) ? filesize($outputPdf) : 0,
            'php_os' => PHP_OS,
            'user' => get_current_user()
        ];

        if ($returnCode !== 0 || !file_exists($outputPdf) || filesize($outputPdf) === 0) {
            @unlink($sourcePdf);
            @unlink($outputPdf);
            Response::json([
                'success' => false,
                'message' => 'Ghostscript rotation failed',
                'debug' => $debugInfo
            ], 500);
        }

        @unlink($sourcePdf);

        $size = filesize($outputPdf);
        $pages = PdfService::pageCount($outputPdf);

        $storedName = 'rot_' . uniqid() . '.pdf';
        $originalName = 'rotated_' . preg_replace('/\.pdf$/i', '', $file['name']) . '.pdf';

        if (!rename($outputPdf, $dir . $storedName)) {
            @unlink($outputPdf);
            Response::json(['success' => false, 'message' => 'Failed to finalize rotated file', 'debug' => $debugInfo], 500);
        }

        File::create($auth->id, $originalName, $storedName, 'rotate', $size, $pages);
        User::updateStorageUsed($auth->id, $size);
        ActivityLog::log($auth->id, 'rotate', "Rotated {$file['name']} by {$degrees}°");

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . rawurlencode($originalName) . '"');
        header('Content-Length: ' . $size);
        readfile($dir . $storedName);
        exit;
    }
}
