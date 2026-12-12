<?php

namespace App\Models;

class FiscalCstIbsCbs extends Model
{
    protected $table = 'fiscal_cst_ibs_cbs';

    protected $fillable = [
        'code', 'description', 'exige_tributacao', 'reducao_bc', 'reducao_aliquota',
        'transferencia_credito', 'diferimento', 'monofasica', 'credito_presumido_ibs_zfm',
        'ajuste_competencia', 'active',
    ];

    protected function casts(): array
    {
        return [
            'exige_tributacao' => 'boolean',
            'reducao_bc' => 'boolean',
            'reducao_aliquota' => 'boolean',
            'transferencia_credito' => 'boolean',
            'diferimento' => 'boolean',
            'monofasica' => 'boolean',
            'credito_presumido_ibs_zfm' => 'boolean',
            'ajuste_competencia' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function getConnectionName(): ?string
    {
        return 'central';
    }
}
