<?php

declare(strict_types=1);

namespace App\Support\Activation;

use DOMDocument;
use DOMXPath;

final class ActivationXmlSignatureInspector
{
    /**
     * @return array{present: bool, validated: bool, detail: string}
     */
    public static function inspect(string $xmlContent): array
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument;
            if (! $dom->loadXML($xmlContent, LIBXML_NONET | LIBXML_NOCDATA)) {
                return [
                    'present' => false,
                    'validated' => false,
                    'detail' => 'XML ilegível para inspeção de assinatura.',
                ];
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');
            $nodes = $xpath->query('//ds:Signature');

            if ($nodes === false || $nodes->length === 0) {
                return [
                    'present' => false,
                    'validated' => false,
                    'detail' => 'Nenhum bloco ds:Signature encontrado.',
                ];
            }

            return [
                'present' => true,
                'validated' => false,
                'detail' => 'Assinatura XML presente. A validação criptográfica completa não foi executada nesta importação.',
            ];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
