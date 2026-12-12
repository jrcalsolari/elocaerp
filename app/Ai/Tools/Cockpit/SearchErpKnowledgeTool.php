<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\Knowledge\ErpKnowledgeBase;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchErpKnowledgeTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ErpKnowledgeBase $knowledge,
    ) {}

    public function description(): Stringable|string
    {
        return 'Base de conhecimento do ERP: como o sistema funciona e como usar. Use para perguntas de "como faço…", "onde fica / onde cadastro…", '
            .'"o que é…", "quais os status/etapas de…", "o que acontece quando…", regras de negócio, conceitos fiscais e fluxos. '
            .'Retorna menu (caminho real no menu lateral, ex.: "Operação › Logística › Retornos de locação") e sections (trechos da documentação funcional). '
            .'Use palavras-chave do domínio na query (ex.: "retorno de locação vistoria" em vez de "devolver"); se o resultado for fraco, tente outra formulação. '
            .'Não serve para números ou registros: para dados use QueryBusinessDataTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('cockpit.view')) {
            return $error;
        }

        $query = trim((string) $request->string('query'));

        if ($query === '') {
            return $this->json(['error' => 'Informe query.']);
        }

        $result = $this->knowledge->search($query, max(1, min(6, (int) $request->integer('limit', 4))));

        if ($result['menu'] === [] && $result['sections'] === []) {
            return $this->json(['menu' => [], 'sections' => [], 'hint' => 'Nada encontrado. Tente sinônimos do domínio (locação, retorno, vistoria, título, baixa, chamado, NFS-e…).']);
        }

        return $this->json($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Pergunta ou palavras-chave do domínio.')->required(),
            'limit' => $schema->integer()->description('Quantidade de trechos (1–6, padrão 4).'),
        ];
    }
}
