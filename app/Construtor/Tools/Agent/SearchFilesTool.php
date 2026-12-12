<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchFilesTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Busca um texto ou regex (PCRE, sem delimitadores) nos arquivos da tela e devolve arquivo, linha e trecho. '
            .'Use para achar onde está um componente, rótulo ou função antes de editar.';
    }

    public function handle(Request $request): Stringable|string
    {
        $query = (string) ($request['query'] ?? '');

        if ($query === '') {
            return $this->json(['error' => 'Informe query.']);
        }

        $pattern = '~'.str_replace('~', '\~', $query).'~iu';

        set_error_handler(fn (): bool => true);
        $isValidPattern = preg_match($pattern, '') !== false;
        restore_error_handler();

        if (! $isValidPattern) {
            $pattern = '~'.preg_quote($query, '~').'~iu';
        }

        $this->run->step('SearchFilesTool', 'Procurando "'.mb_strimwidth($query, 0, 40, '…').'"');
        $matches = [];

        foreach ($this->run->draft->files() as $path => $content) {
            foreach (explode("\n", $content) as $index => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $matches[] = ['path' => $path, 'line' => $index + 1, 'text' => mb_strimwidth(trim($line), 0, 200, '…')];
                }

                if (count($matches) >= 60) {
                    break 2;
                }
            }
        }

        return $this->json(['matches' => $matches, 'count' => count($matches)]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Texto ou regex a procurar.')->required(),
        ];
    }
}
