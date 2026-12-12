<?php

declare(strict_types=1);

namespace App\Automation\Catalog;

/**
 * Módulos de agrupamento dos cargos de catálogo na central de agentes.
 */
final class AgentCatalogModules
{
    /**
     * @return list<array{key: string, label: string, icon: string, description: string, sort: int}>
     */
    public static function all(): array
    {
        return [
            ['key' => 'comercial', 'label' => 'Comercial', 'icon' => 'handshake', 'description' => 'Vendas, locações, orçamentos e expedição comercial.', 'sort' => 10],
            ['key' => 'operacao', 'label' => 'Operação', 'icon' => 'truck', 'description' => 'Reservas, envios, retornos e vistorias.', 'sort' => 20],
            ['key' => 'financeiro', 'label' => 'Financeiro', 'icon' => 'coins', 'description' => 'Contas a receber e a pagar, cobrança e fluxo.', 'sort' => 30],
            ['key' => 'fiscal', 'label' => 'Fiscal', 'icon' => 'file-invoice', 'description' => 'Notas fiscais, rejeições e pendências de transmissão.', 'sort' => 40],
            ['key' => 'atendimento', 'label' => 'Atendimento', 'icon' => 'headset', 'description' => 'Chamados, O.S. e SLA.', 'sort' => 50],
            ['key' => 'estoque', 'label' => 'Estoque', 'icon' => 'boxes-stacked', 'description' => 'Saldos, transferências e alertas de reposição.', 'sort' => 60],
            ['key' => 'cadastros', 'label' => 'Cadastros', 'icon' => 'address-book', 'description' => 'Parceiros, produtos e dados mestres.', 'sort' => 70],
            ['key' => 'plataforma', 'label' => 'Plataforma', 'icon' => 'gauge-high', 'description' => 'Resumos e visão transversal do negócio.', 'sort' => 80],
        ];
    }

    public static function label(string $key): string
    {
        foreach (self::all() as $module) {
            if ($module['key'] === $key) {
                return $module['label'];
            }
        }

        return 'Outros';
    }

    /**
     * Grupos exibidos na central: só os que têm cargo de catálogo disponível para os módulos da empresa
     * ou que já possuem cargo visível (`$extraKeys`, ex.: cargo personalizado ou ligado).
     *
     * @param  list<string>  $extraKeys
     * @return list<array{key: string, label: string, icon: string, description: string, sort: int}>
     */
    public static function forFrontend(array $extraKeys = []): array
    {
        $visible = array_fill_keys([...DefaultAgentsCatalog::availableModuleKeys(), ...$extraKeys], true);
        $modules = array_values(array_filter(self::all(), fn (array $module) => isset($visible[$module['key']])));
        usort($modules, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return $modules;
    }
}
