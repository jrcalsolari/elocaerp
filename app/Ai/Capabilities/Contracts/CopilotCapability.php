<?php

namespace App\Ai\Capabilities\Contracts;

use App\Ai\Capabilities\CapabilityAvailability;
use App\Ai\Capabilities\CapabilityScope;
use App\Models\User;
use Laravel\Ai\Contracts\Tool;

/**
 * Capacidade de alto nível da barra de ferramentas do copiloto ("O que não estou vendo?", "Simular decisão"…).
 *
 * Cada capacidade é uma intenção estruturada executada pelo copiloto especialista da tela: acrescenta
 * instruções especializadas, tools de apoio e restringe os blocos de resultado que o modelo pode emitir.
 */
interface CopilotCapability
{
    public const INTERACTION_INSTANT = 'instant';

    public const INTERACTION_GUIDED = 'guided';

    public const INTERACTION_PROMPT = 'prompt';

    public function key(): string;

    public function label(): string;

    /** Nome do ícone Font Awesome (sem o prefixo fa-). */
    public function icon(): string;

    public function description(): string;

    /** instant (roda sem perguntar), guided (escolhas determinísticas antes) ou prompt (texto + sugestões). */
    public function interaction(): string;

    public function availability(User $user, CapabilityScope $scope): CapabilityAvailability;

    /** Relevância no escopo atual (maior = aparece entre os destaques). */
    public function priority(CapabilityScope $scope): int;

    /**
     * Regras de validação do input enviado pelo painel (chaves dentro de "input").
     *
     * @return array<string, mixed>
     */
    public function inputRules(): array;

    /**
     * Rótulo da mensagem do usuário no histórico (ex.: "O que não estou vendo?" ou "Investigar: …").
     *
     * @param  array<string, mixed>  $input
     */
    public function userMessage(array $input): string;

    /**
     * Instruções especializadas acrescentadas às do copiloto da tela.
     *
     * @param  array<string, mixed>  $input
     */
    public function instructions(CapabilityScope $scope, array $input): string;

    /**
     * Tipos de bloco de resultado que o modelo pode emitir nesta capacidade.
     *
     * @return list<string>
     */
    public function allowedBlocks(): array;

    /**
     * Tools extras (somente leitura) que a capacidade acrescenta ao agente da tela.
     *
     * @param  array<string, mixed>  $input
     * @return list<Tool>
     */
    public function tools(User $user, CapabilityScope $scope, array $input): array;

    /** Capacidades somente leitura removem do agente toda tool que grava dados. */
    public function readOnly(): bool;
}
