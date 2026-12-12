<?php

declare(strict_types=1);

namespace App\Jobs\Import;

use App\Models\ImportRun;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Import\ImportRunService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Análise, simulação ou gravação de uma importação, sempre na fila: o arquivo vem do bucket temporário
 * e a gravação é uma transação única, então o job não é repetido (uma nova tentativa reabriria a transação).
 */
class ProcessImportRunJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public int $uniqueFor = 960;

    public function __construct(
        public string $tenantId,
        public string $runId,
        public string $action,
    ) {
        $this->timeout = (int) config('import.job_timeout', 900);
    }

    public function uniqueId(): string
    {
        return $this->runId.':'.$this->action;
    }

    public function handle(ImportRunService $imports): void
    {
        $this->inTenant(function () use ($imports): void {
            $run = ImportRun::query()->find($this->runId);

            if ($run === null) {
                return;
            }

            $user = User::query()->find($run->user_id);

            if ($user !== null) {
                Auth::setUser($user);
            }

            $imports->process($run, $this->action, $user);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $this->inTenant(function () use ($exception): void {
            $run = ImportRun::query()->find($this->runId);

            if ($run === null) {
                return;
            }

            $message = $this->action === ImportRunService::ACTION_COMMIT
                ? 'A importação foi interrompida e nada foi gravado. Tente de novo; se persistir, divida o arquivo.'
                : 'Não foi possível processar o arquivo. Tente de novo.';

            app(ImportRunService::class)->fail(
                $run,
                $message.($exception !== null && config('app.debug') ? ' ('.$exception->getMessage().')' : ''),
                $this->action === ImportRunService::ACTION_ANALYZE,
            );
        });
    }

    /**
     * Na fila síncrona (testes, ambiente local) o job roda dentro do request, com o tenant já ativo.
     */
    private function inTenant(callable $callback): void
    {
        if (tenancy()->initialized && tenant('id') === $this->tenantId) {
            $callback();

            return;
        }

        Tenant::query()->find($this->tenantId)?->run($callback);
    }
}
