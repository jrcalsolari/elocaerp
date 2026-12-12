<?php

namespace App\Ai\Catalog;

use App\Enums\PartnerRoleKind;
use App\Services\CustomField\CustomFieldService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Support\Tql\PartnerTqlFields;

/**
 * Schema unificado do assistente de parceiros — gerado das mesmas fontes
 * do cadastro (PartnerFieldCatalog), listagens (PartnerTqlFields) e tools.
 */
final class PartnerAgentSchema
{
    public function __construct(
        private readonly PartnerFieldCatalog $fieldCatalog,
        private readonly PartnerRelationCatalog $relationCatalog,
        private readonly DatabaseSchemaCatalog $databaseSchemaCatalog,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(?PartnerRoleKind $role = null): array
    {
        $roleLabel = $role?->labelSingular() ?? 'Parceiro';

        return [
            'domain' => 'partners',
            'role' => [
                'value' => $role?->value,
                'label' => $roleLabel,
                'flag_column' => $role?->flagColumn(),
            ],
            'fluxo_operacional' => $this->operationalWorkflow(),
            'cadastro' => [
                'fields' => $this->fieldCatalog->build($role),
                'lookups' => $this->fieldCatalog->lookupOptions(),
            ],
            'relacionamentos' => $this->relationCatalog->build(),
            'consulta' => [
                'tql_fields' => $this->tqlFieldsForPrompt(),
                'natural_language_map' => $this->naturalLanguageMap(),
                'examples' => $this->queryExamples($roleLabel),
            ],
            'identificacao_parceiro' => $this->partnerIdentificationGuide(),
            'tools' => $this->toolsGuide(),
            'rules' => $this->businessRules($roleLabel),
            'confirmacao_ui' => $this->confirmationGuide(),
            'database_graph' => $this->databaseSchemaCatalog->resolveGraph('partners'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function section(
        ?PartnerRoleKind $role,
        string $section,
        ?int $graphDepth = null,
        ?string $rootTable = null,
    ): array {
        $databaseGraph = $this->databaseSchemaCatalog->resolveGraph(
            'partners',
            $graphDepth,
            $rootTable !== null ? [$rootTable] : null,
        );

        $full = $this->build($role);
        $full['database_graph'] = $databaseGraph;

        return match ($section) {
            'cadastro' => [
                'domain' => $full['domain'],
                'role' => $full['role'],
                'fluxo_operacional' => $full['fluxo_operacional'],
                'cadastro' => $full['cadastro'],
            ],
            'relacionamentos' => [
                'domain' => $full['domain'],
                'role' => $full['role'],
                'fluxo_operacional' => $full['fluxo_operacional'],
                'relacionamentos' => $full['relacionamentos'],
                'database_graph' => $this->childTablesGraph($full['database_graph']),
            ],
            'database' => [
                'domain' => $full['domain'],
                'database_graph' => $full['database_graph'],
            ],
            'consulta' => [
                'domain' => $full['domain'],
                'role' => $full['role'],
                'consulta' => $full['consulta'],
            ],
            'tools' => [
                'domain' => $full['domain'],
                'tools' => $full['tools'],
            ],
            'rules' => [
                'domain' => $full['domain'],
                'role' => $full['role'],
                'rules' => $full['rules'],
                'confirmacao_ui' => $full['confirmacao_ui'],
            ],
            'identificacao' => [
                'domain' => $full['domain'],
                'role' => $full['role'],
                'identificacao_parceiro' => $full['identificacao_parceiro'],
            ],
            default => $full,
        };
    }

    /**
     * Subgrafo DB das tabelas filhas diretas do domínio parceiros (depth 1).
     *
     * @param  array<string, mixed>  $graph
     * @return array<string, mixed>
     */
    private function childTablesGraph(array $graph): array
    {
        $root = $graph['root_tables'][0] ?? 'partners';
        $childTables = [];

        foreach ($graph['graph']['edges'] ?? [] as $edge) {
            if (str_starts_with($edge['to'] ?? '', "{$root}.")) {
                $childTable = explode('.', $edge['from'] ?? '')[0] ?? null;

                if ($childTable !== null && $childTable !== $root) {
                    $childTables[$childTable] = $graph['tables'][$childTable] ?? null;
                }
            }
        }

        return [
            'root' => $root,
            'edges' => array_values(array_filter(
                $graph['graph']['edges'] ?? [],
                fn (array $edge) => str_contains($edge['from'] ?? '', 'partner_')
                    || str_contains($edge['to'] ?? '', 'partner_'),
            )),
            'tables' => array_filter($childTables),
        ];
    }

    public function toPrompt(?PartnerRoleKind $role = null): string
    {
        return json_encode($this->build($role), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tqlFieldsForPrompt(): array
    {
        $definitions = app(CustomFieldService::class)->injectTqlFields(
            'partner',
            PartnerTqlFields::definitions(),
        );
        $labels = PartnerTqlFields::labels();
        $schema = SimpleFieldQlSchema::build($definitions);
        $fields = [];

        foreach ($definitions as $key => $definition) {
            $fields[] = [
                'key' => $key,
                'label' => $labels[$key] ?? $key,
                'kind' => $definition['kind'],
                'operators' => $schema['operators'][$key] ?? [],
                'values' => $schema['values'][$key] ?? null,
                'relation' => $definition['relation'] ?? null,
                'aliases' => $this->aliasesForTqlKey($key),
            ];
        }

        return $fields;
    }

    /**
     * @return list<string>
     */
    private function aliasesForTqlKey(string $key): array
    {
        return match ($key) {
            'endereco_city' => ['cidade', 'município', 'municipio'],
            'endereco_state' => ['uf', 'estado'],
            'endereco_zip_code' => ['cep'],
            'endereco_street' => ['logradouro', 'rua'],
            'endereco_neighborhood' => ['bairro'],
            'status' => ['situação', 'situacao', 'ativo', 'inativo'],
            'document' => ['cpf', 'cnpj', 'documento'],
            'legal_name' => ['razão social', 'razao social'],
            'trade_name' => ['fantasia', 'nome fantasia'],
            default => [],
        };
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function naturalLanguageMap(): array
    {
        return [
            'endereco' => [
                'note' => 'Endereço principal = type Principal + is_primary. Cobrança/Entrega/Correspondência são tipos distintos. '
                    .'Cadastro por CNPJ: convenção em relacionamentos.collections.addresses.conventions.cadastro_por_cnpj — interprete a intenção do usuário.',
                'cidade' => 'QueryPartnersTool.city ou TQL endereco_city ~ "Nome"',
                'uf' => 'QueryPartnersTool.state ou TQL endereco_state = "SP"',
                'cep' => 'TQL endereco_zip_code',
                'bairro' => 'TQL endereco_neighborhood ~ "Nome"',
            ],
            'consulta_vs_filtro' => [
                'pergunta_no_chat' => 'QueryPartnersTool — retorna total/registros e você responde no chat',
                'filtrar_tabela' => 'ProposeListFilterTool — só quando pedirem explicitamente filtrar/aplicar na listagem',
            ],
            'identificacao' => [
                'partner_id' => 'SEMPRE UUID — nunca nome, apelido ou CNPJ formatado',
                'busca_por_nome' => 'LookupPartnersTool.search ou QueryPartnersTool.search — nunca em partner_id',
                'parceiro_ativo' => 'Reutilize o partner_id da última operação bem-sucedida na conversa quando o usuário não citar outro parceiro',
                'referencias_implicitas' => '"esse cliente", "dele", "adicionar endereço", "agora o CEP" → parceiro ativo, sem nova busca por nome parcial',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function partnerIdentificationGuide(): array
    {
        return [
            'titulo' => 'Como identificar parceiros e manter contexto entre mensagens',
            'partner_id' => [
                'o_que_e' => 'UUID retornado por tools — ex.: partners[0].id do LookupPartnersTool ou partner_id/applied.partner_id de UpdatePartnerTool',
                'onde_usar' => 'UpdatePartnerTool, DeletePartnerTool, GetPartnerProfileTool, GetPartnerInsightsTool',
                'proibido' => 'Nunca coloque nome, apelido ("Aconfisy"), CNPJ formatado ou texto do usuário em partner_id',
                'busca_por_nome' => 'LookupPartnersTool.search ou QueryPartnersTool.search',
            ],
            'memoria_conversacao' => [
                'regra' => 'O sistema persiste entidades identificadas em conversation.context.entities',
                'variavel_partner' => 'entities.partner.id → use como partner_id em update/delete/profile/insights',
                'quando_popula' => 'Após create/update/delete de parceiro confirmado na UI, ou quando você identificar um parceiro único via lookup',
                'prompt' => 'O prompt do agente inclui "Entidades na conversa" com id/name/document atuais',
                'referencias_implicitas' => [
                    '"agora", "depois", "esse cliente", "adicionar endereço"',
                    '→ use entities.partner.id — não busque de novo por nome parcial',
                ],
            ],
            'fluxos' => [
                'primeira_acao_por_nome' => [
                    '1 LookupPartnersTool(search=termo ou CNPJ)',
                    '2 Se count=1 → partner_id = partners[0].id',
                    '3 Se count>1 → pergunte qual (número ou CNPJ) — "sim" sozinho NÃO escolhe',
                    '4 UpdatePartnerTool(partner_id=UUID, payload=...)',
                ],
                'segunda_acao_mesmo_cliente' => [
                    '1 Reler histórico → copiar partner_id da ação anterior',
                    '2 Se endereço com CEP → LookupCepTool(cep) → montar addresses com dados completos',
                    '3 UpdatePartnerTool(partner_id=MESMO_UUID, payload={addresses:[...]})',
                    '4 GetPartnerProfileTool(partner_id=MESMO_UUID) para confirmar antes de responder ao usuário',
                ],
            ],
            'erros_comuns' => [
                [
                    'sintoma' => 'Parceiro não encontrado ao confirmar na 2ª ação',
                    'causa' => 'partner_id ausente, nome no lugar de UUID, ou UUID de outro registro duplicado',
                    'correcao' => 'Reler histórico; usar exatamente o UUID da 1ª alteração confirmada',
                ],
                [
                    'sintoma' => 'Usuário diz que alteração não apareceu',
                    'causa' => 'Consultou perfil de UUID diferente do que foi alterado (duplicatas)',
                    'correcao' => 'GetPartnerProfileTool no MESMO partner_id usado no UpdatePartnerTool',
                ],
                [
                    'sintoma' => 'Múltiplos registros com mesmo nome',
                    'causa' => 'Cadastros duplicados no banco',
                    'correcao' => 'Desambiguar por CNPJ; manter sempre o mesmo UUID na conversa',
                ],
            ],
            'endereco' => [
                'antes' => 'GetPartnerSchemaTool(section=relacionamentos) + LookupCepTool para cada CEP',
                'payload' => 'addresses[] — type canônico (Cobrança, Principal…), zip_code, street, number, city, state',
                'tipos' => 'Principal=sede, Cobrança=faturamento, Entrega=logística, Correspondência=mailing',
                'comportamento' => 'Endereços novos são mesclados por type (não apagam os demais)',
            ],
            'verificacao' => [
                'apos_update' => 'Leia applied na resposta da tool OU chame GetPartnerProfileTool no mesmo partner_id',
                'sucesso' => 'Só informe sucesso ao usuário se applied/profile confirmar o pedido',
                'warnings' => 'Se houver warnings, explique — não diga que deu certo',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function confirmationGuide(): array
    {
        return [
            'rn_ia_02' => 'Create/update/delete: chame a tool direto — a UI exibe preview e botão Salvar/Cancelar',
            'proibido' => 'Pedir "posso cadastrar?" ou "confirma?" no chat antes de chamar a tool',
            'por_acao' => 'Cada chamada de UpdatePartnerTool gera um painel de confirmação — isso é normal (limite e endereço = 2 painéis)',
            'arguments' => 'Garanta partner_id UUID correto nos arguments ANTES de chamar — erros aparecem só ao confirmar se UUID estiver errado',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function operationalWorkflow(): array
    {
        return [
            'regra_de_ouro' => 'Nunca monte payload de create/update sem consultar o schema na mesma conversa.',
            'primeira_mensagem' => [
                'GetPartnerSchemaTool(section=all) — inclui database_graph com FKs e comentários DB',
            ],
            'antes_de_create_ou_update' => [
                '1 GetPartnerSchemaTool(section=all ou section=database) — consultar database_graph antes de montar payload',
                '2 Identificar partner_id (LookupPartnersTool ou entities.partner.id)',
                '3 Antes de CreatePartnerTool com documento: LookupPartnersTool(search=documento) — se count>=1, UpdatePartnerTool no partner_id existente',
                '4 Dados externos: LookupCnpjTool, LookupCepTool, ResolveLookupsTool',
                '5 Montar payload usando keys do cadastro + tables/columns/graph.edges do database_graph',
                '6 Enums: parsed.enum_values dos comentários DB; tipos de endereço via address_types',
                '7 CreatePartnerTool ou UpdatePartnerTool — UI confirma (RN-IA-02) só se payload válido e documento novo',
            ],
            'enderecos' => [
                'consultar' => 'schema.relacionamentos.collections.addresses + address_types + conventions',
                'cep' => 'LookupCepTool antes de gravar se faltar street/city/state',
                'type' => 'Usar nome canônico (Cobrança, Principal…) — aliases são normalizados no backend',
                'cadastro_cnpj' => 'Convenção (LLM decide): endereço LookupCnpjTool → Principal; extras conforme pedido — ver payload_examples.create_por_cnpj_com_endereco_extra',
            ],
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function queryExamples(string $roleLabel): array
    {
        return [
            [
                'pergunta' => "Quantos {$roleLabel}s na cidade de Itatinga?",
                'tool' => 'QueryPartnersTool',
                'params' => ['city' => 'Itatinga'],
            ],
            [
                'pergunta' => "Quantos {$roleLabel}s inativos?",
                'tool' => 'QueryPartnersTool',
                'params' => ['tql' => 'status = "inactive"'],
            ],
            [
                'pergunta' => 'Filtrar inativos na lista',
                'tool' => 'ProposeListFilterTool',
                'params' => ['tql' => 'status = "inactive"'],
            ],
            [
                'pergunta' => 'Quantas locações tem o cliente X?',
                'tool' => 'LookupPartnersTool → GetPartnerInsightsTool',
                'params' => ['search' => 'X'],
            ],
            [
                'pergunta' => 'Alterar limite do Aconfisy e depois adicionar endereço',
                'tool' => 'LookupPartnersTool → UpdatePartnerTool (limite) → UpdatePartnerTool (endereço, MESMO partner_id)',
                'params' => ['search' => 'Aconfisy ou CNPJ', 'partner_id' => 'UUID da 1ª alteração — nunca repetir "Aconfisy"'],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function toolsGuide(): array
    {
        return [
            [
                'tool' => 'GetPartnerSchemaTool',
                'use_when' => 'OBRIGATÓRIO antes de create/update — schema completo (campos, relacionamentos, TQL, regras). Chame section=all na 1ª mensagem e section=relacionamentos antes de montar addresses/contacts/bank_accounts',
                'params' => [
                    'section' => 'all | database | cadastro | relacionamentos | consulta | tools | rules | identificacao',
                    'depth' => '1-4 (opcional, profundidade do grafo FK)',
                    'root_table' => 'partners (opcional, override da raiz)',
                ],
            ],
            [
                'tool' => 'QueryPartnersTool',
                'use_when' => 'Perguntas, contagens, listagens para responder NO CHAT',
                'params' => [
                    'city' => 'Cidade (endereço principal)',
                    'state' => 'UF (endereço principal)',
                    'search' => 'Nome, documento, e-mail ou cidade',
                    'tql' => 'Filtro TQL — use chaves de consulta.tql_fields',
                    'limit' => 'Máx. registros retornados (padrão 10)',
                ],
                'never' => 'Não altera a listagem da tela',
            ],
            [
                'tool' => 'ProposeListFilterTool',
                'use_when' => 'Usuário pede EXPLICITAMENTE filtrar/refinar a tabela visível',
                'params' => ['tql' => 'Expressão TQL válida'],
                'never' => 'Não use para responder perguntas no chat',
            ],
            [
                'tool' => 'LookupPartnersTool',
                'use_when' => 'Obter UUID antes de update/delete/profile/insights quando souber nome/documento/e-mail',
                'params' => ['search' => 'Termo de busca — NÃO vai em partner_id'],
                'returns' => 'partners[].id é o UUID para partner_id',
            ],
            [
                'tool' => 'GetPartnerProfileTool',
                'use_when' => 'Cadastro completo de um parceiro já identificado',
                'params' => ['partner_id' => 'UUID obrigatório'],
            ],
            [
                'tool' => 'GetPartnerInsightsTool',
                'use_when' => 'Métricas 360° (locações, compras, CR/CP, fiscal)',
                'params' => ['partner_id' => 'UUID obrigatório'],
            ],
            [
                'tool' => 'LookupCnpjTool',
                'use_when' => 'Dados oficiais de CNPJ (ReceitaWS)',
                'params' => ['cnpj' => 'CNPJ'],
            ],
            [
                'tool' => 'LookupCepTool',
                'use_when' => 'Endereço por CEP (ViaCEP)',
                'params' => ['cep' => 'CEP'],
            ],
            [
                'tool' => 'ResolveLookupsTool',
                'use_when' => 'Traduzir nomes de origem/classificação/vendedor para IDs',
            ],
            [
                'tool' => 'CreatePartnerTool',
                'use_when' => 'Cadastrar parceiro NOVO — APÓS GetPartnerSchemaTool e LookupPartnersTool(documento) confirmando que não existe; payload conforme cadastro.fields + relacionamentos',
            ],
            [
                'tool' => 'UpdatePartnerTool',
                'use_when' => 'Alterar cadastro — APÓS GetPartnerSchemaTool; partner_id UUID; payload conforme schema (ex.: credit_limit, addresses com type correto)',
                'params' => [
                    'partner_id' => 'UUID — nunca nome/apelido do usuário',
                    'payload' => 'Campos a alterar (ex.: credit_limit, addresses)',
                ],
            ],
            [
                'tool' => 'DeletePartnerTool',
                'use_when' => 'Excluir parceiro — partner_id UUID obrigatório',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function businessRules(string $roleLabel): array
    {
        return [
            'Use SEMPRE tools para ler/alterar dados — nunca invente números ou cadastros.',
            'OBRIGATÓRIO: GetPartnerSchemaTool(section=all) na 1ª mensagem; section=database ou database_graph antes de create/update.',
            'Tipos de endereço e enums: parsed.enum_values do database_graph + schema.relacionamentos — nunca invente type.',
            'Schema oficial via GetPartnerSchemaTool — seções cadastro, relacionamentos, consulta, tools, rules, identificacao.',
            'Identificação e memória de conversa: consulte identificacao_parceiro no schema (não improvise).',
            'Dados de CNPJ oficiais vêm de LookupCnpjTool (ReceitaWS); CEP via LookupCepTool (ViaCEP).',
            'Antes de CreatePartnerTool: LookupPartnersTool pelo documento — duplicata usa UpdatePartnerTool; CreatePartnerTool também recusa confirmação se documento já existir.',
            'RN-UNQ-PAR-01: CPF/CNPJ único no tenant (exceto parceiros merged). RN-UNQ-PAR-02: documento estrangeiro único quando preenchido. RN-UNQ-PAR-03: e-mail/telefone NÃO são únicos.',
            'Endereços em cadastro por CNPJ: convenção em relacionamentos.addresses.conventions — interprete a intenção; sem merge automático no backend.',
            'CONFIRMAÇÃO ÚNICA: create/update/delete — chame a tool direto; detalhes em confirmacao_ui.',
            'Relações por nome via ResolveLookupsTool — nunca peça UUID ao usuário.',
            "Na tela de {$roleLabel}, cadastro aplica defaults do papel (flag is_*).",
            'Consultas no chat → QueryPartnersTool. Filtro na tabela → ProposeListFilterTool só se pedirem filtrar a lista.',
            'Cidade/UF: QueryPartnersTool.city/state OU TQL endereco_city/endereco_state — nunca "city" ou "state" soltos.',
        ];
    }
}
