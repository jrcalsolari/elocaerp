<?php

namespace App\Services\Fiscal;

use App\Models\FiscalCfop;
use App\Models\FiscalClassTrib;
use App\Models\FiscalCredPres;
use App\Models\FiscalCstIbsCbs;
use App\Models\FiscalIndOp;
use App\Models\FiscalInterstateRate;
use App\Models\FiscalLc116Service;
use App\Models\FiscalMunicipality;
use App\Models\FiscalNbs;
use App\Models\FiscalRateCalendar;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Importa tabelas oficiais versionadas (IT 2025.002) na conexão central.
 *
 * @see https://dfe-portal.svrs.rs.gov.br/Cff/ClassificacaoTributaria
 */
class FiscalCatalogSyncService
{
    public function syncAll(): array
    {
        return [
            'class_trib' => $this->syncClassTrib(),
            'cst_ibs_cbs' => $this->syncCstIbsCbs(),
            'cred_pres' => $this->syncCredPres(),
            'rate_calendar' => $this->syncRateCalendar(),
            'lc116' => $this->syncLc116(),
            'nbs' => $this->syncNbs(),
            'cfop' => $this->syncCfop(),
            'municipalities' => $this->syncMunicipalities(),
            'interstate_rates' => $this->syncInterstateRates(),
            'ind_op' => $this->syncIndOp(),
            'manifest' => $this->manifest(),
        ];
    }

    public function syncClassTrib(): int
    {
        $rows = $this->loadJson('class_trib.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            $indicators = $row['indicators'] ?? [];
            FiscalClassTrib::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'cst_code' => $row['cst_code'],
                    'description' => $row['description'],
                    'lc214_article' => $row['lc214_article'] ?? null,
                    'ibs_reduction_percent' => $row['ibs_reduction_percent'] ?? null,
                    'cbs_reduction_percent' => $row['cbs_reduction_percent'] ?? null,
                    'tipo_aliquota' => $row['tipo_aliquota'] ?? null,
                    'exige_tributacao_regular' => (bool) ($indicators['ind_gTribRegular'] ?? $row['exige_tributacao_regular'] ?? false),
                    'permite_credito_presumido' => (bool) ($indicators['ind_gCredPresOper'] ?? false),
                    'estorno_credito' => (bool) ($indicators['ind_gEstornoCred'] ?? false),
                    'ind_nfe' => (bool) ($row['ind_nfe'] ?? false),
                    'ind_nfce' => (bool) ($row['ind_nfce'] ?? false),
                    'ind_nfse' => (bool) ($row['ind_nfse'] ?? false),
                    'indicators' => $indicators,
                    'valid_from' => $row['valid_from'] ?? null,
                    'valid_until' => $row['valid_until'] ?? null,
                    'active' => $row['active'] ?? true,
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncCstIbsCbs(): int
    {
        $rows = $this->loadJson('cst_ibs_cbs.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalCstIbsCbs::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'description' => $row['description'],
                    'exige_tributacao' => (bool) ($row['exige_tributacao'] ?? false),
                    'reducao_bc' => (bool) ($row['reducao_bc'] ?? false),
                    'reducao_aliquota' => (bool) ($row['reducao_aliquota'] ?? false),
                    'transferencia_credito' => (bool) ($row['transferencia_credito'] ?? false),
                    'diferimento' => (bool) ($row['diferimento'] ?? false),
                    'monofasica' => (bool) ($row['monofasica'] ?? false),
                    'credito_presumido_ibs_zfm' => (bool) ($row['credito_presumido_ibs_zfm'] ?? false),
                    'ajuste_competencia' => (bool) ($row['ajuste_competencia'] ?? false),
                    'active' => true,
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncCredPres(): int
    {
        $rows = $this->loadJson('cred_pres.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalCredPres::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'description' => $row['description'],
                    'ind_deduz_cred_pres' => (bool) ($row['ind_deduz_cred_pres'] ?? false),
                    'ind_g_cbs_cred_pres' => (bool) ($row['ind_g_cbs_cred_pres'] ?? false),
                    'ind_g_ibs_cred_pres' => (bool) ($row['ind_g_ibs_cred_pres'] ?? false),
                    'active' => true,
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncLc116(): int
    {
        $rows = $this->loadJson('lc116.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalLc116Service::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'description' => $row['description'],
                    'pcr_applicable' => (bool) ($row['pcr_applicable'] ?? false),
                    'active' => true,
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncNbs(): int
    {
        $rows = $this->loadJson('nbs.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalNbs::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'description' => $row['description'],
                    'active' => $row['active'] ?? true,
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncCfop(): int
    {
        $rows = $this->loadJson('cfop.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalCfop::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'description' => $row['description'],
                    'direction' => $row['direction'] ?? 'outbound',
                    'operation_type' => $row['operation_type'] ?? 'other',
                    'active' => true,
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncMunicipalities(): int
    {
        $rows = $this->loadJson('municipalities.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalMunicipality::query()->updateOrCreate(
                ['ibge_code' => $row['ibge_code']],
                ['name' => $row['name'], 'state_code' => $row['state_code']]
            );
            $count++;
        }

        return $count;
    }

    public function syncInterstateRates(): int
    {
        $rows = $this->loadJson('interstate_rates.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalInterstateRate::query()->updateOrCreate(
                [
                    'origin_state' => strtoupper((string) $row['origin_state']),
                    'dest_state' => strtoupper((string) $row['dest_state']),
                ],
                [
                    'rate_percent' => $row['rate_percent'],
                    'active' => $row['active'] ?? true,
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncIndOp(): int
    {
        $rows = $this->loadJson('ind_op.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalIndOp::query()->updateOrCreate(
                ['code' => (int) $row['code']],
                [
                    'description' => $row['description'],
                    'operation_pattern' => $row['operation_pattern'] ?? null,
                    'active' => $row['active'] ?? true,
                ]
            );
            $count++;
        }

        return $count;
    }

    public function syncRateCalendar(): int
    {
        $rows = $this->loadJson('rate_calendar.json');
        $count = 0;
        foreach ($rows['items'] ?? [] as $row) {
            FiscalRateCalendar::query()->updateOrCreate(
                ['year' => $row['year']],
                [
                    'cbs_rate' => $row['cbs_rate'],
                    'ibs_state_rate' => $row['ibs_state_rate'],
                    'ibs_municipal_rate' => $row['ibs_municipal_rate'],
                    'gov_reducer_percent' => $row['gov_reducer_percent'] ?? null,
                    'settings' => $row['settings'] ?? null,
                ]
            );
            $count++;
        }

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        $path = $this->dataPath('manifest.json');

        return File::exists($path) ? json_decode(File::get($path), true) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadJson(string $filename): array
    {
        $path = $this->dataPath($filename);
        if (! File::exists($path)) {
            return ['items' => []];
        }

        return json_decode(File::get($path), true) ?: ['items' => []];
    }

    private function dataPath(string $filename): string
    {
        return database_path('data/fiscal/'.$filename);
    }

    public static function newId(): string
    {
        return (string) Str::uuid();
    }
}
