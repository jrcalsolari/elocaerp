<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Services\Activation\Contracts\ActivationDocumentNormalizer;
use App\Support\Activation\ActivationXmlDocumentClassifier;
use App\Support\Activation\ActivationXmlLoader;
use App\Support\Activation\LegacyParserDecimal;
use App\Support\Brazilian\BrazilianInputNormalizer;
use SimpleXMLElement;

final class ActivationNfseNormalizer implements ActivationDocumentNormalizer
{
    public function __construct(
        private readonly ActivationNfseLayoutDetector $layouts,
    ) {}

    public function supportsXmlKind(string $kind): bool
    {
        return $kind === ActivationXmlDocumentClassifier::KIND_NFSE
            && config('activation.parsers.nfse', true);
    }

    /**
     * @return array<string, mixed>
     */
    public function normalize(string $xmlContent): array
    {
        ActivationXmlLoader::assertSafe($xmlContent);

        $layout = $this->layouts->detect($xmlContent);
        $documentKind = $layout === ActivationNfseLayoutDetector::LAYOUT_DPS_NACIONAL
            ? 'nfse_nacional'
            : 'nfse_municipal';

        $xml = new SimpleXMLElement($xmlContent);
        $xml->registerXPathNamespace('a', $xml->getNamespaces(true)[''] ?? '');

        $number = $this->firstText($xml, ['//Numero', '//nNFSe', '//nDPS']);
        $verification = $this->firstText($xml, ['//CodigoVerificacao', '//cVerif']);
        $issueDate = $this->firstText($xml, ['//DataEmissao', '//dhProc', '//dhEmi']);

        $prestador = $this->participantFromPrefixes($xml, [
            'PrestadorServico',
            'Prestador',
            'prest',
        ], 'issuer');

        $tomador = $this->participantFromPrefixes($xml, [
            'TomadorServico',
            'Tomador',
            'toma',
        ], 'recipient');

        if ($prestador === null) {
            $prestador = $this->blankParticipant('issuer');
        }

        if ($tomador === null) {
            $tomador = $this->blankParticipant('recipient');
        }

        $serviceAmount = LegacyParserDecimal::money(
            $this->firstText($xml, ['//ValorServicos', '//vServ', '//vLiq']) ?? '0',
        );

        $description = $this->firstText($xml, ['//Discriminacao', '//xDescServ']) ?? 'Serviço';
        $serviceCode = $this->firstText($xml, ['//ItemListaServico', '//cTribNac']) ?? '';

        $issuerDigits = BrazilianInputNormalizer::digitsOnly($prestador['document'] ?? null) ?? '';
        $tomadorDigits = BrazilianInputNormalizer::digitsOnly($tomador['document'] ?? null) ?? '';
        $identitySeed = $issuerDigits.':'.$number.':'.$verification;

        return [
            'schema' => 'normalized_fiscal_file',
            'version' => 1,
            'document' => [
                'document_kind' => $documentKind,
                'layout' => $layout,
                'access_key' => hash('sha256', $identitySeed),
                'number' => (string) $number,
                'series' => '',
                'model' => 'nfse',
                'nature' => 'Prestação de serviços',
                'fin_nfe' => '1',
                'tp_nf' => '1',
                'issue_date' => $this->normalizeDate($issueDate),
                'verification_code' => $verification,
            ],
            'participants' => [
                'issuer' => $prestador,
                'recipient' => $tomador,
            ],
            'items' => [[
                'item_number' => 1,
                'supplier_code' => $serviceCode,
                'barcode' => '',
                'description' => $description,
                'ncm' => '',
                'cfop' => '',
                'unit' => 'SV',
                'quantity' => '1.0000',
                'unit_price' => $serviceAmount,
                'total' => $serviceAmount,
                'u_trib' => 'SV',
                'q_trib' => '1.0000',
                'taxes' => [],
                'is_service' => true,
            ]],
            'totals' => [
                'subtotal' => $serviceAmount,
                'nf_total' => $serviceAmount,
            ],
            'payments' => ['methods' => []],
            'installments' => [],
            'taxes' => [
                'iss' => [
                    'amount' => $this->firstText($xml, ['//ValorIss', '//vISS', '//vIss']) ?? '0',
                ],
            ],
            'references' => [],
            'metadata' => [
                'tomador_digits' => $tomadorDigits,
                'prestador_digits' => $issuerDigits,
            ],
        ];
    }

    /**
     * @param  list<string>  $xpaths
     */
    private function firstText(SimpleXMLElement $xml, array $xpaths): ?string
    {
        foreach ($xpaths as $path) {
            $local = ltrim(str_replace('//', '', $path), '/');
            $found = $xml->xpath('//*[local-name()="'.$local.'"]');

            if ($found !== false && isset($found[0])) {
                $text = trim((string) $found[0]);

                if ($text !== '') {
                    return $text;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $needles
     * @return array<string, mixed>|null
     */
    private function participantFromPrefixes(SimpleXMLElement $xml, array $needles, string $role): ?array
    {
        foreach ($needles as $needle) {
            $nodes = $xml->xpath('//*[local-name()="'.$needle.'"]');

            if ($nodes === false || $nodes === []) {
                continue;
            }

            $node = $nodes[0];

            $document = $this->localText($node, 'Cnpj')
                ?? $this->localText($node, 'CNPJ')
                ?? $this->localText($node, 'Cpf')
                ?? $this->localText($node, 'CPF')
                ?? '';
            $name = $this->localText($node, 'RazaoSocial')
                ?? $this->localText($node, 'xNome')
                ?? $this->localText($node, 'Nome')
                ?? '';

            if ($document === '' && $name === '') {
                continue;
            }

            return [
                'role' => $role,
                'name' => $name !== '' ? $name : '—',
                'document' => $document,
            ];
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function blankParticipant(string $role): array
    {
        return [
            'role' => $role,
            'name' => '—',
            'document' => '',
        ];
    }

    private function normalizeDate(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (strlen($value) >= 10) {
            return substr($value, 0, 10);
        }

        return $value;
    }

    private function localText(SimpleXMLElement $context, string $localName): ?string
    {
        $nodes = $context->xpath('.//*[local-name()="'.$localName.'"]');

        if ($nodes === false || ! isset($nodes[0])) {
            return null;
        }

        $text = trim((string) $nodes[0]);

        return $text === '' ? null : $text;
    }
}
