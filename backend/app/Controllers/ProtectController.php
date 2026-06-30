<?php

namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\PdfService;

class ProtectController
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
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') return 'gs';
        return trim(shell_exec('which gs 2>/dev/null') ?: 'gs');
    }

    // POST /protect
    public static function protect(): void
    {
        $auth = AuthMiddleware::user();

        if (empty($_FILES['file'])) {
            Response::json(['success' => false, 'message' => 'No PDF file uploaded'], 400);
        }

        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'message' => 'Upload error'], 400);
        }

        $userPwd  = trim($_POST['userPwd']  ?? '');
        $ownerPwd = trim($_POST['ownerPwd'] ?? $userPwd);

        if (empty($userPwd)) {
            Response::json(['success' => false, 'message' => 'User password is required'], 400);
        }

        // Calculate permissions bitmask
        // PDF standard (V1.4+):
        // 4 (bit 3): print, 8 (bit 4): modify, 16 (bit 5): copy, 32 (bit 6): notes/forms
        $perms = 65532; // Allow everything base (bits 3-12 set)

        $allowPrint  = ($_POST['permPrint']  ?? '1') === '1';
        $allowCopy   = ($_POST['permCopy']   ?? '1') === '1';
        $allowModify = ($_POST['permModify'] ?? '1') === '1';

        if (!$allowPrint)  $perms -= 4;
        if (!$allowModify) $perms -= 8;
        if (!$allowCopy)   $perms -= 16;

        $dir     = self::uploadDir();
        $tmp     = $dir . uniqid('prot_src_', true) . '.pdf';
        $outPath = $dir . uniqid('prot_out_', true) . '.pdf';

        move_uploaded_file($file['tmp_name'], $tmp);

        // Use Ghostscript for protection (128-bit encryption)
        $gs = self::getGsPath();
        $cmd = sprintf(
            '%s -q -dNOPAUSE -dBATCH -sDEVICE=pdfwrite -sOwnerPassword=%s -sUserPassword=%s -dEncryptionR=3 -dKeyLength=128 -dPermissions=%d -sOutputFile=%s %s 2>&1',
            escapeshellarg($gs),
            escapeshellarg($ownerPwd),
            escapeshellarg($userPwd),
            $perms,
            escapeshellarg($outPath),
            escapeshellarg($tmp)
        );

        exec($cmd, $output, $returnCode);
        @unlink($tmp);

        if ($returnCode !== 0 || !file_exists($outPath)) {
            Response::json(['success' => false, 'message' => 'Protection failed. Ensure Ghostscript is installed.'], 500);
        }

        $storedName   = 'prot_' . uniqid() . '.pdf';
        $originalName = 'protected_' . preg_replace('/\.pdf$/i', '', $file['name']) . '.pdf';
        rename($outPath, $dir . $storedName);

        $size  = filesize($dir . $storedName);
        $pages = PdfService::pageCount($dir . $storedName);

        File::create($auth->id, $originalName, $storedName, 'protect', $size, $pages);
        User::updateStorageUsed($auth->id, $size);
        ActivityLog::log($auth->id, 'protect', "Protected PDF: {$file['name']}");

        self::streamFile($dir . $storedName, $originalName, $size);
    }

    // POST /unlock
    public static function unlock(): void
    {
        $auth = AuthMiddleware::user();

        if (empty($_FILES['file'])) {
            Response::json(['success' => false, 'message' => 'No PDF file uploaded'], 400);
        }

        $file     = $_FILES['file'];
        $password = trim($_POST['password'] ?? '');

        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'message' => 'Upload error'], 400);
        }

        $dir     = self::uploadDir();
        $tmp     = $dir . uniqid('unlk_src_', true) . '.pdf';
        $outPath = $dir . uniqid('unlk_out_', true) . '.pdf';

        move_uploaded_file($file['tmp_name'], $tmp);

        $gs = self::getGsPath();
        $cmd = sprintf(
            '%s -q -dNOPAUSE -dBATCH -sDEVICE=pdfwrite -sPDFPassword=%s -sOutputFile=%s %s 2>&1',
            escapeshellarg($gs),
            escapeshellarg($password),
            escapeshellarg($outPath),
            escapeshellarg($tmp)
        );

        exec($cmd, $output, $returnCode);
        @unlink($tmp);

        if ($returnCode !== 0 || !file_exists($outPath)) {
            Response::json(['success' => false, 'message' => 'Unlock failed. Incorrect password or Ghostscript error.'], 400);
        }

        $storedName = 'unlk_' . uniqid() . '.pdf';
        $originalName = 'unlocked_' . preg_replace('/\.pdf$/i', '', $file['name']) . '.pdf';
        rename($outPath, $dir . $storedName);

        $size  = filesize($dir . $storedName);
        $pages = PdfService::pageCount($dir . $storedName);

        File::create($auth->id, $originalName, $storedName, 'unlock', $size, $pages);
        User::updateStorageUsed($auth->id, $size);
        ActivityLog::log($auth->id, 'unlock', "Unlocked PDF: {$file['name']}");

        self::streamFile($dir . $storedName, $originalName, $size);
    }

    private static function streamFile(string $path, string $name, int $size): never
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"');
        header('Content-Length: ' . $size);
        readfile($path);
        exit;
    }
}
