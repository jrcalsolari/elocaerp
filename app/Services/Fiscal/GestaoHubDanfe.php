<?php

namespace App\Services\Fiscal;

use NFePHP\DA\NFe\DanfeRtc;

/**
 * DANFE no leiaute da NT 2026.010 (IBS, CBS e IS), com o nome do sistema
 * no lugar da marca da biblioteca.
 */
class GestaoHubDanfe extends DanfeRtc
{
    protected function rodape($x)
    {
        $y = $this->maxH - 4;
        if ($this->orientacao == 'P') {
            $w = $this->wPrint;
        } else {
            $w = $this->wPrint - $this->wCanhoto;
            $x = $this->wCanhoto;
        }

        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => 'I'];
        $printedAt = 'Impresso em '.date('d/m/Y').' as '.date('H:i:s');
        $this->pdf->textBox($x, $y, $w, 0, $printedAt, $aFont, 'T', 'L', false);
        $this->pdf->textBox(
            $x,
            $y,
            $w,
            0,
            (string) config('app.name', 'Gestão Hub'),
            $aFont,
            'T',
            'R',
            false,
            '',
        );
    }
}
