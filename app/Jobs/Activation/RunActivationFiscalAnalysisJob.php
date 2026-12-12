<?php

declare(strict_types=1);

namespace App\Jobs\Activation;

use App\Models\ActivationProject;
use App\Models\Tenant;
use App\Services\Activation\ActivationFiscalAnalysisService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunActivationFiscalAnalysisJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $tenantId,
        public string $projectId,
        public ?string $userId = null,
        public bool $invokeAgent = true,
    ) {}

    public function handle(ActivationFiscalAnalysisService $analysis): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        tenancy()->initialize($tenant);

        try {
            $analysis->run($this->projectId, $this->userId, $this->invokeAgent);
        } catch (\Throwable $exception) {
            $project = ActivationProject::query()->find($this->projectId);

            if ($project !== null) {
                $analysis->markFailed($project, $exception);
            }

            throw $exception;
        }
    }
}
