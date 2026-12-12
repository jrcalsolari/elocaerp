<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListPageFilesTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Lista os arquivos da tela (caminho relativo → nº de linhas). Page.tsx é a entrada (export default). Tela nova começa vazia.';
    }

    public function handle(Request $request): Stringable|string
    {
        $this->run->step('ListPageFilesTool', 'Conferindo os arquivos da tela');

        return $this->json(['files' => $this->run->draft->listing()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
