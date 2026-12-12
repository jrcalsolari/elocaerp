<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class WriteFileTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Cria um arquivo novo (ou reescreve um arquivo inteiro) com o conteúdo completo. '
            .'Para mudanças em arquivo existente prefira LineReplaceTool. Telas grandes: separe em components/*.tsx e importe com caminho relativo (./components/X).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->buildOnly()) {
            return $error;
        }

        $path = (string) ($request['path'] ?? '');

        try {
            $existed = $this->run->draft->exists($path);
            $this->run->step('WriteFileTool', ($existed ? 'Reescrevendo ' : 'Criando ').$path);
            $this->run->draft->write($path, (string) ($request['content'] ?? ''));
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json(['ok' => true, 'path' => $path, 'total_lines' => $this->run->draft->listing()[$path] ?? null]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('Caminho relativo, ex.: Page.tsx ou components/Resumo.tsx.')->required(),
            'content' => $schema->string()->description('Conteúdo completo do arquivo.')->required(),
        ];
    }
}
