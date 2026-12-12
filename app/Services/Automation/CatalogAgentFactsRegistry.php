<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Automation\Catalog\DefaultAgentsCatalog;

final class CatalogAgentFactsRegistry
{
    /**
     * @return list<string>
     */
    public static function catalogKeys(): array
    {
        return array_keys(DefaultAgentsCatalog::agents());
    }
}
