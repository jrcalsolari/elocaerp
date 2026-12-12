<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteFileTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Apaga um arquivo auxiliar da tela (Page.tsx não pode ser apagado). Lembre de remover os imports dele.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->buildOnly()) {
            return $error;
        }

        $path = (string) ($request['path'] ?? '');

        try {
            $this->run->step('DeleteFileTool', 'Removendo '.$path);
            $this->run->draft->delete($path);
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json(['ok' => true]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('Caminho relativo do arquivo.')->required(),
        ];
    }
}
