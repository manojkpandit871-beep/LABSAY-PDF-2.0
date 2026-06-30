<?php

namespace App\Services;

use setasign\Fpdi\Fpdi;

/**
 * Extended Fpdi to support Rotation and Transparency
 */
class FpdiExtended extends Fpdi
{
    protected array $extgstates = [];
    protected float $angle = 0;

    public function Rotate($angle, $x = -1, $y = -1): void
    {
        if ($x == -1) $x = $this->x;
        if ($y == -1) $y = $this->y;
        if ($this->angle != 0) $this->_out('Q');
        $this->angle = $angle;
        if ($angle != 0) {
            $angle *= M_PI / 180;
            $c = cos($angle);
            $s = sin($angle);
            $cx = $x * $this->k;
            $cy = ($this->h - $y) * $this->k;
            $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy));
        }
    }

    public function _endpage(): void
    {
        if ($this->angle != 0) {
            $this->angle = 0;
            $this->_out('Q');
        }
        parent::_endpage();
    }

    public function SetAlpha($alpha, $bm = 'Normal'): void
    {
        $gs = $this->AddExtGState(['ca' => $alpha, 'CA' => $alpha, 'BM' => '/' . $bm]);
        $this->SetExtGState($gs);
    }

    protected function AddExtGState($parms): int
    {
        $n = count($this->extgstates) + 1;
        $this->extgstates[$n]['parms'] = $parms;
        return $n;
    }

    protected function SetExtGState($gs): void
    {
        $this->_out(sprintf('/GS%d gs', $gs));
    }

    public function _putextgstates(): void
    {
        for ($i = 1; $i <= count($this->extgstates); $i++) {
            $this->_newobj();
            $this->extgstates[$i]['n'] = $this->n;
            $this->_put('<</Type /ExtGState');
            $parms = $this->extgstates[$i]['parms'];
            $this->_put(sprintf('/ca %.3F', $parms['ca']));
            $this->_put(sprintf('/CA %.3F', $parms['CA']));
            $this->_put('/BM ' . $parms['BM']);
            $this->_put('>>');
            $this->_put('endobj');
        }
    }

    public function _putresourcedict(): void
    {
        parent::_putresourcedict();
        $this->_put('/ExtGState <<');
        foreach ($this->extgstates as $i => $gs) {
            $this->_put('/GS' . $i . ' ' . $gs['n'] . ' 0 R');
        }
        $this->_put('>>');
    }

    public function _putresources(): void
    {
        $this->_putextgstates();
        parent::_putresources();
    }

    public function SetProtection($permissions = [], $user_pass = '', $owner_pass = null): void
    {
        // Stub for compatibility
    }
}
