<?php

namespace App\Support\Security;

use DOMDocument;
use InvalidArgumentException;

final class SecureXmlLoader
{
    public const MAX_BYTES = 5_242_880;

    public static function assertSafe(string $xmlContent): void
    {
        if ($xmlContent === '') {
            throw new InvalidArgumentException('XML vazio.');
        }

        if (strlen($xmlContent) > self::MAX_BYTES) {
            throw new InvalidArgumentException('XML excede o tamanho máximo permitido (5 MB).');
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument;
            $loaded = $dom->loadXML($xmlContent, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);

            if (! $loaded) {
                throw new InvalidArgumentException('XML inválido ou malformado.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
