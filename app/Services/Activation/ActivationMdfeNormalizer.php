<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Services\Activation\Contracts\ActivationDocumentNormalizer;
use App\Support\Activation\ActivationXmlDocumentClassifier;
use App\Support\Activation\ActivationXmlLoader;
use SimpleXMLElement;

final class ActivationMdfeNormalizer implements ActivationDocumentNormalizer
{
    public function supportsXmlKind(string $kind): bool
    {
        return $kind === ActivationXmlDocumentClassifier::KIND_MDFE
            && config('activation.parsers.mdfe', true);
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
        $number = $ide !== null ? $this->localText($ide, 'nMDF') : '';
        $series = $ide !== null ? $this->localText($ide, 'serie') : '';
        $issueDate = $ide !== null ? $this->localText($ide, 'dhEmi') : null;

        $emit = $this->participant($xml, 'emit', 'issuer');

        return [
            'schema' => 'normalized_fiscal_file',
            'version' => 1,
            'document' => [
                'document_kind' => 'mdfe',
                'access_key' => $accessKey,
                'number' => (string) $number,
                'series' => (string) $series,
                'model' => '58',
                'nature' => 'Manifesto eletrônico de documentos fiscais',
                'fin_nfe' => '1',
                'tp_nf' => '1',
                'issue_date' => $issueDate !== null ? substr($issueDate, 0, 10) : null,
            ],
            'participants' => [
                'issuer' => $emit,
                'recipient' => ['role' => 'recipient', 'name' => '—', 'document' => ''],
            ],
            'items' => [],
            'totals' => [
                'subtotal' => '0.00',
                'nf_total' => '0.00',
            ],
            'payments' => ['methods' => []],
            'installments' => [],
            'taxes' => [],
            'references' => $this->referencedNfeKeys($xml),
        ];
    }

    private function accessKeyFromXml(SimpleXMLElement $xml): string
    {
        $inf = $this->firstNode($xml, 'infMDFe');

        if ($inf === null) {
            throw new \InvalidArgumentException('MDF-e sem infMDFe.');
        }

        $id = (string) ($inf['Id'] ?? '');

        if (str_starts_with($id, 'MDFe') && strlen($id) === 48) {
            return substr($id, 4);
        }

        throw new \InvalidArgumentException('Chave do MDF-e não encontrada.');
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
