<?php

declare(strict_types=1);

namespace App\Services\Activation\Contracts;

interface ActivationDocumentNormalizer
{
    public function supportsXmlKind(string $kind): bool;

    /**
     * @return array<string, mixed>
     */
    public function normalize(string $xmlContent): array;
}
