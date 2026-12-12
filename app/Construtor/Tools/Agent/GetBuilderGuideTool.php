<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Agents\BuilderGuide;
use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetBuilderGuideTool implements Tool
{
    use RunsInAgentTurn;

    public function description(): Stringable|string
    {
        return 'Guias de técnica do runtime de telas (como buscar dados, montar gráficos, formulários, tabelas, kanban, persistência ext, layout). '
            .'Tópicos: '.implode(', ', array_keys(BuilderGuide::topics())).'. Consulte antes de usar um padrão pela primeira vez.';
    }

    public function handle(Request $request): Stringable|string
    {
        $topics = array_slice(array_values(array_filter(array_map('strval', (array) ($request['topics'] ?? [])))), 0, 4);
        $this->run->step('GetBuilderGuideTool', 'Consultando guias: '.implode(', ', $topics));
        $guides = [];

        foreach ($topics as $topic) {
            $guides[$topic] = BuilderGuide::topic($topic) ?? 'Tópico desconhecido. Opções: '.implode(', ', array_keys(BuilderGuide::topics())).'.';
        }

        return $this->json(['guides' => $guides]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'topics' => $schema->array()->items($schema->string()->enum(array_keys(BuilderGuide::topics())))->description('Até 4 tópicos.')->required(),
        ];
    }
}
