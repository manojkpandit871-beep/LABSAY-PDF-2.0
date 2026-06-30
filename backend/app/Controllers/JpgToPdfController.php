<?php

namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\User;
use App\Models\ActivityLog;
use setasign\Fpdi\Fpdi;

class JpgToPdfController
{
    private static function uploadDir(): string { return __DIR__ . '/../../uploads/'; }
    private static function tempDir(): string { return __DIR__ . '/../../temp/'; }

    public static function convert(): void
    {
        $auth = AuthMiddleware::user();

        $debug = [
            '_FILES' => $_FILES,
            '_POST' => $_POST,
            'imagick_available' => class_exists('Imagick'),
            'gd_available' => function_exists('imagecreatetruecolor'),
            'processed_steps' => []
        ];

        if (empty($_FILES['images'])) {
            Response::json(['success' => false, 'message' => 'No images uploaded', 'debug' => $debug], 400);
        }

        $pageSize = strtoupper(trim($_POST['pageSize'] ?? 'A4'));
        $margin = max(0, (int)($_POST['margin'] ?? 5));
        $orientation = strtoupper(trim($_POST['orientation'] ?? 'AUTO'));
        $outputName = preg_replace('/[^\w\s.\-]/', '', trim($_POST['outputName'] ?? 'converted'));
        $outputName = preg_replace('/\.pdf$/i', '', $outputName) . '.pdf';

        $pageSizeMap = [
            'A4' => [210, 297], 'A3' => [297, 420],
            'LETTER' => [215.9, 279.4], 'LEGAL' => [215.9, 355.6],
        ];
        [$baseW, $baseH] = $pageSizeMap[$pageSize] ?? [210, 297];

        $uploadedImages = $_FILES['images'];
        $processedFiles = [];
        $tempDir = self::tempDir();

        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $imageLogs = [];

        for ($i = 0; $i < count($uploadedImages['tmp_name']); $i++) {
            $tmp = $uploadedImages['tmp_name'][$i];
            $originalName = $uploadedImages['name'][$i];
            $err = $uploadedImages['error'][$i];

            $imgLog = [
                'name' => $originalName,
                'error_code' => $err,
                'tmp_name' => $tmp
            ];

            if ($err !== UPLOAD_ERR_OK) {
                $imgLog['status'] = 'skipped_upload_error';
                $imageLogs[] = $imgLog;
                continue;
            }

            // Detect MIME
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmp);
            $imgLog['detected_mime'] = $mime;
            $imgLog['extension'] = pathinfo($originalName, PATHINFO_EXTENSION);

            $getsize = @getimagesize($tmp);
            $imgLog['getimagesize'] = $getsize;

            $allowed = [
                'image/jpeg', 'image/jpg', 'image/png', 'image/gif',
                'image/webp', 'image/bmp', 'image/tiff', 'image/x-ms-bmp'
            ];

            if (!in_array($mime, $allowed)) {
                $imgLog['status'] = 'skipped_invalid_mime';
                $imageLogs[] = $imgLog;
                continue;
            }

            $cleanFile = $tempDir . uniqid('img_proc_', true) . '.jpg';
            $processResult = self::processImage($tmp, $cleanFile, $imgLog);

            if ($processResult) {
                $processedFiles[] = $cleanFile;
                $imgLog['status'] = 'success';
            } else {
                $imgLog['status'] = 'processing_failed';
            }
            $imageLogs[] = $imgLog;
        }

        $debug['image_logs'] = $imageLogs;

        if (empty($processedFiles)) {
            Response::json(['success' => false, 'message' => 'No valid images were processed', 'debug' => $debug], 400);
        }

        $pdf = new Fpdi();
        $pdf->SetAutoPageBreak(false);

        foreach ($processedFiles as $imgPath) {
            $info = getimagesize($imgPath);
            if (!$info) continue;

            $imgW = $info[0]; $imgH = $info[1];

            $o = ($orientation === 'AUTO') ? ($imgW > $imgH ? 'L' : 'P') : $orientation;
            $pw = ($o === 'L') ? $baseH : $baseW;
            $ph = ($o === 'L') ? $baseW : $baseH;

            $pdf->AddPage($o, [$pw, $ph]);
            $aw = $pw - (2 * $margin); $ah = $ph - (2 * $margin);
            $ratio = min($aw / $imgW, $ah / $imgH);
            $drawW = $imgW * $ratio; $drawH = $imgH * $ratio;
            $x = $margin + ($aw - $drawW) / 2;
            $y = $margin + ($ah - $drawH) / 2;

            try {
                $pdf->Image($imgPath, $x, $y, $drawW, $drawH, 'JPG');
            } catch (\Throwable $e) {
                $debug['pdf_steps'][] = "Failed to add image to PDF: " . $e->getMessage();
            }
        }

        $storedName = uniqid('j2p_', true) . '.pdf';
        $finalPath = self::uploadDir() . $storedName;

        try {
            $pdf->Output('F', $finalPath);
            foreach ($processedFiles as $f) @unlink($f);
        } catch (\Throwable $e) {
            foreach ($processedFiles as $f) @unlink($f);
            Response::json(['success' => false, 'message' => 'PDF generation failed', 'debug' => array_merge($debug, ['error' => $e->getMessage()])], 500);
        }

        $size = filesize($finalPath);
        File::create($auth->id, $outputName, $storedName, 'convert', $size, count($processedFiles));
        User::updateStorageUsed($auth->id, $size);
        ActivityLog::log($auth->id, 'convert', "Converted images to PDF: {$outputName}");

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . rawurlencode($outputName) . '"');
        header('Content-Length: ' . $size);
        readfile($finalPath);
        exit;
    }

    private static function processImage($src, $dest, &$log): bool
    {
        try {
            if (class_exists('Imagick')) {
                $log['processor'] = 'imagick';
                return self::processWithImagick($src, $dest);
            }
            $log['processor'] = 'gd';
            return self::processWithGD($src, $dest);
        } catch (\Throwable $e) {
            $log['process_error'] = $e->getMessage();
            return false;
        }
    }

    private static function processWithImagick($src, $dest): bool
    {
        $img = new \Imagick($src);
        $img->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
        $img->setImageBackgroundColor('white');
        $img = $img->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
        $img->setImageFormat('jpg');
        $img->setImageCompressionQuality(95);
        $res = $img->writeImage($dest);
        $img->clear();
        $img->destroy();
        return $res;
    }

    private static function processWithGD($src, $dest): bool
    {
        $info = getimagesize($src);
        $img = match($info[2]) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($src),
            IMAGETYPE_PNG  => imagecreatefrompng($src),
            IMAGETYPE_GIF  => imagecreatefromgif($src),
            IMAGETYPE_WEBP => imagecreatefromwebp($src),
            IMAGETYPE_BMP  => imagecreatefrombmp($src),
            default => null
        };
        if (!$img) return false;
        $w = imagesx($img); $h = imagesy($img);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);
        $res = imagejpeg($canvas, $dest, 95);
        imagedestroy($img); imagedestroy($canvas); return $res;
    }
}
