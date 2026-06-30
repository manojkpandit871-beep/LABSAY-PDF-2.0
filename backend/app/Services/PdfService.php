<?php

namespace App\Services;

use setasign\Fpdi\Fpdi;

class PdfService
{
    // ─── Merge ───────────────────────────────────────────────────────────────

    public static function merge(array $files, string $output): bool
    {
        $pdf = new FpdiExtended();
        $pdf->SetAutoPageBreak(false);

        foreach ($files as $file) {
            if (!file_exists($file)) continue;

            try {
                $count = $pdf->setSourceFile($file);
                for ($p = 1; $p <= $count; $p++) {
                    $tpl  = $pdf->importPage($p);
                    $size = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($tpl, 0, 0, $size['width'], $size['height']);
                }
            } catch (\Throwable) {
                continue;
            }
        }

        try {
            $pdf->Output('F', $output);
            return file_exists($output);
        } catch (\Throwable) {
            return false;
        }
    }

    // ─── Split ────────────────────────────────────────────────────────────────

    public static function split(string $input, string $outputDir, array $ranges): array
    {
        $outputs = [];
        foreach ($ranges as $i => $range) {
            $from = (int)($range['from'] ?? 1);
            $to   = (int)($range['to']   ?? 1);

            $pdf = new FpdiExtended();
            $pdf->SetAutoPageBreak(false);

            try {
                $total = $pdf->setSourceFile($input);
                $from = max(1, $from);
                $to   = min($total, $to);

                for ($p = $from; $p <= $to; $p++) {
                    $tpl  = $pdf->importPage($p);
                    $size = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($tpl, 0, 0, $size['width'], $size['height']);
                }

                $out = rtrim($outputDir, '/') . '/part_' . ($i + 1) . '_' . uniqid() . '.pdf';
                $pdf->Output('F', $out);
                if (file_exists($out)) $outputs[] = $out;
            } catch (\Throwable) {
                continue;
            }
        }
        return $outputs;
    }

    /**
     * Page count helper using FPDI.
     */
    public static function pageCount(string $file): int
    {
        try {
            $pdf = new Fpdi();
            return (int)$pdf->setSourceFile($file);
        } catch (\Throwable) {
            return 0;
        }
    }
}
