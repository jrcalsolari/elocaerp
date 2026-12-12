<?php

namespace App\Ai\Tools\CommercialDocuments;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CommercialDocumentScreens;

/**
 * Tipo de documento da tela e permissão de visualização correspondente.
 */
trait ResolvesCommercialDocumentScope
{
    protected function screenType(AiAssistantContext $context): string
    {
        return $context->commercialDocumentType()?->value ?? 'rental';
    }

    protected function permissionForType(string $type): string
    {
        return CommercialDocumentScreens::viewPermission($type);
    }
}
