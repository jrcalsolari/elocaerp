<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Services\Activation\Contracts\ActivationDocumentNormalizer;
use App\Support\Activation\ActivationXmlDocumentClassifier;
use InvalidArgumentException;

final class ActivationDocumentNormalizerRegistry
{
    /**
     * @param  list<ActivationDocumentNormalizer>  $normalizers
     */
    public function __construct(
        private readonly ActivationNfeNormalizer $nfe,
        private readonly ActivationNfseNormalizer $nfse,
        private readonly ActivationCteNormalizer $cte,
        private readonly ActivationMdfeNormalizer $mdfe,
    ) {}

    public function forXmlKind(string $kind): ActivationDocumentNormalizer
    {
        $normalizer = match ($kind) {
            ActivationXmlDocumentClassifier::KIND_NFE,
            ActivationXmlDocumentClassifier::KIND_NFCE => $this->nfe,
            ActivationXmlDocumentClassifier::KIND_NFSE => $this->nfse,
            ActivationXmlDocumentClassifier::KIND_CTE => $this->cte,
            ActivationXmlDocumentClassifier::KIND_MDFE => $this->mdfe,
            default => null,
        };

        if ($normalizer === null || ! $normalizer->supportsXmlKind($kind)) {
            throw new InvalidArgumentException('Normalizer indisponível para o tipo '.$kind.'.');
        }

        return $normalizer;
    }
}
