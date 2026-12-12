<?php

namespace App\Ai\Tools\Lookups\Concerns;

use App\Ai\Catalog\LookupAgentCatalog;
use App\Ai\Support\AiAssistantContext;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

trait ResolvesLookupDefinition
{
    /**
     * @return array<string, mixed>
     */
    protected function lookupDefinition(AiAssistantContext $context): array
    {
        $key = $context->lookupAgentKey();

        if ($key === null) {
            throw new InvalidArgumentException('Contexto de lookup inválido.');
        }

        return app(LookupAgentCatalog::class)->get($key);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return class-string<Model>
     */
    protected function modelClass(array $definition): string
    {
        return $definition['model'];
    }
}
