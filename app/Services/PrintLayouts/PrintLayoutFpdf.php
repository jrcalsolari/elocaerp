<?php

namespace App\Services\PrintLayouts;

use FPDF;

class PrintLayoutFpdf extends FPDF
{
    public function __construct(
        private readonly PrintLayoutPdfRenderer $renderer,
        string $orientation = 'P',
        string $unit = 'mm',
        string|array $size = 'A4',
    ) {
        parent::__construct($orientation, $unit, $size);
    }

    public function AddPage($orientation = '', $size = '', $rotation = 0): void
    {
        parent::AddPage($orientation, $size, $rotation);
        $this->renderer->onPdfAddPage($this);
    }

    public function Header(): void
    {
        $this->renderer->drawHeader($this);
    }

    public function Footer(): void
    {
        $this->renderer->drawFooter($this);
    }

    public function fontSizePt(): float
    {
        return $this->FontSizePt;
    }

    /**
     * Retângulo com cantos arredondados (Bezier cúbica — script clássico FPDF).
     */
    public function RoundedRect(float $x, float $y, float $w, float $h, float $r, string $style = ''): void
    {
        $r = $this->normalizeCornerRadius($r, $w, $h);

        if ($r <= 0.01) {
            $this->Rect($x, $y, $w, $h, $style);

            return;
        }

        $this->emitRoundedRectPath($x, $y, $w, $h, $r);

        $op = match ($style) {
            'F' => 'f',
            'FD', 'DF' => 'B',
            default => 'S',
        };

        $this->_out($op);
    }

    /**
     * Executa um desenho (ex.: accent bar) recortado ao retângulo arredondado.
     */
    public function clipToRoundedRect(float $x, float $y, float $w, float $h, float $r, callable $draw): void
    {
        $r = $this->normalizeCornerRadius($r, $w, $h);

        if ($r <= 0.01) {
            $draw();

            return;
        }

        $this->_out('q');
        $this->emitRoundedRectPath($x, $y, $w, $h, $r);
        $this->_out('W n');
        $draw();
        $this->_out('Q');
    }

    public function breakMarginMm(): float
    {
        return $this->bMargin;
    }

    public function autoPageBreakEnabled(): bool
    {
        return $this->AutoPageBreak;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withoutAutoPageBreak(callable $callback): mixed
    {
        $auto = $this->AutoPageBreak;
        $margin = $this->bMargin;
        $this->SetAutoPageBreak(false);

        try {
            return $callback();
        } finally {
            $this->SetAutoPageBreak($auto, $margin);
        }
    }

    private function normalizeCornerRadius(float $r, float $w, float $h): float
    {
        return max(0, min($r, min($w, $h) / 2));
    }

    private function emitRoundedRectPath(float $x, float $y, float $w, float $h, float $r): void
    {
        $k = $this->k;
        $hp = $this->h;

        // Precisão maior: cantos pequenos (1–2mm) somem com %.2F em espaços curtos.
        $fmt = '%.3F %.3F';
        $MyArc = 4 / 3 * (sqrt(2) - 1);

        $this->_out(sprintf($fmt.' m', ($x + $r) * $k, ($hp - $y) * $k));

        // Top → top-right arc
        $xc = $x + $w - $r;
        $yc = $y + $r;
        $this->_out(sprintf($fmt.' l', $xc * $k, ($hp - $y) * $k));
        $this->_Arc($xc + $r * $MyArc, $yc - $r, $xc + $r, $yc - $r * $MyArc, $xc + $r, $yc);

        // Right → bottom-right arc
        $xc = $x + $w - $r;
        $yc = $y + $h - $r;
        $this->_out(sprintf($fmt.' l', ($x + $w) * $k, ($hp - $yc) * $k));
        $this->_Arc($xc + $r, $yc + $r * $MyArc, $xc + $r * $MyArc, $yc + $r, $xc, $yc + $r);

        // Bottom → bottom-left arc
        $xc = $x + $r;
        $yc = $y + $h - $r;
        $this->_out(sprintf($fmt.' l', $xc * $k, ($hp - ($y + $h)) * $k));
        $this->_Arc($xc - $r * $MyArc, $yc + $r, $xc - $r, $yc + $r * $MyArc, $xc - $r, $yc);

        // Left → top-left arc
        $xc = $x + $r;
        $yc = $y + $r;
        $this->_out(sprintf($fmt.' l', $x * $k, ($hp - $yc) * $k));
        $this->_Arc($xc - $r, $yc - $r * $MyArc, $xc - $r * $MyArc, $yc - $r, $xc, $yc - $r);
    }

    private function _Arc(float $x1, float $y1, float $x2, float $y2, float $x3, float $y3): void
    {
        $h = $this->h;
        $this->_out(sprintf(
            '%.3F %.3F %.3F %.3F %.3F %.3F c',
            $x1 * $this->k,
            ($h - $y1) * $this->k,
            $x2 * $this->k,
            ($h - $y2) * $this->k,
            $x3 * $this->k,
            ($h - $y3) * $this->k,
        ));
    }
}
