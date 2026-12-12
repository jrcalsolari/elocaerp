<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Catalog\ComponentCatalog;
use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListComponentsTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Lista o kit de UI do ERP disponível para telas (componentes de @/Components e utilitários permitidos), com o propósito de cada um. '
            .'Depois use GetComponentDocsTool para ver as props exatas antes de usar.';
    }

    public function handle(Request $request): Stringable|string
    {
        $this->run->step('ListComponentsTool', 'Consultando o kit de componentes');

        $components = array_values(array_map(
            fn (array $item) => ['name' => basename($item['import']), 'import' => $item['import'], 'preferred' => $item['tier'] === 'preferred', 'purpose' => $item['purpose']],
            array_filter(ComponentCatalog::scan(), fn (array $item) => $item['tier'] !== 'shell'),
        ));

        usort($components, fn (array $a, array $b) => [$b['preferred'], $a['name']] <=> [$a['preferred'], $b['name']]);

        return $this->json([
            'barrel' => "import { Metric, Chart, DataTable, … } from '@/Components';",
            'components' => $components,
            'utilities' => GetComponentDocsTool::UTILITIES,
            'allowed_imports' => config('construtor.codegen.allowed_imports', []),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
