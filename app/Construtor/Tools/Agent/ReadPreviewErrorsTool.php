<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Runtime\PreviewErrorStore;
use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ReadPreviewErrorsTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Lê os erros que o preview do navegador registrou para esta tela (erros de execução do React, falhas de API, console). '
            .'Use quando o usuário disser que algo não funciona, a tela ficou em branco ou pedir para corrigir um erro.';
    }

    public function handle(Request $request): Stringable|string
    {
        $this->run->step('ReadPreviewErrorsTool', 'Lendo os erros do preview');

        return $this->json(['errors' => PreviewErrorStore::recent($this->run->page->id)]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
