<?php

declare(strict_types=1);

namespace App\Jobs\Activation;

use App\Models\Tenant;
use App\Services\Activation\ActivationPostCollectionAnalysisService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ActivationPostCollectionAnalysisJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(
        public string $tenantId,
        public string $projectId,
        public ?string $userId = null,
        public bool $invokeFiscalAgent = true,
    ) {}

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->projectId.':post_collection';
    }

    public function handle(ActivationPostCollectionAnalysisService $analysis): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        tenancy()->initialize($tenant);

        $analysis->run($this->projectId, $this->userId, $this->invokeFiscalAgent);
    }
}
