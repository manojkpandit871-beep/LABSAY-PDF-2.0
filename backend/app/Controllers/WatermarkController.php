<?php

namespace App\Controllers;

use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Models\File;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\PdfService;
use App\Services\FpdiExtended as Fpdi;

class WatermarkController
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

    // POST /watermark
    public static function watermark(): void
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

        $wmType   = trim($_POST['wmType']   ?? 'text');
        $position = trim($_POST['position'] ?? 'center');
        $dir      = self::uploadDir();
        $tmp      = $dir . uniqid('wm_src_', true) . '.pdf';

        move_uploaded_file($file['tmp_name'], $tmp);

        $outPath = $dir . uniqid('wm_out_', true) . '.pdf';

        // Build new PDF with watermark overlaid
        $pdf = new class extends Fpdi {
            public function Header() {}
            public function Footer() {}
        };
        $pdf->SetAutoPageBreak(false);

        try {
            $count = $pdf->setSourceFile($tmp);
        } catch (\Throwable $e) {
            @unlink($tmp);
            Response::json(['success' => false, 'message' => 'Could not read PDF'], 400);
        }

        for ($p = 1; $p <= $count; $p++) {
            $tpl  = $pdf->importPage($p);
            $size = $pdf->getTemplateSize($tpl);

            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tpl, 0, 0, $size['width'], $size['height']);

            $pw = $size['width'];
            $ph = $size['height'];

            if ($wmType === 'text') {
                self::addTextWatermark($pdf, $pw, $ph, $position);
            } elseif ($wmType === 'image' && !empty($_FILES['wmImage'])) {
                self::addImageWatermark($pdf, $pw, $ph, $position);
            }
        }

        @unlink($tmp);

        try {
            $pdf->Output('F', $outPath);
        } catch (\Throwable) {
            Response::json(['success' => false, 'message' => 'PDF generation failed'], 500);
        }

        if (!file_exists($outPath)) {
            Response::json(['success' => false, 'message' => 'Output file not created'], 500);
        }

        $storedName   = 'wm_' . uniqid() . '.pdf';
        $originalName = 'watermarked_' . $file['name'];
        rename($outPath, $dir . $storedName);

        $size  = filesize($dir . $storedName);
        $pages = PdfService::pageCount($dir . $storedName);

        File::create($auth->id, $originalName, $storedName, 'watermark', $size, $pages);
        User::updateStorageUsed($auth->id, $size);
        ActivityLog::log($auth->id, 'watermark', "Added {$wmType} watermark to {$file['name']}");

        $path = $dir . $storedName;

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . rawurlencode($originalName) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    private static function addTextWatermark(Fpdi $pdf, float $pw, float $ph, string $position): void
    {
        $text     = trim($_POST['text']     ?? 'WATERMARK');
        $fontSize = max(10, min(200, (int)($_POST['fontSize'] ?? 36)));
        $color    = ltrim($_POST['color']   ?? '#FF0000', '#');
        $opacity  = max(5, min(100, (int)($_POST['opacity'] ?? 50)));
        $rotation = (int)($_POST['rotation'] ?? 45);

        // Parse hex colour
        $r = hexdec(substr($color, 0, 2));
        $g = hexdec(substr($color, 2, 2));
        $b = hexdec(substr($color, 4, 2));

        // FPDF has no native opacity — using our FpdiExtended SetAlpha
        $pdf->SetAlpha($opacity / 100);
        $pdf->SetFont('Helvetica', 'B', $fontSize);
        $pdf->SetTextColor($r, $g, $b);

        [$x, $y] = self::resolvePosition($pw, $ph, $position);

        // Rotate text
        if ($rotation !== 0) {
            $pdf->Rotate($rotation, $x, $y);
        }

        $pdf->SetXY($x - 80, $y - ($fontSize / 2));
        $pdf->Cell(160, $fontSize, $text, 0, 0, 'C');

        if ($rotation !== 0) {
            $pdf->Rotate(0); // Reset
        }
        $pdf->SetAlpha(1); // Reset alpha
    }

    private static function addImageWatermark(Fpdi $pdf, float $pw, float $ph, string $position): void
    {
        $img = $_FILES['wmImage'];

        if ($img['error'] !== UPLOAD_ERR_OK) {
            return;
        }

        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];

        if (!in_array($img['type'], $allowedTypes, true)) {
            return;
        }

        $info = @getimagesize($img['tmp_name']);

        if (!$info) {
            return;
        }

        $imgW = 60;
        $imgH = $imgW * ($info[1] / $info[0]);

        [$x, $y] = self::resolvePosition($pw, $ph, $position);

        $drawX = $x - $imgW / 2;
        $drawY = $y - $imgH / 2;

        $typeStr = ['image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/gif' => 'GIF'][$img['type']] ?? 'JPEG';

        try {
            $pdf->Image($img['tmp_name'], $drawX, $drawY, $imgW, $imgH, $typeStr);
        } catch (\Throwable) {
            // Skip
        }
    }

    private static function resolvePosition(float $pw, float $ph, string $position): array
    {
        $posMap = [
            'top-left'       => [$pw * 0.2,  $ph * 0.15],
            'top-center'     => [$pw * 0.5,  $ph * 0.15],
            'top-right'      => [$pw * 0.8,  $ph * 0.15],
            'center-left'    => [$pw * 0.2,  $ph * 0.5],
            'center'         => [$pw * 0.5,  $ph * 0.5],
            'center-right'   => [$pw * 0.8,  $ph * 0.5],
            'bottom-left'    => [$pw * 0.2,  $ph * 0.85],
            'bottom-center'  => [$pw * 0.5,  $ph * 0.85],
            'bottom-right'   => [$pw * 0.8,  $ph * 0.85],
        ];

        return $posMap[$position] ?? [$pw * 0.5, $ph * 0.5];
    }
}
