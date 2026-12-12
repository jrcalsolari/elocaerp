<?php

declare(strict_types=1);

namespace App\Jobs\Activation;

use App\Models\ActivationFile;
use App\Models\Tenant;
use App\Services\Activation\ActivationFilePipelineService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessActivationFileJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(
        public string $tenantId,
        public string $activationFileId,
    ) {}

    public function handle(ActivationFilePipelineService $pipeline): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        tenancy()->initialize($tenant);

        $file = ActivationFile::query()->find($this->activationFileId);

        if ($file === null) {
            return;
        }

        try {
            $pipeline->process($file);
        } catch (Throwable $exception) {
            Log::error('activation.file.process_failed', [
                'activation_file_id' => $this->activationFileId,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }
}
