<?php

namespace App\Services\Fiscal;

use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Support\Fiscal\FiscalRejectionActionPlanner;
use App\Support\Fiscal\FiscalRejectionErpPlaybook;
use App\Support\Fiscal\SefazStatusCatalog;

class FiscalRejectionContextBuilder
{
    public function __construct(
        private readonly FiscalParametrizationGate $parametrizationGate,
        private readonly SefazStatusCatalog $sefazStatusCatalog,
        private readonly FiscalRejectionErpPlaybook $erpPlaybook,
        private readonly FiscalRejectionActionPlanner $actionPlanner,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(FiscalDocument $document): array
    {
        $document->loadMissing([
            'branch',
            'partner.addresses',
            'commercialDocument.branch',
            'commercialDocument.customer.partner.addresses',
            'commercialDocument.items.product.defaultTaxGroup.ibsCbsRule',
            'items.product.defaultTaxGroup.ibsCbsRule',
            'items.product',
        ]);

        $commercial = $document->commercialDocument;
        $branch = $document->branch ?? $commercial?->branch;
        $partner = $document->partner ?? $commercial?->customer?->partner;

        $year = (int) ($document->issue_date?->year ?? now()->year);
        $parametrizationMissing = $this->parametrizationGate->missing($branch, $partner, $commercial, $year, $document->type);

        $statusCode = trim((string) ($document->status_code ?? ''));
        $items = $this->serializeItems($document, $commercial);

        return [
            'fiscal_document' => $this->serializeDocument($document),
            'commercial_document' => $commercial ? $this->serializeCommercial($commercial) : null,
            'branch' => $branch ? $this->serializeBranch($branch) : null,
            'recipient' => $partner ? $this->serializePartner($partner) : null,
            'items' => $items,
            'parametrization_missing' => $parametrizationMissing,
            'sefaz_hint' => $this->sefazStatusCatalog->explain($statusCode),
            'erp_knowledge' => $this->erpPlaybook->build(),
            'erp_action_plan' => $this->actionPlanner->plan(
                $statusCode !== '' ? $statusCode : null,
                $document->status_message,
                $parametrizationMissing,
                $items,
            ),
            'suggested_specialists' => $this->suggestSpecialists($statusCode, $parametrizationMissing),
            'entities' => $this->entityIds($document, $commercial, $branch, $partner),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDocument(FiscalDocument $document): array
    {
        $metadata = is_array($document->metadata) ? $document->metadata : [];
        $validation = $metadata['validation'] ?? $metadata['last_validation'] ?? null;

        return [
            'id' => $document->id,
            'type' => $document->type?->value ?? $document->type,
            'status' => $document->status instanceof \BackedEnum ? $document->status->value : (string) $document->status,
            'status_code' => $document->status_code,
            'status_message' => $document->status_message,
            'number' => $document->number,
            'series' => $document->series,
            'environment' => $document->environment,
            'validation_excerpt' => is_array($validation) ? array_slice($validation, 0, 8) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCommercial(CommercialDocument $commercial): array
    {
        return [
            'id' => $commercial->id,
            'type' => $commercial->type?->value ?? $commercial->type,
            'number' => $commercial->number,
            'status' => $commercial->status instanceof \BackedEnum ? $commercial->status->value : (string) $commercial->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBranch(Branch $branch): array
    {
        $address = is_array($branch->address) ? $branch->address : [];

        return [
            'id' => $branch->id,
            'name' => $branch->name,
            'crt' => $branch->crt,
            'tax_regime' => $branch->tax_regime,
            'state_registration' => filled($branch->state_registration),
            'ibge_code' => $branch->ibge_code,
            'uf' => $address['state'] ?? null,
            'certificate' => [
                'configured' => filled($branch->certificate_path),
                'valid_until' => $branch->certificate_valid_until?->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePartner(Partner $partner): array
    {
        $address = $partner->addresses()->where('is_primary', true)->first();

        return [
            'id' => $partner->id,
            'name' => $partner->name,
            'document' => $partner->document ?? $partner->foreign_document ?? $partner->nif,
            'primary_address' => $address ? [
                'city' => $address->city,
                'state' => $address->state,
                'ibge_code' => $address->ibge_code,
            ] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function serializeItems(FiscalDocument $document, ?CommercialDocument $commercial): array
    {
        $rows = [];

        if ($document->items->isNotEmpty()) {
            foreach ($document->items as $item) {
                $product = $item->product;
                $taxGroup = $product?->defaultTaxGroup;

                $ibsRule = $taxGroup?->resolveIbsCbsRule(
                    $commercial?->branch_id ?? $document->branch_id,
                    $commercial?->operation_nature_id,
                );

                $rows[] = [
                    'product_id' => $item->product_id,
                    'description' => $item->description,
                    'ncm' => $item->ncm ?? $product?->ncm,
                    'tax_group_id' => $taxGroup?->id,
                    'tax_group_name' => $taxGroup?->name,
                    'cst_icms' => $item->cst_icms,
                    'cst_ibs' => $item->cst_ibs ?? $ibsRule?->cst_code,
                    'class_trib' => $item->class_trib ?? $ibsRule?->class_trib_code,
                    'cbs_rate' => $ibsRule?->cbs_rate,
                    'ibs_state_rate' => $ibsRule?->ibs_state_rate,
                ];
            }

            return $rows;
        }

        if ($commercial) {
            foreach ($commercial->items as $item) {
                $product = $item->product;
                $taxGroup = $product?->defaultTaxGroup;

                $ibsRule = $taxGroup?->resolveIbsCbsRule(
                    $commercial?->branch_id ?? $document->branch_id,
                    $commercial?->operation_nature_id,
                );

                $rows[] = [
                    'product_id' => $product?->id,
                    'description' => $product?->name ?? $item->description,
                    'ncm' => $product?->ncm,
                    'tax_group_id' => $taxGroup?->id,
                    'tax_group_name' => $taxGroup?->name,
                    'cst_icms' => null,
                    'cst_ibs' => $ibsRule?->cst_code,
                    'class_trib' => $ibsRule?->class_trib_code,
                    'cbs_rate' => $ibsRule?->cbs_rate,
                    'ibs_state_rate' => $ibsRule?->ibs_state_rate,
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $parametrizationMissing
     * @return list<array{key: string, label: string, reason: string}>
     */
    private function suggestSpecialists(string $statusCode, array $parametrizationMissing): array
    {
        $suggestions = [
            [
                'key' => 'fiscal-nfe-rejection',
                'label' => 'Analista de rejeição NF-e',
                'reason' => 'Diagnóstico holístico e correções multi-domínio.',
            ],
        ];

        $hint = $this->sefazStatusCatalog->explain($statusCode);

        foreach ($hint['specialist_agents'] ?? [] as $key) {
            if ($key === 'fiscal-nfe-rejection') {
                continue;
            }

            $suggestions[] = [
                'key' => $key,
                'label' => $this->agentLabel($key),
                'reason' => 'Indicado pelo catálogo cStat '.$statusCode.'.',
            ];
        }

        foreach (array_keys($parametrizationMissing) as $field) {
            if (str_starts_with($field, 'partner.')) {
                $suggestions[] = [
                    'key' => 'partners',
                    'label' => 'Cliente / destinatário',
                    'reason' => 'Parametrização pendente no tomador.',
                ];
            }
            if (str_starts_with($field, 'branch.')) {
                $suggestions[] = [
                    'key' => 'branches',
                    'label' => 'Filial emitente',
                    'reason' => 'Parametrização pendente na filial.',
                ];
            }
            if (str_contains($field, 'tax_group') || str_contains($field, 'class_trib')) {
                $suggestions[] = [
                    'key' => 'tax-groups',
                    'label' => 'Tributação',
                    'reason' => 'Regras tributárias incompletas.',
                ];
            }
            if (str_starts_with($field, 'product.') || str_contains($field, 'ncm')) {
                $suggestions[] = [
                    'key' => 'products',
                    'label' => 'Produtos',
                    'reason' => 'Cadastro de produto/serviço incompleto.',
                ];
            }
        }

        $unique = [];
        $seen = [];

        foreach ($suggestions as $row) {
            if (isset($seen[$row['key']])) {
                continue;
            }

            $seen[$row['key']] = true;
            $unique[] = $row;
        }

        return $unique;
    }

    private function agentLabel(string $key): string
    {
        return match ($key) {
            'partners' => 'Cliente / destinatário',
            'branches' => 'Filial emitente',
            'products' => 'Produtos',
            'tax-groups' => 'Tributação',
            'ncms' => 'NCM',
            'operation-natures' => 'Natureza de operação',
            'interstate-rates' => 'ICMS interestadual',
            default => $key,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function entityIds(
        FiscalDocument $document,
        ?CommercialDocument $commercial,
        ?Branch $branch,
        ?Partner $partner,
    ): array {
        $products = [];

        foreach ($this->serializeItems($document, $commercial) as $row) {
            if (! empty($row['product_id'])) {
                $products[] = ['id' => $row['product_id']];
            }
        }

        $firstProduct = $products[0] ?? null;

        return array_filter([
            'fiscal_document' => ['id' => $document->id],
            'commercial_document' => $commercial ? ['id' => $commercial->id, 'number' => $commercial->number] : null,
            'branch' => $branch ? ['id' => $branch->id, 'name' => $branch->name] : null,
            'partner' => $partner ? ['id' => $partner->id, 'name' => $partner->name] : null,
            'product' => $firstProduct,
            'products' => $products !== [] ? $products : null,
        ]);
    }
}
