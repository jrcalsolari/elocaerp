<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Services\Activation\Contracts\ActivationDocumentNormalizer;
use App\Services\Fiscal\PurchaseXmlImportService;
use App\Support\Activation\ActivationFreightModeLabels;
use App\Support\Activation\ActivationXmlDocumentClassifier;
use App\Support\Activation\ActivationXmlLoader;
use App\Support\Activation\ActivationXmlSignatureInspector;
use App\Support\Activation\LegacyParserDecimal;
use App\Support\Fiscal\FiscalDocumentTaxCode;

final class ActivationNfeNormalizer implements ActivationDocumentNormalizer
{
    public function __construct(
        private readonly PurchaseXmlImportService $xmlImport,
    ) {}

    public function supportsXmlKind(string $kind): bool
    {
        return in_array($kind, [
            ActivationXmlDocumentClassifier::KIND_NFE,
            ActivationXmlDocumentClassifier::KIND_NFCE,
        ], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function normalize(string $xmlContent): array
    {
        ActivationXmlLoader::assertSafe($xmlContent);

        $parsed = $this->xmlImport->parse($xmlContent);

        $items = array_map(function (array $item): array {
            $taxes = [];

            foreach ($item['taxes'] ?? [] as $tax) {
                $taxes[] = [
                    'tax_code' => FiscalDocumentTaxCode::forStorage($tax['tax_code'] ?? null),
                    'base_amount' => LegacyParserDecimal::money($tax['base_amount'] ?? '0'),
                    'rate' => LegacyParserDecimal::rate($tax['rate'] ?? '0'),
                    'amount' => LegacyParserDecimal::money($tax['amount'] ?? '0'),
                    'groups' => $tax['groups'] ?? [],
                ];
            }

            return [
                'item_number' => (int) ($item['item_number'] ?? 0),
                'supplier_code' => (string) ($item['supplier_code'] ?? ''),
                'barcode' => (string) ($item['barcode'] ?? ''),
                'description' => (string) ($item['description'] ?? ''),
                'ncm' => (string) ($item['ncm'] ?? ''),
                'cfop' => (string) ($item['cfop'] ?? ''),
                'unit' => (string) ($item['unit'] ?? ''),
                'quantity' => LegacyParserDecimal::quantity($item['quantity'] ?? '0'),
                'unit_price' => LegacyParserDecimal::money($item['unit_price'] ?? '0'),
                'total' => LegacyParserDecimal::money($item['total'] ?? '0'),
                'u_trib' => (string) ($item['u_trib'] ?? ''),
                'q_trib' => LegacyParserDecimal::quantity($item['q_trib'] ?? '0'),
                'taxes' => $taxes,
                'cst_icms' => $item['cst_icms'] ?? null,
                'icms_variant' => $item['icms_variant'] ?? null,
            ];
        }, $parsed['items'] ?? []);

        $installments = array_map(fn (array $row): array => [
            'number' => (string) ($row['number'] ?? ''),
            'due_date' => $row['due_date'] ?? null,
            'amount' => LegacyParserDecimal::money($row['amount'] ?? '0'),
        ], $parsed['installments'] ?? []);

        $icmsTot = $parsed['icms_tot'] ?? [];
        $model = (string) ($parsed['model'] ?? '55');
        $documentKind = $model === '65' ? 'nfce' : 'nfe';
        $carrier = is_array($parsed['carrier'] ?? null) ? $parsed['carrier'] : null;
        $modFrete = $carrier['freight_mode'] ?? '';

        return [
            'schema' => 'normalized_fiscal_file',
            'version' => 1,
            'document' => [
                'document_kind' => $documentKind,
                'access_key' => (string) $parsed['access_key'],
                'number' => (string) ($parsed['nfe_number'] ?? ''),
                'series' => (string) ($parsed['series'] ?? ''),
                'model' => $model,
                'nature' => (string) ($parsed['nature'] ?? ''),
                'fin_nfe' => (string) ($parsed['fin_nfe'] ?? ''),
                'tp_nf' => (string) ($parsed['tp_nf'] ?? '1'),
                'issue_date' => $parsed['issue_date'] instanceof \DateTimeInterface
                    ? $parsed['issue_date']->format('Y-m-d')
                    : null,
                'protocol' => $parsed['protocol'] ?? null,
            ],
            'participants' => [
                'issuer' => $this->normalizeParticipant($parsed['issuer'] ?? []),
                'recipient' => $this->normalizeParticipant($parsed['recipient'] ?? []),
                'carrier' => is_array($parsed['carrier'] ?? null)
                    ? $this->normalizeParticipant($parsed['carrier'])
                    : null,
            ],
            'items' => $items,
            'transport' => [
                'mod_frete' => (string) $modFrete,
                'mod_frete_label' => ActivationFreightModeLabels::label((string) $modFrete),
                'carrier' => $carrier !== null
                    ? [
                        'document' => (string) ($carrier['document'] ?? ''),
                        'name' => (string) ($carrier['name'] ?? ''),
                        'state' => (string) ($carrier['state'] ?? ''),
                        'city' => (string) ($carrier['city'] ?? ''),
                    ]
                    : null,
            ],
            'totals' => [
                'subtotal' => LegacyParserDecimal::money($parsed['subtotal'] ?? '0'),
                'tax_total' => LegacyParserDecimal::money($parsed['tax_total'] ?? '0'),
                'total' => LegacyParserDecimal::money($parsed['total'] ?? '0'),
                'freight_amount' => LegacyParserDecimal::money($parsed['freight_amount'] ?? '0'),
                'insurance' => LegacyParserDecimal::money($parsed['insurance_amount'] ?? '0'),
                'other' => LegacyParserDecimal::money($parsed['other_amount'] ?? '0'),
                'ii' => LegacyParserDecimal::money($parsed['ii_amount'] ?? '0'),
                'ipi' => LegacyParserDecimal::money($parsed['ipi_amount'] ?? '0'),
                'discount' => LegacyParserDecimal::money($parsed['discount'] ?? '0'),
                'icms_tot' => $this->normalizeIcmsTot($icmsTot),
            ],
            'payments' => [
                'installments' => $installments,
                'methods' => $parsed['payment_methods'] ?? [],
            ],
            'references' => [
                'purchase_order_ref' => (string) ($parsed['purchase_order_ref'] ?? ''),
                'referenced_access_keys' => array_values(array_map(
                    static fn (mixed $key): string => (string) $key,
                    $parsed['referenced_access_keys'] ?? [],
                )),
            ],
            'events' => [],
            'extensions' => [
                'xml_content' => $xmlContent,
                'signature' => ActivationXmlSignatureInspector::inspect($xmlContent),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function normalizeParticipant(array $block): array
    {
        $crt = isset($block['crt']) ? (string) $block['crt'] : null;

        return [
            'role' => (string) ($block['role'] ?? ''),
            'document' => (string) ($block['document'] ?? ''),
            'crt' => $crt,
            'tax_regime_label' => $this->crtLabel($crt),
            'name' => (string) ($block['name'] ?? ''),
            'trade_name' => (string) ($block['trade_name'] ?? ''),
            'state_registration' => (string) ($block['state_registration'] ?? ''),
            'email' => (string) ($block['email'] ?? ''),
            'address' => $block['address'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $icmsTot
     * @return array<string, string>
     */
    private function normalizeIcmsTot(array $icmsTot): array
    {
        $out = [];

        foreach ($icmsTot as $key => $value) {
            if (is_numeric($value) || is_string($value)) {
                $out[$key] = LegacyParserDecimal::money($value);
            }
        }

        return $out;
    }

    private function crtLabel(?string $crt): ?string
    {
        return match ($crt) {
            '1' => 'simples_nacional',
            '2' => 'simples_excesso',
            '3' => 'regime_normal',
            default => null,
        };
    }
}
