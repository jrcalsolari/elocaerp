<?php

namespace App\Ai\Capabilities\Results;

use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\History\RecordTimelineBuilder;
use App\Ai\Capabilities\Probes\ProbeRegistry;
use App\Models\User;

/**
 * O que o validador precisa saber para aceitar um bloco: quem pede, onde está e quais blocos a capacidade permite.
 */
final class ResultBlockContext
{
    /** @var array{checked: list<array<string, mixed>>, skipped_without_permission: list<string>, failed: list<string>}|null */
    private ?array $probeRun = null;

    /** @var array<string, mixed>|null */
    private ?array $auditRun = null;

    /** @var array<string, mixed>|false|null */
    private array|false|null $timeline = null;

    /**
     * @param  list<string>  $allowedBlocks
     * @param  array<string, mixed>  $input  input estruturado da capacidade (ex.: check_key do Auditar)
     */
    public function __construct(
        public readonly User $user,
        public readonly CapabilityScope $scope,
        public readonly array $allowedBlocks,
        public readonly array $input = [],
    ) {}

    /**
     * Mesma execução (em cache) que o modelo viu ao chamar RunCapabilityProbesTool.
     *
     * @return array{checked: list<array<string, mixed>>, skipped_without_permission: list<string>, failed: list<string>}
     */
    public function probeRun(): array
    {
        return $this->probeRun ??= app(ProbeRegistry::class)->run($this->user, $this->scope);
    }

    /**
     * Mesma execução (em cache) das verificações de auditoria que o modelo viu ao chamar RunAuditChecksTool.
     *
     * @return array{checks: list<array<string, mixed>>, skipped_without_permission: list<string>, failed_to_run: list<string>}
     */
    public function auditRun(): array
    {
        $onlyCheck = isset($this->input['check_key']) && is_string($this->input['check_key']) ? $this->input['check_key'] : null;

        return $this->auditRun ??= app(AuditCheckRegistry::class)->run($this->user, $this->scope, $onlyCheck);
    }

    /**
     * Linha do tempo real do registro aberto (null quando não há registro ou acesso).
     *
     * @return array<string, mixed>|null
     */
    public function timeline(): ?array
    {
        if ($this->timeline === null) {
            $record = $this->scope->record;
            $this->timeline = $record
                ? (app(RecordTimelineBuilder::class)->build($record['entity_type'], $record['id'], $this->user) ?? false)
                : false;
        }

        return $this->timeline ?: null;
    }
}
