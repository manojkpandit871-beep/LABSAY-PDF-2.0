<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\PdfService;

class MergeController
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

    // POST /merge
    public static function merge(): void
    {
        $auth = AuthMiddleware::user();

        if (empty($_FILES['files']) || empty($_FILES['files']['name'][0])) {
            Response::json(['success' => false, 'message' => 'No PDF files uploaded'], 400);
        }

        $dir      = self::uploadDir();
        $tempFiles = [];
        $totalSize = 0;

        $count = count($_FILES['files']['tmp_name']);

        for ($i = 0; $i < $count; $i++) {
            $tmp  = $_FILES['files']['tmp_name'][$i];
            $name = $_FILES['files']['name'][$i];
            $size = $_FILES['files']['size'][$i];
            $err  = $_FILES['files']['error'][$i];

            if ($err !== UPLOAD_ERR_OK) continue;

            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($ext !== 'pdf') continue;

            $fh = fopen($tmp, 'rb');
            $magic = fread($fh, 4);
            fclose($fh);
            if ($magic !== '%PDF') continue;

            $stored = uniqid('tmp_', true) . '.pdf';
            $target = $dir . $stored;

            if (move_uploaded_file($tmp, $target)) {
                $tempFiles[] = ['path' => $target, 'name' => $name, 'size' => $size];
                $totalSize  += $size;
            }
        }

        if (count($tempFiles) < 2) {
            foreach ($tempFiles as $f) @unlink($f['path']);
            Response::json(['success' => false, 'message' => 'At least 2 valid PDF files are required'], 400);
        }

        $customName = trim($_POST['pdfName'] ?? '');
        if ($customName === '') {
            $customName = 'merged_' . date('Ymd_His');
        }

        $customName  = preg_replace('/[^\w\s.\-]/', '', $customName);
        $mergedName  = preg_replace('/\.pdf$/i', '', $customName) . '.pdf';
        $storedName  = uniqid('merged_', true) . '.pdf';
        $mergedPath  = $dir . $storedName;

        // Use Ghostscript to merge (maintains metadata, bookmarks, and orientation)
        $gs = self::getGsPath();
        $inputPaths = array_map(fn($f) => escapeshellarg($f['path']), $tempFiles);
        $cmd = sprintf(
            '%s -dNOPAUSE -sDEVICE=pdfwrite -sOUTPUTFILE=%s -dBATCH %s 2>&1',
            escapeshellarg($gs),
            escapeshellarg($mergedPath),
            implode(' ', $inputPaths)
        );

        exec($cmd, $output, $returnCode);

        // Clean temp files
        foreach ($tempFiles as $f) @unlink($f['path']);

        if ($returnCode !== 0 || !file_exists($mergedPath)) {
            Response::json(['success' => false, 'message' => 'PDF merge failed. Ensure Ghostscript is installed.'], 500);
        }

        $mergedSize = filesize($mergedPath);
        $pages      = PdfService::pageCount($mergedPath);

        File::create($auth->id, $mergedName, $storedName, 'merge', $mergedSize, $pages);
        User::updateStorageUsed($auth->id, $mergedSize);
        ActivityLog::log($auth->id, 'merge', "Merged " . count($tempFiles) . " files into {$mergedName}");

        Response::json([
            'success'     => true,
            'message'     => 'PDFs merged successfully',
            'merged_file' => $mergedName,
            'file_size'   => $mergedSize,
            'page_count'  => $pages,
            'id'          => \App\Core\Database::connect()->lastInsertId()
        ]);
    }
}
