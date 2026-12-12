<?php

namespace App\Construtor\Validation;

/**
 * Verifica se o pedido do usuário foi refletido no schema (evita applied=true falso).
 */
class SchemaIntentValidator
{
    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public function validate(string $userMessage, array $schema): array
    {
        if ($this->isAlreadySatisfied($userMessage, $schema)) {
            return [];
        }

        return array_merge(
            $this->missingRowActionErrors($userMessage, $schema),
            $this->missingDeleteConfirmErrors($userMessage, $schema),
        );
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public function missingRowActionErrors(string $userMessage, array $schema): array
    {
        $message = mb_strtolower($userMessage);
        $errors = [];

        if ($this->mentionsRowEdit($message) && ! $this->schemaHasEditRow($schema)) {
            $errors[] = 'Pedido de editar na tabela: inclua coluna type actions com action editRow e form.id oculto.';
        }

        if ($this->mentionsRowDelete($message) && ! $this->schemaHasRowDelete($schema)) {
            $errors[] = 'Pedido de excluir na tabela: inclua coluna type actions com botão DELETE e action.confirm.';
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function missingDeleteConfirmErrors(string $userMessage, array $schema): array
    {
        $message = mb_strtolower($userMessage);

        if ($this->mentionsDeleteConfirmation($message) && ! $this->schemaHasDeleteConfirm($schema)) {
            return ['Pedido de confirmação ao excluir: inclua coluna type actions com botão DELETE e action.confirm.'];
        }

        return [];
    }

    /**
     * Pedido já refletido no schema atual — não precisa chamar a IA.
     *
     * @param  array<string, mixed>  $schema
     */
    public function isAlreadySatisfied(string $userMessage, array $schema): bool
    {
        $message = mb_strtolower($userMessage);

        if ($this->mentionsDeleteConfirmation($message)) {
            return $this->schemaHasDeleteConfirm($schema);
        }

        $wantsEdit = $this->mentionsRowEdit($message);
        $wantsDelete = $this->mentionsRowDelete($message);

        if ($wantsEdit && $wantsDelete) {
            return $this->schemaHasEditRow($schema) && $this->schemaHasRowDelete($schema);
        }

        if ($wantsEdit) {
            return $this->schemaHasEditRow($schema);
        }

        if ($wantsDelete) {
            return $this->schemaHasRowDelete($schema);
        }

        return false;
    }

    public function alreadySatisfiedMessage(string $userMessage): string
    {
        $message = mb_strtolower($userMessage);

        if ($this->mentionsDeleteConfirmation($message)) {
            return 'A confirmação antes de excluir já está ativa na coluna Ações. Clique em Excluir em qualquer linha para testar.';
        }

        if ($this->mentionsRowEdit($message) && $this->mentionsRowDelete($message)) {
            return 'As opções de editar e excluir já estão na coluna Ações da tabela.';
        }

        if ($this->mentionsRowEdit($message)) {
            return 'A opção de editar na tabela já está configurada na coluna Ações.';
        }

        if ($this->mentionsRowDelete($message)) {
            return 'A opção de excluir na tabela já está configurada na coluna Ações.';
        }

        return 'Essa funcionalidade já está presente na tela.';
    }

    public function wantsRowActions(string $message): bool
    {
        $message = mb_strtolower($message);

        return $this->mentionsRowEdit($message) || $this->mentionsRowDelete($message) || $this->mentionsDeleteConfirmation($message);
    }

    /**
     * @return array<string, string>|null
     */
    public function detectEntity(string $message): ?array
    {
        $message = mb_strtolower($message);

        if (preg_match('/disponibilidade/u', $message)) {
            return [
                'path' => '/api/v1/availability/calendar',
                'label' => 'Disponibilidade',
                'plural' => 'Disponibilidade',
                'role' => 'availability',
            ];
        }

        if (
            preg_match('/\bretornos?\b/u', $message)
            && (str_contains($message, 'locação') || str_contains($message, 'locacao') || str_contains($message, 'locações'))
        ) {
            return [
                'path' => '/api/v1/rental-returns',
                'label' => 'Retorno',
                'plural' => 'Retornos',
                'role' => 'returns',
            ];
        }

        if (
            (preg_match('/\bvisitas?\b/u', $message) || str_contains($message, 'field/visits'))
            && ! str_contains($message, 'vistoria')
            && ! str_contains($message, 'ordem de serviço')
            && ! str_contains($message, 'ordens de serviço')
            && ! preg_match('/\bo\.s\./u', $message)
        ) {
            return [
                'path' => '/api/v1/field/visits',
                'label' => 'Visita',
                'plural' => 'Visitas de campo',
                'role' => 'field',
            ];
        }

        $map = [
            'contas a receber' => ['path' => '/api/v1/financial-titles', 'label' => 'Título', 'plural' => 'Contas a receber', 'role' => 'financial', 'type' => 'receivable'],
            'contas a pagar' => ['path' => '/api/v1/financial-titles', 'label' => 'Título', 'plural' => 'Contas a pagar', 'role' => 'financial', 'type' => 'payable'],
            'ordem de serviço' => ['path' => '/api/v1/commercial-documents', 'label' => 'O.S.', 'plural' => 'Ordens de serviço', 'role' => 'commercial', 'type' => 'service_order'],
            'ordens de serviço' => ['path' => '/api/v1/commercial-documents', 'label' => 'O.S.', 'plural' => 'Ordens de serviço', 'role' => 'commercial', 'type' => 'service_order'],
            'serviço de campo' => ['path' => '/api/v1/field/visits', 'label' => 'Visita', 'plural' => 'Visitas de campo', 'role' => 'field'],
            'visitas de campo' => ['path' => '/api/v1/field/visits', 'label' => 'Visita', 'plural' => 'Visitas de campo', 'role' => 'field'],
            'visita de campo' => ['path' => '/api/v1/field/visits', 'label' => 'Visita', 'plural' => 'Visitas de campo', 'role' => 'field'],
            'fluxo de caixa' => ['path' => '/api/v1/cash-flow', 'label' => 'Movimento', 'plural' => 'Fluxo de caixa', 'role' => 'cash_flow'],
            'cash flow' => ['path' => '/api/v1/cash-flow', 'label' => 'Movimento', 'plural' => 'Fluxo de caixa', 'role' => 'cash_flow'],
            'movimentação de estoque' => ['path' => '/api/v1/stock-movements', 'label' => 'Movimentação', 'plural' => 'Movimentações', 'role' => 'stock_movements'],
            'movimentações de estoque' => ['path' => '/api/v1/stock-movements', 'label' => 'Movimentação', 'plural' => 'Movimentações', 'role' => 'stock_movements'],
            'reserva operacional' => ['path' => '/api/v1/operational-commitments', 'label' => 'Compromisso', 'plural' => 'Reservas', 'role' => 'commitments'],
            'compromisso operacional' => ['path' => '/api/v1/operational-commitments', 'label' => 'Compromisso', 'plural' => 'Compromissos', 'role' => 'commitments'],
            'nota fiscal' => ['path' => '/api/v1/fiscal-documents', 'label' => 'Documento fiscal', 'plural' => 'Documentos fiscais', 'role' => 'fiscal'],
            'documento fiscal' => ['path' => '/api/v1/fiscal-documents', 'label' => 'Documento fiscal', 'plural' => 'Documentos fiscais', 'role' => 'fiscal'],
            'transportadora' => ['path' => '/api/v1/partners/carriers', 'label' => 'Transportadora', 'plural' => 'Transportadoras', 'role' => 'carriers'],
            'funcionário' => ['path' => '/api/v1/partners/employees', 'label' => 'Funcionário', 'plural' => 'Funcionários', 'role' => 'employees'],
            'representante' => ['path' => '/api/v1/partners/representatives', 'label' => 'Representante', 'plural' => 'Representantes', 'role' => 'representatives'],
            'fornecedor' => ['path' => '/api/v1/partners/suppliers', 'label' => 'Fornecedor', 'plural' => 'Fornecedores', 'role' => 'suppliers'],
            'orçamento' => ['path' => '/api/v1/commercial-documents', 'label' => 'Orçamento', 'plural' => 'Orçamentos', 'role' => 'commercial', 'type' => 'quotation'],
            'contratos e locações' => ['path' => '/api/v1/commercial-documents', 'label' => 'Locação', 'plural' => 'Contratos e locações', 'role' => 'commercial', 'type' => 'rental'],
            'locações' => ['path' => '/api/v1/commercial-documents', 'label' => 'Locação', 'plural' => 'Locações', 'role' => 'commercial', 'type' => 'rental'],
            'locacao' => ['path' => '/api/v1/commercial-documents', 'label' => 'Locação', 'plural' => 'Locações', 'role' => 'commercial', 'type' => 'rental'],
            'locação' => ['path' => '/api/v1/commercial-documents', 'label' => 'Locação', 'plural' => 'Locações', 'role' => 'commercial', 'type' => 'rental'],
            'a receber' => ['path' => '/api/v1/financial-titles', 'label' => 'Título', 'plural' => 'Títulos', 'role' => 'financial', 'type' => 'receivable'],
            'a pagar' => ['path' => '/api/v1/financial-titles', 'label' => 'Título', 'plural' => 'Títulos', 'role' => 'financial', 'type' => 'payable'],
            'o.s.' => ['path' => '/api/v1/commercial-documents', 'label' => 'O.S.', 'plural' => 'Ordens de serviço', 'role' => 'commercial', 'type' => 'service_order'],
            'lead' => ['path' => '/api/v1/partners/leads', 'label' => 'Lead', 'plural' => 'Leads', 'role' => 'leads'],
            'cliente' => ['path' => '/api/v1/partners/clients', 'label' => 'Cliente', 'plural' => 'Clientes', 'role' => 'clients'],
            'produto' => ['path' => '/api/v1/products', 'label' => 'Produto', 'plural' => 'Produtos', 'role' => 'products'],
            'serviço' => ['path' => '/api/v1/services', 'label' => 'Serviço', 'plural' => 'Serviços', 'role' => 'services'],
            'servico' => ['path' => '/api/v1/services', 'label' => 'Serviço', 'plural' => 'Serviços', 'role' => 'services'],
            'contrato' => ['path' => '/api/v1/contracts', 'label' => 'Contrato', 'plural' => 'Contratos', 'role' => 'contracts'],
            'venda' => ['path' => '/api/v1/commercial-documents', 'label' => 'Venda', 'plural' => 'Vendas', 'role' => 'commercial', 'type' => 'sale'],
            'compra' => ['path' => '/api/v1/commercial-documents', 'label' => 'Compra', 'plural' => 'Compras', 'role' => 'commercial', 'type' => 'purchase_order'],
            'chamado' => ['path' => '/api/v1/commercial-documents', 'label' => 'Chamado', 'plural' => 'Chamados', 'role' => 'commercial', 'type' => 'ticket'],
            'ticket' => ['path' => '/api/v1/commercial-documents', 'label' => 'Chamado', 'plural' => 'Chamados', 'role' => 'commercial', 'type' => 'ticket'],
            'estoque' => ['path' => '/api/v1/stock-balances', 'label' => 'Saldo', 'plural' => 'Saldos', 'role' => 'stock'],
            'saldo' => ['path' => '/api/v1/stock-balances', 'label' => 'Saldo', 'plural' => 'Saldos', 'role' => 'stock'],
            'envio' => ['path' => '/api/v1/shipments', 'label' => 'Envio', 'plural' => 'Envios', 'role' => 'shipments'],
            'retorno' => ['path' => '/api/v1/rental-returns', 'label' => 'Retorno', 'plural' => 'Retornos', 'role' => 'returns'],
            'vistoria' => ['path' => '/api/v1/inspections', 'label' => 'Vistoria', 'plural' => 'Vistorias', 'role' => 'inspections'],
            'filial' => ['path' => '/api/v1/branches', 'label' => 'Filial', 'plural' => 'Filiais', 'role' => 'branches'],
            'depósito' => ['path' => '/api/v1/warehouses', 'label' => 'Depósito', 'plural' => 'Depósitos', 'role' => 'warehouses'],
            'pdv' => ['path' => '/api/v1/pdv/sessions', 'label' => 'Sessão PDV', 'plural' => 'Sessões PDV', 'role' => 'pdv'],
            'financeiro' => ['path' => '/api/v1/financial-titles', 'label' => 'Título', 'plural' => 'Títulos', 'role' => 'financial'],
            'fiscal' => ['path' => '/api/v1/fiscal-documents', 'label' => 'Documento fiscal', 'plural' => 'Documentos fiscais', 'role' => 'fiscal'],
            'movimentação' => ['path' => '/api/v1/stock-movements', 'label' => 'Movimentação', 'plural' => 'Movimentações', 'role' => 'stock_movements'],
            'movimentacoes' => ['path' => '/api/v1/stock-movements', 'label' => 'Movimentação', 'plural' => 'Movimentações', 'role' => 'stock_movements'],
            'compromisso' => ['path' => '/api/v1/operational-commitments', 'label' => 'Compromisso', 'plural' => 'Compromissos', 'role' => 'commitments'],
            'reserva' => ['path' => '/api/v1/operational-commitments', 'label' => 'Compromisso', 'plural' => 'Reservas', 'role' => 'commitments'],
            'títulos' => ['path' => '/api/v1/financial-titles', 'label' => 'Título', 'plural' => 'Títulos', 'role' => 'financial'],
            'titulos' => ['path' => '/api/v1/financial-titles', 'label' => 'Título', 'plural' => 'Títulos', 'role' => 'financial'],
            'baixa' => ['path' => '/api/v1/financial-settlements', 'label' => 'Baixa', 'plural' => 'Baixas', 'role' => 'settlements'],
            'usuário' => ['path' => '/api/v1/users', 'label' => 'Usuário', 'plural' => 'Usuários', 'role' => 'users'],
        ];

        $tokens = array_keys($map);
        usort($tokens, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($tokens as $token) {
            if (str_contains($message, $token)) {
                return $map[$token];
            }
        }

        return null;
    }

    public function mentionsRowEdit(string $message): bool
    {
        $message = mb_strtolower($message);

        if (! str_contains($message, 'editar') && ! str_contains($message, 'edit')) {
            return false;
        }

        return $this->mentionsEntityContext($message) || $this->mentionsRowDelete($message);
    }

    public function mentionsRowDelete(string $message): bool
    {
        $message = mb_strtolower($message);

        if ($this->mentionsDeleteConfirmation($message)) {
            return false;
        }

        $hasDelete = str_contains($message, 'excluir')
            || str_contains($message, 'apagar')
            || str_contains($message, 'delete');

        if (! $hasDelete) {
            return false;
        }

        return $this->mentionsEntityContext($message)
            || str_contains($message, 'linha')
            || str_contains($message, 'tabela')
            || str_contains($message, 'registro');
    }

    public function schemaHasEditRow(array $schema): bool
    {
        foreach ($this->tableActionColumns($schema) as $column) {
            foreach ($column['actions'] ?? [] as $rowAction) {
                $action = is_array($rowAction['action'] ?? null) ? $rowAction['action'] : [];

                if (($action['type'] ?? '') === 'editRow') {
                    return true;
                }
            }
        }

        return false;
    }

    public function schemaHasRowDelete(array $schema): bool
    {
        foreach ($this->tableActionColumns($schema) as $column) {
            foreach ($column['actions'] ?? [] as $rowAction) {
                $action = is_array($rowAction['action'] ?? null) ? $rowAction['action'] : [];
                $api = is_array($action['api'] ?? null) ? $action['api'] : [];

                if (strtoupper((string) ($api['method'] ?? '')) === 'DELETE') {
                    return true;
                }
            }
        }

        return false;
    }

    private function mentionsEntityContext(string $message): bool
    {
        foreach (['lead', 'cliente', 'clientes', 'produto', 'produtos', 'fornecedor', 'parceiro', 'registro', 'linha', 'tabela'] as $token) {
            if (str_contains($message, $token)) {
                return true;
            }
        }

        return false;
    }

    private function mentionsDeleteConfirmation(string $message): bool
    {
        return (str_contains($message, 'excluir') || str_contains($message, 'apagar') || str_contains($message, 'delete'))
            && (str_contains($message, 'confirma') || str_contains($message, 'confirm'));
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function schemaHasDeleteConfirm(array $schema): bool
    {
        foreach ($this->tableActionColumns($schema) as $column) {
            foreach ($column['actions'] ?? [] as $rowAction) {
                $action = is_array($rowAction['action'] ?? null) ? $rowAction['action'] : [];
                $api = is_array($action['api'] ?? null) ? $action['api'] : [];
                $method = strtoupper((string) ($api['method'] ?? ''));

                if ($method === 'DELETE' && filled($action['confirm'] ?? null)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<array<string, mixed>>
     */
    private function tableActionColumns(array $schema): array
    {
        $columns = [];

        foreach ($this->flattenComponents($schema['layout']['components'] ?? []) as $component) {
            if (($component['type'] ?? '') !== 'table') {
                continue;
            }

            foreach ($component['columns'] ?? [] as $column) {
                if (! is_array($column)) {
                    continue;
                }

                if (($column['type'] ?? '') === 'actions' || is_array($column['actions'] ?? null)) {
                    $columns[] = $column;
                }
            }
        }

        return $columns;
    }

    /**
     * @param  list<mixed>  $components
     * @return list<array<string, mixed>>
     */
    private function flattenComponents(array $components): array
    {
        $flat = [];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $flat[] = $component;

            if (isset($component['components']) && is_array($component['components'])) {
                $flat = array_merge($flat, $this->flattenComponents($component['components']));
            }
        }

        return $flat;
    }
}
