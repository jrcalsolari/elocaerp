<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Runtime\AgentRun;
use App\Construtor\Runtime\PageVerifier;
use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use App\Support\Runtime\LambdaRuntime;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CheckPageTool implements Tool
{
    use RunsInAgentTurn {
        RunsInAgentTurn::__construct as private initRun;
    }

    public function __construct(AgentRun $run, private readonly PageVerifier $verifier)
    {
        $this->initRun($run);
    }

    public function description(): Stringable|string
    {
        return 'Compila e valida o rascunho da tela (segurança, imports, APIs permitidas, esbuild, QA). '
            .'OBRIGATÓRIO depois de editar e antes de responder: só telas aprovadas aqui vão para o preview do usuário. '
            .'Corrija cada erro (arquivo:linha) e rode de novo. Avisos são melhorias recomendadas.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($this->run->isPlanMode()) {
            return $this->json(['error' => 'Modo plano: não há rascunho para verificar.']);
        }

        $this->run->step('CheckPageTool', 'Compilando e validando a tela');
        $result = $this->verifier->verify($this->run);

        /** Compilador fora do ar não é erro da tela: editar o código não resolve e só gasta o turno. */
        if (! $result['valid'] && LambdaRuntime::isCompileInfraFailure($result['errors'])) {
            $this->run->step('CheckPageTool', 'Compilador indisponível no servidor');

            return $this->json($result + [
                'infrastructure_failure' => true,
                'instruction' => 'O código da tela não tem culpa: o compilador do servidor está indisponível. Não edite a tela por causa disso; '
                    .'encerre o turno dizendo ao usuário que a compilação está fora do ar no momento.',
            ]);
        }

        if (! $result['valid']) {
            $this->run->step('CheckPageTool', 'Corrigindo '.count($result['errors']).' problema(s) encontrado(s)');
        }

        return $this->json($result + ['changed_files' => $this->run->draft->changedPaths()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
