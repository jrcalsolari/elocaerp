<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Services\Activation\Contracts\ActivationDocumentNormalizer;
use App\Support\Activation\ActivationXmlDocumentClassifier;
use App\Support\Activation\ActivationXmlLoader;
use App\Support\Activation\LegacyParserDecimal;
use SimpleXMLElement;

final class ActivationCteNormalizer implements ActivationDocumentNormalizer
{
    public function supportsXmlKind(string $kind): bool
    {
        return $kind === ActivationXmlDocumentClassifier::KIND_CTE
            && config('activation.parsers.cte', true);
    }

    /**
     * @return array<string, mixed>
     */
    public function normalize(string $xmlContent): array
    {
        ActivationXmlLoader::assertSafe($xmlContent);

        $xml = new SimpleXMLElement($xmlContent);

        $accessKey = $this->accessKeyFromXml($xml);
        $ide = $this->firstNode($xml, 'ide');
        $number = $ide !== null ? $this->localText($ide, 'nCT') : '';
        $series = $ide !== null ? $this->localText($ide, 'serie') : '';
        $issueDate = $ide !== null ? $this->localText($ide, 'dhEmi') : null;
        $tpCte = $ide !== null ? $this->localText($ide, 'tpCTe') : '0';

        $emit = $this->participant($xml, 'emit', 'issuer');
        $dest = $this->participant($xml, 'dest', 'recipient');
        $rem = $this->participant($xml, 'rem', 'sender');

        $vPrest = LegacyParserDecimal::money(
            $this->localText($this->firstNode($xml, 'vPrest') ?? $xml, 'vTPrest') ?? '0',
        );

        $icmsAmount = LegacyParserDecimal::money(
            $this->localText($this->firstNode($xml, 'ICMS') ?? $xml, 'vICMS') ?? '0',
        );

        return [
            'schema' => 'normalized_fiscal_file',
            'version' => 1,
            'document' => [
                'document_kind' => 'cte',
                'access_key' => $accessKey,
                'number' => (string) $number,
                'series' => (string) $series,
                'model' => '57',
                'nature' => 'Prestação de serviço de transporte',
                'fin_nfe' => '1',
                'tp_nf' => $tpCte === '0' ? '1' : '0',
                'tp_cte' => (string) $tpCte,
                'issue_date' => $issueDate !== null ? substr($issueDate, 0, 10) : null,
            ],
            'participants' => [
                'issuer' => $emit,
                'recipient' => $dest['document'] !== '' ? $dest : $rem,
                'sender' => $rem,
            ],
            'items' => [[
                'item_number' => 1,
                'supplier_code' => '',
                'barcode' => '',
                'description' => 'Frete CT-e',
                'ncm' => '',
                'cfop' => '',
                'unit' => 'SV',
                'quantity' => '1.0000',
                'unit_price' => $vPrest,
                'total' => $vPrest,
                'u_trib' => 'SV',
                'q_trib' => '1.0000',
                'taxes' => [[
                    'tax_code' => 'ICMS',
                    'base_amount' => $vPrest,
                    'rate' => '0.0000',
                    'amount' => $icmsAmount,
                    'groups' => [],
                ]],
                'is_service' => true,
            ]],
            'totals' => [
                'subtotal' => $vPrest,
                'nf_total' => $vPrest,
            ],
            'payments' => ['methods' => []],
            'installments' => [],
            'taxes' => [
                'icms' => ['amount' => $icmsAmount],
            ],
            'references' => $this->referencedNfeKeys($xml),
        ];
    }

    private function accessKeyFromXml(SimpleXMLElement $xml): string
    {
        $inf = $this->firstNode($xml, 'infCte');

        if ($inf === null) {
            throw new \InvalidArgumentException('CT-e sem infCte.');
        }

        $id = (string) ($inf['Id'] ?? '');

        if (str_starts_with($id, 'CTe') && strlen($id) === 47) {
            return substr($id, 3);
        }

        $prot = $this->localText($xml, 'chCTe');

        if ($prot !== null && strlen($prot) === 44) {
            return $prot;
        }

        throw new \InvalidArgumentException('Chave do CT-e não encontrada.');
    }

    /**
     * @return list<string>
     */
    private function referencedNfeKeys(SimpleXMLElement $xml): array
    {
        $keys = [];
        $nodes = $xml->xpath('//*[local-name()="chNFe"]') ?: [];

        foreach ($nodes as $node) {
            $value = preg_replace('/\D/', '', (string) $node);

            if (strlen($value) === 44) {
                $keys[] = $value;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return array<string, mixed>
     */
    private function participant(SimpleXMLElement $xml, string $localName, string $role): array
    {
        $node = $this->firstNode($xml, $localName);

        if ($node === null) {
            return ['role' => $role, 'name' => '—', 'document' => ''];
        }

        return [
            'role' => $role,
            'name' => $this->localText($node, 'xNome') ?? '—',
            'document' => $this->localText($node, 'CNPJ')
                ?? $this->localText($node, 'CPF')
                ?? '',
        ];
    }

    private function firstNode(SimpleXMLElement $xml, string $localName): ?SimpleXMLElement
    {
        $nodes = $xml->xpath('//*[local-name()="'.$localName.'"]');

        return ($nodes !== false && isset($nodes[0])) ? $nodes[0] : null;
    }

    private function localText(SimpleXMLElement $context, string $localName): ?string
    {
        $nodes = $context->xpath('./*[local-name()="'.$localName.'"]');

        if ($nodes === false || ! isset($nodes[0])) {
            return null;
        }

        $text = trim((string) $nodes[0]);

        return $text === '' ? null : $text;
    }
}
