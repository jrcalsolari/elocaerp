<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\CockpitContextResolver;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetCurrentContextTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CockpitContextResolver $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna o contexto operacional atual: data/hora (now, date, time), timezone, dia da semana, saudação, nome da assistente, usuário autenticado (nome, e-mail, permissões) e tenant. '
            .'Use no início de perguntas com período relativo ou quando precisar saber "que dia é hoje" antes de ResolveRelativeDateTool. '
            .'Retorno: objeto JSON com now (ISO8601), date (YYYY-MM-DD), agent.name, user.first_name, tenant.name, etc. '
            .'Não retorna dados financeiros — para isso use as tools de indicadores.';
    }

    public function handle(Request $request): Stringable|string
    {
        return $this->json($this->context->resolve($this->user()));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
