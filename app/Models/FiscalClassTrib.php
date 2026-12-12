<?php

namespace App\Models;

class FiscalClassTrib extends Model
{
    protected $table = 'fiscal_class_trib';

    protected $fillable = [
        'code', 'cst_code', 'description', 'lc214_article',
        'ibs_reduction_percent', 'cbs_reduction_percent', 'tipo_aliquota',
        'exige_tributacao_regular', 'permite_credito_presumido', 'estorno_credito',
        'ind_nfe', 'ind_nfce', 'ind_nfse', 'indicators',
        'valid_from', 'valid_until', 'active',
    ];

    protected function casts(): array
    {
        return [
            'ibs_reduction_percent' => 'decimal:4',
            'cbs_reduction_percent' => 'decimal:4',
            'exige_tributacao_regular' => 'boolean',
            'permite_credito_presumido' => 'boolean',
            'estorno_credito' => 'boolean',
            'ind_nfe' => 'boolean',
            'ind_nfce' => 'boolean',
            'ind_nfse' => 'boolean',
            'indicators' => 'array',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'active' => 'boolean',
        ];
    }

    public function getConnectionName(): ?string
    {
        return 'central';
    }

    /**
     * @return array<string, int>
     */
    public function indicatorMap(): array
    {
        $stored = $this->indicators ?? [];

        return [
            'ind_gIBSCBS' => (int) ($stored['ind_gIBSCBS'] ?? ($this->tipo_aliquota !== 3 ? 1 : 0)),
            'ind_gRed' => (int) ($stored['ind_gRed'] ?? ($this->ibs_reduction_percent > 0 ? 1 : 0)),
            'ind_RedutorBC' => (int) ($stored['ind_RedutorBC'] ?? 0),
            'ind_gDif' => (int) ($stored['ind_gDif'] ?? 0),
            'ind_gTribRegular' => (int) ($stored['ind_gTribRegular'] ?? ($this->exige_tributacao_regular ? 1 : 0)),
            'ind_gCredPresOper' => (int) ($stored['ind_gCredPresOper'] ?? ($this->permite_credito_presumido ? 1 : 0)),
            'ind_gEstornoCred' => (int) ($stored['ind_gEstornoCred'] ?? ($this->estorno_credito ? 1 : 0)),
        ];
    }
}
