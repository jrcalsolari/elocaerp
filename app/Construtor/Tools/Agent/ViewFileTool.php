<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ViewFileTool implements Tool
{
    use RunsInAgentTurn;

    private const MAX_LINES = 600;

    public function description(): Stringable|string
    {
        return 'Lê um arquivo da tela com números de linha ("12| código"). Use antes de editar, para saber as linhas exatas. '
            .'Arquivos grandes: informe start_line/end_line.';
    }

    public function handle(Request $request): Stringable|string
    {
        $path = (string) ($request['path'] ?? 'Page.tsx');

        try {
            $lines = explode("\n", $this->run->draft->read($path));
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        $this->run->step('ViewFileTool', 'Lendo '.$path);

        $start = max(1, (int) ($request['start_line'] ?? 1));
        $end = min(count($lines), (int) ($request['end_line'] ?? ($start + self::MAX_LINES - 1)), $start + self::MAX_LINES - 1);
        $numbered = [];

        for ($line = $start; $line <= $end; $line++) {
            $numbered[] = $line.'| '.$lines[$line - 1];
        }

        return $this->json([
            'path' => $path,
            'total_lines' => count($lines),
            'start_line' => $start,
            'end_line' => $end,
            'content' => implode("\n", $numbered),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('Caminho relativo, ex.: Page.tsx.')->required(),
            'start_line' => $schema->integer()->description('Primeira linha (padrão 1).'),
            'end_line' => $schema->integer()->description('Última linha (padrão: até 600 linhas).'),
        ];
    }
}
