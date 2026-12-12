<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SuggestNextStepsTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Registra 2–3 sugestões curtas de próximos ajustes (viram botões no chat). Ex.: "Adicionar filtro por filial". Chame no fim do turno.';
    }

    public function handle(Request $request): Stringable|string
    {
        $this->run->suggest(array_map('strval', (array) ($request['suggestions'] ?? [])));

        return $this->json(['ok' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'suggestions' => $schema->array()->items($schema->string())->description('2–3 sugestões curtas, no imperativo.')->required(),
        ];
    }
}
