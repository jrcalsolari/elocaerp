<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LineReplaceTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Ferramenta PREFERIDA para alterar arquivos existentes: troca as linhas first_line..last_line pelo texto replace. '
            .'search deve conter o conteúdo atual dessas linhas (como visto no ViewFileTool, sem os números). '
            .'Para várias mudanças no mesmo arquivo, edite de baixo para cima ou releia o arquivo entre edições.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->buildOnly()) {
            return $error;
        }

        $path = (string) ($request['path'] ?? '');
        $first = (int) ($request['first_line'] ?? 0);
        $last = (int) ($request['last_line'] ?? 0);

        try {
            $this->run->step('LineReplaceTool', "Editando {$path} (linhas {$first}–{$last})");
            $this->run->draft->replaceLines($path, (string) ($request['search'] ?? ''), $first, $last, (string) ($request['replace'] ?? ''));
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json(['ok' => true, 'path' => $path, 'total_lines' => $this->run->draft->listing()[$path] ?? null]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('Caminho relativo, ex.: Page.tsx.')->required(),
            'search' => $schema->string()->description('Conteúdo atual das linhas a trocar.')->required(),
            'first_line' => $schema->integer()->description('Primeira linha a trocar (1-based).')->required(),
            'last_line' => $schema->integer()->description('Última linha a trocar (inclusiva).')->required(),
            'replace' => $schema->string()->description('Novo conteúdo para essas linhas (pode ter mais ou menos linhas; vazio apaga).')->required(),
        ];
    }
}
