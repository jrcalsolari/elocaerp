<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * No modo plano, passa para a construção quando o usuário aprovou o plano em texto
 * ("pode montar", "ok, faz") ou pediu explicitamente para construir sem plano.
 */
class StartBuildTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Use quando o usuário APROVOU o plano proposto (ex.: "pode montar", "ok", "manda ver") ou pediu explicitamente para construir sem plano. '
            .'Encerra o modo plano e inicia a construção. Não use se ele pediu mudanças no plano: nesse caso proponha um plano revisado.';
    }

    public function handle(Request $request): Stringable|string
    {
        $this->run->requestBuild();

        return $this->json(['ok' => true, 'message' => 'Construção iniciada. Encerre este turno sem mais texto.']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
