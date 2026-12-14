<?php

namespace App\Enums;

/**
 * Categoria universal de uma situação (equivalente às categorias de status do Jira).
 * Usada por cockpit, kanban, filtros e relatórios transversais a todos os módulos.
 */
enum StatusCategory: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'A fazer',
            self::InProgress => 'Em andamento',
            self::Done => 'Concluído',
            self::Cancelled => 'Cancelado',
        };
    }

    /**
     * Cor sugerida para novas situações desta categoria.
     */
    public function suggestedColor(): string
    {
        return match ($this) {
            self::Todo => '#6B7280',
            self::InProgress => '#3B82F6',
            self::Done => '#22C55E',
            self::Cancelled => '#EF4444',
        };
    }

    /**
     * Situações desta categoria encerram o ciclo do registro.
     */
    public function isTerminal(): bool
    {
        return $this === self::Done || $this === self::Cancelled;
    }

    public function sortOrder(): int
    {
        return match ($this) {
            self::Todo => 1,
            self::InProgress => 2,
            self::Done => 3,
            self::Cancelled => 4,
        };
    }
}
