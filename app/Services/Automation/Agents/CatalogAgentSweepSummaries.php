<?php

declare(strict_types=1);

namespace App\Services\Automation\Agents;

use App\Services\Automation\CatalogAgentFactsResolver;

final class CatalogAgentSweepSummaries
{
    /** @var list<string> */
    public const DAILY_SWEEP_KEYS = [
        'orcamento-sem-retorno',
        'envio-pendente',
        'chamado-sem-atualizacao',
        'reserva-sem-movimento',
        'vistoria-aberta',
        'venda-sem-faturamento',
        'pagar-vencendo',
        'receber-sem-baixa',
        'nota-rascunho-antiga',
        'locacao-sem-nf',
        'os-campo-pendente',
        'estoque-minimo',
        'transferencia-pendente',
        'parceiro-incompleto',
        'produto-sem-dado-fiscal',
    ];

    public function __construct(
        private readonly CatalogAgentFactsResolver $facts,
    ) {}

    public function summarize(string $catalogKey): string
    {
        if (! in_array($catalogKey, self::DAILY_SWEEP_KEYS, true)) {
            return 'nenhuma varredura configurada para esta chave.';
        }

        return $this->facts->resolve($catalogKey)->summaryText;
    }
}
