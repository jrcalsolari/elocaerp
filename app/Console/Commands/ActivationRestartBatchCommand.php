<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ActivationFileState;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationImportCadastrosPurgeService;
use App\Services\Activation\ActivationPostCollectionAnalysisService;
use App\Services\Activation\ActivationProjectService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Finder\Finder;

class ActivationRestartBatchCommand extends Command
{
    protected $signature = 'activation:restart-batch
                            {path : Diretório com arquivos .xml}
                            {--tenant=demo : ID do tenant}
                            {--project=Implantação 202603 : Nome do projeto}
                            {--batch=40 : Arquivos por lote}
                            {--purge-cadastros : Remove parceiros/produtos com origem activation_import no tenant}
                            {--wait-queue : Aguarda fila/arquivos terminarem antes da análise fiscal}
                            {--skip-analysis : Não roda análise fiscal ao final}';

    protected $description = 'Exclui projeto(s) com o nome, opcionalmente limpa cadastros de implantação, reingere XML e agenda análise fiscal';

    public function handle(
        ActivationProjectService $projects,
        ActivationFilePipelineService $pipeline,
        ActivationImportCadastrosPurgeService $purge,
        ActivationPostCollectionAnalysisService $analysis,
    ): int {
        $tenantId = (string) $this->option('tenant');
        $projectName = (string) $this->option('project');

        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            $this->error("Tenant {$tenantId} não encontrado.");

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);

        foreach (ActivationProject::query()->where('name', $projectName)->get() as $existing) {
            try {
                $projects->delete($existing);
                $this->info("Projeto removido: {$existing->id}");
            } catch (\Throwable $exception) {
                $this->warn("Não foi possível remover {$existing->id}: {$exception->getMessage()}");
            }
        }

        if ($this->option('purge-cadastros')) {
            $counts = $purge->purge();
            $this->info("Cadastros de implantação removidos: {$counts['partners']} parceiro(s), {$counts['products']} produto(s).");
        }

        $path = $this->argument('path');

        if (! str_starts_with($path, DIRECTORY_SEPARATOR) && ! is_dir($path)) {
            $resolved = base_path($path);

            if (is_dir($resolved)) {
                $path = $resolved;
            }
        }

        if (! is_dir($path)) {
            $this->error("Diretório inválido: {$path}");

            return self::FAILURE;
        }

        $userId = User::query()->where('email', 'admin@gestaohub.test')->value('id');
        $project = $projects->create(['name' => $projectName], is_string($userId) ? $userId : null);
        $this->info("Projeto criado: {$project->id} ({$project->name})");

        $finder = (new Finder)->files()->in($path)->name('*.xml')->sortByName();
        $uploads = [];
        $batchSize = max(1, (int) $this->option('batch'));

        foreach ($finder as $file) {
            $uploads[] = new UploadedFile(
                $file->getRealPath(),
                $file->getFilename(),
                'application/xml',
                null,
                true,
            );
        }

        if ($uploads === []) {
            $this->warn('Nenhum XML encontrado.');

            return self::SUCCESS;
        }

        $this->info('Enfileirando '.count($uploads).' arquivo(s)…');

        foreach (array_chunk($uploads, $batchSize) as $chunk) {
            $pipeline->receiveMany($project, $chunk, processSynchronously: false);
        }

        $this->newLine();

        if ($this->option('wait-queue')) {
            $this->info('Aguardando processamento dos XML (rode queue:work em outro terminal se necessário)…');
            $this->waitForIngestCompletion((string) $project->id);
        } else {
            $this->info('Aguarde queue:work esvaziar ou use --wait-queue; depois rode a análise na aba Diagnóstico.');
        }

        if (! $this->option('skip-analysis') && $this->ingestPipelineIdle((string) $project->id)) {
            if (! is_string($userId)) {
                $this->warn('Usuário admin não encontrado — análise fiscal não executada.');

                return self::SUCCESS;
            }

            $this->info('Executando diagnóstico pós-coleta (matriz, grupos tributários e painéis)…');
            $analysis->run((string) $project->id, $userId, invokeFiscalAgent: false);
            $project = $project->fresh();
            $status = $project?->fiscal_review_status->value ?? 'desconhecido';
            $this->info("Análise concluída — status fiscal: {$status}.");
        } elseif (! $this->option('skip-analysis')) {
            $this->warn('Análise omitida: ainda há arquivos na fila. Use --wait-queue ou execute após queue:work.');
        }

        return self::SUCCESS;
    }

    private function waitForIngestCompletion(string $projectId): void
    {
        $deadline = now()->addHours(2);

        while (now()->lt($deadline)) {
            if ($this->ingestPipelineIdle($projectId)) {
                $this->info('Coleta concluída (sem arquivos em andamento).');

                return;
            }

            $this->callSilently('queue:work', [
                '--stop-when-empty' => true,
                '--max-jobs' => 250,
            ]);

            usleep(500_000);
        }

        $this->warn('Tempo esgotado aguardando a fila — verifique queue:work e a aba Coleta.');
    }

    private function ingestPipelineIdle(string $projectId): bool
    {
        $counts = ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->selectRaw('state, COUNT(*) as aggregate')
            ->groupBy('state')
            ->pluck('aggregate', 'state');

        $total = max(1, (int) $counts->sum());
        $effected = (int) ($counts[ActivationFileState::Effected->value] ?? 0);
        $skipped = (int) ($counts[ActivationFileState::Skipped->value] ?? 0);
        $validatedTail = (int) ($counts[ActivationFileState::Validated->value] ?? 0);
        $tailRoom = max(12, (int) ceil($total * 0.02));
        $processedShare = ($effected + $skipped) / $total;

        $blocking = ActivationFile::query()
            ->where('activation_project_id', $projectId)
            ->whereIn('state', [
                ActivationFileState::Received,
                ActivationFileState::Interpreted,
            ])
            ->exists();

        if ($blocking) {
            return false;
        }

        if ($validatedTail === 0) {
            return true;
        }

        return $validatedTail <= $tailRoom && $processedShare >= 0.97;
    }
}
