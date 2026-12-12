<?php

declare(strict_types=1);

namespace App\Jobs\Activation;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Mantido para jobs já enfileirados. A análise fiscal não começa aqui:
 * o usuário avança para o Diagnóstico depois que todos os XML foram recebidos e processados.
 */
class ScheduleActivationFiscalAnalysisJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function __construct(
        public string $tenantId,
        public string $projectId,
    ) {}

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->projectId;
    }

    public function handle(): void {}
}
