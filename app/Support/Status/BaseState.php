<?php

namespace App\Support\Status;

use App\Enums\StatusCapability;
use App\Enums\StatusCategory;

/**
 * Estado base de um módulo: o estado que o motor do sistema entende (gravado na coluna status
 * do registro). Carrega as regras pesadas (estoque, financeiro, fiscal, bloqueio) como capacidades.
 * Situações criadas pelo tenant apontam para um estado base e herdam essas capacidades.
 */
final class BaseState
{
    /**
     * @param  list<StatusCapability>  $capabilities
     * @param  list<string>|null  $transitionsTo  Estados base de destino permitidos pelo motor; null = qualquer um.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly StatusCategory $category,
        public readonly array $capabilities = [],
        public readonly ?array $transitionsTo = null,
        public readonly bool $isInitial = false,
        public readonly string $color = '',
        public readonly string $description = '',
        public readonly int $sortOrder = 0,
    ) {}

    /**
     * @param  list<StatusCapability>  $capabilities
     * @param  list<string>|null  $transitionsTo
     */
    public static function make(
        string $key,
        string $label,
        StatusCategory $category,
        array $capabilities = [],
        ?array $transitionsTo = null,
        bool $initial = false,
        string $color = '',
        string $description = '',
    ): self {
        return new self($key, $label, $category, $capabilities, $transitionsTo, $initial, $color, $description);
    }

    public function withSortOrder(int $sortOrder): self
    {
        return new self(
            $this->key,
            $this->label,
            $this->category,
            $this->capabilities,
            $this->transitionsTo,
            $this->isInitial,
            $this->color,
            $this->description,
            $sortOrder,
        );
    }

    public function has(StatusCapability $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    public function isTerminal(): bool
    {
        return $this->has(StatusCapability::Terminal) || $this->transitionsTo === [];
    }

    public function isSystemOnly(): bool
    {
        return $this->has(StatusCapability::SystemOnly);
    }

    public function allowsTransitionTo(string $baseKey): bool
    {
        if ($baseKey === $this->key) {
            return true;
        }

        if ($this->transitionsTo === null) {
            return ! $this->has(StatusCapability::Terminal);
        }

        return in_array($baseKey, $this->transitionsTo, true);
    }

    public function resolvedColor(): string
    {
        return $this->color !== '' ? $this->color : $this->category->suggestedColor();
    }

    /**
     * @return array{key: string, label: string, category: string, category_label: string, description: string, color: string, is_initial: bool, is_terminal: bool, system_only: bool, transitions_to: list<string>|null, capabilities: list<array{key: string, label: string, description: string}>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'description' => $this->description,
            'color' => $this->resolvedColor(),
            'is_initial' => $this->isInitial,
            'is_terminal' => $this->isTerminal(),
            'system_only' => $this->isSystemOnly(),
            'transitions_to' => $this->transitionsTo,
            'capabilities' => collect($this->capabilities)
                ->reject(fn (StatusCapability $capability) => $capability->isInternal())
                ->map(fn (StatusCapability $capability) => [
                    'key' => $capability->value,
                    'label' => $capability->label(),
                    'description' => $capability->description(),
                ])
                ->values()
                ->all(),
        ];
    }
}
