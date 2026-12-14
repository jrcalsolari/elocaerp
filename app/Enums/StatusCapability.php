<?php

namespace App\Enums;

/**
 * Efeito que um estado base produz no sistema. É definido no código (StatusModule) e herdado,
 * somente para leitura, por todas as situações do tenant ligadas àquele estado base.
 */
enum StatusCapability: string
{
    case ReservesStock = 'reserves_stock';
    case MovesStock = 'moves_stock';
    case PostsFinancial = 'posts_financial';
    case SettlesFinancial = 'settles_financial';
    case IssuesFiscal = 'issues_fiscal';
    case LocksEditing = 'locks_editing';
    case AllowsBilling = 'allows_billing';
    case AllowsShipment = 'allows_shipment';
    case AllowsReturn = 'allows_return';
    case AllowsServiceOrderLink = 'allows_service_order_link';
    case CountsAsOpenBalance = 'counts_as_open_balance';
    case HiddenFromDefaultListing = 'hidden_from_default_listing';
    case SystemOnly = 'system_only';
    case Terminal = 'terminal';

    public function label(): string
    {
        return match ($this) {
            self::ReservesStock => 'Reserva estoque',
            self::MovesStock => 'Movimenta estoque',
            self::PostsFinancial => 'Gera financeiro',
            self::SettlesFinancial => 'Confirma lançamento',
            self::IssuesFiscal => 'Emite documento fiscal',
            self::LocksEditing => 'Bloqueia edição',
            self::AllowsBilling => 'Permite faturar',
            self::AllowsShipment => 'Permite envio',
            self::AllowsReturn => 'Permite retorno',
            self::AllowsServiceOrderLink => 'Permite vincular OS',
            self::CountsAsOpenBalance => 'Conta como saldo em aberto',
            self::HiddenFromDefaultListing => 'Oculta da listagem padrão',
            self::SystemOnly => 'Definida pelo sistema',
            self::Terminal => 'Encerra o ciclo',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ReservesStock => 'Ao entrar nesta situação o saldo fica reservado para o registro.',
            self::MovesStock => 'Ao entrar nesta situação o sistema movimenta o saldo de estoque.',
            self::PostsFinancial => 'Ao entrar nesta situação o sistema gera os títulos financeiros.',
            self::SettlesFinancial => 'O lançamento fica quitado (confirmado) nesta situação.',
            self::IssuesFiscal => 'Nesta situação o documento fiscal pode ser emitido.',
            self::LocksEditing => 'O registro não pode ser alterado nesta situação.',
            self::AllowsBilling => 'O registro pode ser faturado nesta situação.',
            self::AllowsShipment => 'Permite registrar envio físico.',
            self::AllowsReturn => 'Permite registrar retorno físico.',
            self::AllowsServiceOrderLink => 'Permite vincular ordem de serviço.',
            self::CountsAsOpenBalance => 'Entra nos saldos e cobranças em aberto.',
            self::HiddenFromDefaultListing => 'Registros nesta situação não aparecem na listagem padrão.',
            self::SystemOnly => 'Só o sistema coloca o registro nesta situação (ex.: envio, retorno, baixa).',
            self::Terminal => 'Fim do ciclo: não há saída para outra situação.',
        };
    }

    /**
     * Capacidades informativas que não aparecem como chip para o usuário.
     */
    public function isInternal(): bool
    {
        return $this === self::SystemOnly;
    }
}
