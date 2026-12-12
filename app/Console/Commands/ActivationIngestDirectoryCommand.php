<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivationProject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Activation\ActivationFilePipelineService;
use App\Services\Activation\ActivationProjectService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Finder\Finder;

class ActivationIngestDirectoryCommand extends Command
{
    protected $signature = 'activation:ingest-directory
                            {path : Diretório com arquivos .xml}
                            {--tenant=demo : ID do tenant}
                            {--project= : UUID do projeto existente}
                            {--create-project= : Nome para criar projeto novo}
                            {--batch=50 : Arquivos por lote enfileirado}
                            {--limit=0 : Máximo de arquivos (0 = todos)}';

    protected $description = 'Ingere XMLs de um diretório no Implanter Agent (mesma fila do upload na UI)';

    public function handle(
        ActivationProjectService $projects,
        ActivationFilePipelineService $pipeline,
    ): int {
        $tenantId = (string) $this->option('tenant');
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

        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            $this->error("Tenant {$tenantId} não encontrado.");

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);

        $projectId = $this->option('project');
        $createName = $this->option('create-project');

        if (is_string($projectId) && $projectId !== '') {
            $project = ActivationProject::query()->findOrFail($projectId);
        } elseif (is_string($createName) && $createName !== '') {
            $userId = User::query()->where('email', 'admin@gestaohub.test')->value('id');
            $project = $projects->create(['name' => $createName], is_string($userId) ? $userId : null);
            $this->info("Projeto criado: {$project->id} ({$project->name})");
        } else {
            $this->error('Informe --project=uuid ou --create-project="Nome".');

            return self::FAILURE;
        }

        $finder = (new Finder)
            ->files()
            ->in($path)
            ->name('*.xml')
            ->sortByName();

        $limit = (int) $this->option('limit');
        $batchSize = max(1, (int) $this->option('batch'));
        $uploads = [];
        $count = 0;

        foreach ($finder as $file) {
            if ($limit > 0 && $count >= $limit) {
                break;
            }

            $uploads[] = new UploadedFile(
                $file->getRealPath(),
                $file->getFilename(),
                'application/xml',
                null,
                true,
            );
            $count++;
        }

        if ($uploads === []) {
            $this->warn('Nenhum XML encontrado.');

            return self::SUCCESS;
        }

        $this->info("Enfileirando {$count} arquivo(s) em lotes de {$batchSize}…");

        $bar = $this->output->createProgressBar((int) ceil($count / $batchSize));
        $bar->start();

        foreach (array_chunk($uploads, $batchSize) as $chunk) {
            $pipeline->receiveMany($project, $chunk, processSynchronously: false);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info('Ingestão enfileirada. Execute queue:work até a fila esvaziar.');

        return self::SUCCESS;
    }
}
