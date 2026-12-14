<?php

namespace App\Support\Status;

use App\Enums\EntityType;
use Illuminate\Database\Query\Builder;

/**
 * Definição, no código, do comportamento de situações de um módulo (EntityType):
 * quais estados base existem, o que cada um faz, para onde o motor permite ir e quais
 * comportamentos o tenant pode configurar em cada situação.
 */
interface StatusModuleDefinition
{
    public function entityType(): EntityType;

    public function label(): string;

    /**
     * Agrupamento na tela de configuração (Comercial, Financeiro, Operação, Campo, Cadastros, Integrações).
     */
    public function group(): string;

    /**
     * @return list<BaseState>
     */
    public function baseStates(): array;

    public function baseState(string $key): ?BaseState;

    public function initialBase(): BaseState;

    /**
     * @return list<StatusBehavior>
     */
    public function behaviors(): array;

    public function behavior(string $key): ?StatusBehavior;

    /**
     * O tenant pode editar as transições (workflow) deste módulo.
     */
    public function workflowEditable(): bool;

    /**
     * O tenant pode criar situações próprias (sub-situações) neste módulo.
     */
    public function allowsCustomSituations(): bool;

    /**
     * Módulo legado mantido só por compatibilidade (não aparece para configuração).
     */
    public function isLegacy(): bool;

    /**
     * Mudanças de situação deste módulo entram no histórico único (tempo por situação, SLA).
     */
    public function recordsHistory(): bool;

    public function allowsBaseTransition(string $fromBase, string $toBase): bool;

    /**
     * Quem executa a troca de estado base com os efeitos do módulo.
     *
     * @return class-string<StatusBaseHandler>
     */
    public function baseHandler(): string;

    /**
     * Tabela dos registros governados por este módulo (null = módulo sem registros próprios).
     */
    public function recordTable(): ?string;

    /**
     * Restringe a consulta da tabela de registros às linhas deste módulo (ex.: tipo do documento).
     */
    public function scopeRecords(Builder $query): Builder;
}
