<?php

declare(strict_types=1);

namespace App\Jobs\Activation;

use App\Models\ActivationProject;
use App\Models\Tenant;
use App\Services\Activation\ActivationArchiveIngestService;
use App\Services\Activation\ActivationProjectProgressBroadcaster;
use App\Services\Activation\ActivationXmlIntakeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessActivationZipArchiveJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public string $tenantId,
        public string $activationProjectId,
        public string $archiveStoragePath,
    ) {}

    public function handle(
        ActivationArchiveIngestService $archives,
        ActivationProjectProgressBroadcaster $progressBroadcaster,
    ): void {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            return;
        }

        tenancy()->initialize($tenant);

        $project = ActivationProject::query()->find($this->activationProjectId);

        if ($project === null) {
            return;
        }

        try {
            $queued = $archives->ingestZipArchive($project, $this->archiveStoragePath);
            app(ActivationXmlIntakeService::class)->markComplete($project->fresh(), $queued);

            $progressBroadcaster->dispatch((string) $project->id, null, 'archive_ingested:'.$queued);
        } catch (Throwable $exception) {
            Log::error('activation.archive.ingest_failed', [
                'activation_project_id' => $this->activationProjectId,
                'archive' => $this->archiveStoragePath,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }
}
