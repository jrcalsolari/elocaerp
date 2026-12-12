<?php

declare(strict_types=1);

namespace App\Services\Activation;

final class ActivationNfseLayoutDetector
{
    public const LAYOUT_ABRASF_204 = 'abrasf_2.04';

    public const LAYOUT_DPS_NACIONAL = 'nfse_nacional_dps';

    public const LAYOUT_GENERIC = 'generic';

    public function detect(string $xmlContent): string
    {
        $snippet = substr($xmlContent, 0, 16000);

        if (preg_match('/<(?:[\w:]+:)?CompNfse\b/i', $snippet) === 1
            || preg_match('/<PrestadorServico>/i', $snippet) === 1
            || preg_match('/<(?:[\w:]+:)?InfNfse\b/i', $snippet) === 1) {
            return self::LAYOUT_ABRASF_204;
        }

        if (preg_match('/<(?:[\w:]+:)?DPS\b/i', $snippet) === 1
            || preg_match('/<(?:[\w:]+:)?infNFSe\b/i', $snippet) === 1) {
            return self::LAYOUT_DPS_NACIONAL;
        }

        return self::LAYOUT_GENERIC;
    }
}
