<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFiscalLinkMode;
use App\Enums\FiscalDocumentType;
use App\Enums\RecordOrigin;
use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentItem;
use App\Models\FiscalDocumentTax;
use App\Support\Activation\ActivationExecution;
use App\Support\Activation\DecimalScale;
use App\Support\Fiscal\FiscalDocumentTaxCode;
use Illuminate\Support\Facades\DB;

final class ActivationFiscalEffectService
{
    public function __construct(
        private readonly ActivationFiscalPartnerResolver $partnerResolver,
    ) {}

    /**
     * @param  array<string, mixed>  $normalized
     * @return array{fiscal: FiscalDocument, link_mode: ActivationFiscalLinkMode, divergences: array<int, array<string, string>>}
     */
    public function effect(
        array $normalized,
        Branch $branch,
        string $branchRole,
    ): array {
        return ActivationExecution::run(function () use ($normalized, $branch, $branchRole) {
            $accessKey = (string) $normalized['document']['access_key'];
            $model = (string) ($normalized['document']['model'] ?? '55');

            $existing = FiscalDocument::query()
                ->where('access_key', $accessKey)
                ->where('model', $model)
                ->first();

            $divergences = $existing ? $this->divergences($existing, $normalized) : [];

            if ($existing !== null) {
                return [
                    'fiscal' => $existing,
                    'link_mode' => ActivationFiscalLinkMode::Reused,
                    'divergences' => $divergences,
                ];
            }

            $fiscal = DB::transaction(function () use ($normalized, $branch, $branchRole, $accessKey, $model) {
                $type = match (true) {
                    $model === '65' => FiscalDocumentType::Nfce,
                    $branchRole === 'issuer' => FiscalDocumentType::Nfe,
                    default => FiscalDocumentType::NfPurchase,
                };

                $partnerId = $this->partnerResolver->resolvePartnerId($normalized, $branchRole);

                $fiscal = FiscalDocument::query()->create([
                    'type' => $type,
                    'status' => 'imported',
                    'record_origin' => RecordOrigin::ActivationImport,
                    'number' => (string) ($normalized['document']['number'] ?? substr($accessKey, -9)),
                    'access_key' => $accessKey,
                    'commercial_document_id' => null,
                    'partner_id' => $partnerId,
                    'branch_id' => $branch->id,
                    'issue_date' => $normalized['document']['issue_date'] ?? null,
                    'model' => $model,
                    'series' => $normalized['document']['series'] ?? null,
                    'fin_nfe' => $normalized['document']['fin_nfe'] ?? null,
                    'subtotal' => $normalized['totals']['subtotal'],
                    'tax_total' => $normalized['totals']['tax_total'],
                    'total' => $normalized['totals']['total'],
                    'gross_amount' => $normalized['totals']['total'],
                    'net_amount' => $normalized['totals']['total'],
                    'tax_snapshot' => [
                        'icms_tot' => $normalized['totals']['icms_tot'] ?? [],
                        'source' => 'activation_import',
                    ],
                    'metadata' => [
                        'nature' => $normalized['document']['nature'] ?? null,
                        'purchase_order_ref' => $normalized['references']['purchase_order_ref'] ?? null,
                    ],
                    'xml_content' => $normalized['extensions']['xml_content'] ?? null,
                    'protocol' => $normalized['document']['protocol'] ?? null,
                    'authorized_at' => ($normalized['document']['protocol'] ?? null) ? now() : null,
                ]);

                foreach ($normalized['items'] as $item) {
                    $fiscalItem = FiscalDocumentItem::query()->create([
                        'fiscal_document_id' => $fiscal->id,
                        'product_id' => null,
                        'description' => $item['description'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'total' => $item['total'],
                        'cfop' => $item['cfop'],
                        'ncm' => $item['ncm'],
                        'cst_icms' => $item['cst_icms'] ?? null,
                        'u_trib' => $item['u_trib'] ?? null,
                        'q_trib' => $item['q_trib'] ?? null,
                    ]);

                    foreach ($item['taxes'] ?? [] as $tax) {
                        FiscalDocumentTax::query()->create([
                            'fiscal_document_item_id' => $fiscalItem->id,
                            'tax_code' => FiscalDocumentTaxCode::forStorage($tax['tax_code'] ?? null),
                            'base_amount' => $tax['base_amount'],
                            'rate' => $tax['rate'],
                            'amount' => $tax['amount'],
                            'groups' => $tax['groups'] ?? [],
                        ]);
                    }
                }

                return $fiscal->fresh(['items.taxes']);
            });

            return [
                'fiscal' => $fiscal,
                'link_mode' => ActivationFiscalLinkMode::Created,
                'divergences' => [],
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return list<array<string, string>>
     */
    private function divergences(FiscalDocument $existing, array $normalized): array
    {
        $rows = [];

        foreach ([
            'total' => 2,
            'subtotal' => 2,
            'tax_total' => 2,
        ] as $field => $scale) {
            $left = $field === 'tax_total'
                ? (string) $existing->tax_total
                : (string) $existing->{$field};

            $right = (string) ($normalized['totals'][$field] ?? '0');

            if (! DecimalScale::same($left, $right, $scale)) {
                $rows[] = [
                    'field' => $field,
                    'existing' => $left,
                    'file' => $right,
                ];
            }
        }

        return $rows;
    }
}
