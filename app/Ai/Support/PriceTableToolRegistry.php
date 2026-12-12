<?php

namespace App\Ai\Support;

use App\Ai\Catalog\PriceTableAgentSchema;
use App\Ai\Tools\PriceTables\CreatePriceTableTool;
use App\Ai\Tools\PriceTables\DeletePriceTableTool;
use App\Ai\Tools\PriceTables\GetPriceTableSchemaTool;
use App\Ai\Tools\PriceTables\GetPriceTableTool;
use App\Ai\Tools\PriceTables\QueryPriceTablesTool;
use App\Ai\Tools\PriceTables\UpdatePriceTableTool;
use App\Ai\Tools\PriceTables\UpsertPriceTableItemsTool;
use App\Services\Commercial\PriceTableService;
use Laravel\Ai\Contracts\Tool;

class PriceTableToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetPriceTableSchemaTool(app(PriceTableAgentSchema::class)),
            new QueryPriceTablesTool,
            new GetPriceTableTool($context),
            new CreatePriceTableTool(
                app(PriceTablePayloadValidator::class),
                app(PriceTableService::class),
            ),
            new UpdatePriceTableTool(
                $context,
                app(PriceTablePayloadValidator::class),
                app(PriceTableService::class),
            ),
            new UpsertPriceTableItemsTool(
                $context,
                app(PriceTableService::class),
            ),
            new DeletePriceTableTool($context),
        ];
    }
}
