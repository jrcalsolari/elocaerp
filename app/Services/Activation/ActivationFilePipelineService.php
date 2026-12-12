<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Enums\ActivationFileState;
use App\Enums\ActivationProjectStatus;
use App\Jobs\Activation\ProcessActivationFileJob;
use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Support\Activation\ActivationExecution;
use App\Support\Activation\ActivationXmlDocumentClassifier;
use App\Support\Storage\TemporaryObjectTransfer;
use App\Support\Storage\UserFileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

final class ActivationFilePipelineService
{
    public function __construct(
        private readonly ActivationDocumentNormalizerRegistry $normalizers,
        private readonly FiscalIdentityRegistry $identities,
        private readonly ActivationStructuralValidator $validator,
        private readonly ActivationBranchResolver $branches,
        private readonly ActivationFiscalEffectService $fiscalEffect,
        private readonly ActivationClassifierService $classifier,
        private readonly ActivationEntityExtractionOrchestrator $entityExtraction,
        private readonly ActivationProjectProgressBroadcaster $progressBroadcaster,
        private readonly ActivationXmlIntrinsicAuditService $xmlIntrinsicAudit,
        private readonly TemporaryObjectTransfer $temporaryObjects,
    ) {}

    public function ingest(ActivationProject $project, UploadedFile $upload): ActivationFile
    {
        return $this->ingestFromContents($project, $upload->getClientOriginalName(), $upload->get());
    }

    public function ingestFromContents(ActivationProject $project, string $originalName, string $contents): ActivationFile
    {
        $sha = hash('sha256', $contents);
        $path = sprintf('activation/%s/%s.xml', $project->id, (string) Str::uuid());

        UserFileStorage::put($path, $contents);

        return ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => $originalName,
            'storage_path' => $path,
            'sha256' => $sha,
            'byte_size' => strlen($contents),
            'state' => ActivationFileState::Received,
        ]);
    }

    public function receiveFromContents(ActivationProject $project, string $originalName, string $contents): ActivationFile
    {
        $file = $this->ingestFromContents($project, $originalName, $contents);
        $this->dispatchProcess($file);

        return $file->fresh(['fiscalDocument']);
    }

    public function receive(ActivationProject $project, UploadedFile $upload, bool $processSynchronously = false): ActivationFile
    {
        $file = $this->ingest($project, $upload);
        $this->runAfterIngest($file, $processSynchronously);

        return $file->fresh(['fiscalDocument']);
    }

    /**
     * @param  list<UploadedFile>  $uploads
     * @return list<ActivationFile>
     */
    public function receiveMany(ActivationProject $project, array $uploads, bool $processSynchronously = false): array
    {
        $files = [];

        foreach ($uploads as $upload) {
            $files[] = $this->ingest($project, $upload);
        }

        foreach ($files as $file) {
            $this->runAfterIngest($file, $processSynchronously);
        }

        return $files;
    }

    public function receiveFromTemporary(ActivationProject $project, string $originalName, string $temporaryKey): ActivationFile
    {
        $checksum = $this->temporaryObjects->checksum($temporaryKey);
        $path = sprintf('activation/%s/%s.xml', $project->id, (string) Str::uuid());
        $this->temporaryObjects->importToUploads($temporaryKey, $path);

        $file = ActivationFile::query()->create([
            'activation_project_id' => $project->id,
            'original_name' => $originalName,
            'storage_path' => $path,
            'sha256' => $checksum['sha256'],
            'byte_size' => $checksum['bytes'],
            'state' => ActivationFileState::Received,
        ]);

        $this->runAfterIngest($file, false);

        return $file->fresh(['fiscalDocument']);
    }

    public function reprocess(ActivationFile $file): ActivationFile
    {
        $this->queueReprocess((string) $file->id);

        return $file->fresh(['fiscalDocument']);
    }

    public function reprocessErrors(ActivationProject $project): int
    {
        $count = 0;
        $lastId = '00000000-0000-0000-0000-000000000000';

        while (true) {
            $ids = ActivationFile::query()
                ->where('activation_project_id', $project->id)
                ->where('state', ActivationFileState::Error)
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit(50)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            foreach ($ids as $id) {
                $this->queueReprocess((string) $id);
                $count++;
            }

            $lastId = (string) $ids->last();
        }

        return $count;
    }

    private function queueReprocess(string $fileId): void
    {
        ActivationFile::query()->whereKey($fileId)->update([
            'state' => ActivationFileState::Received,
            'error_message' => null,
        ]);

        $this->dispatchProcessForFileId($fileId);
    }

    private function dispatchProcessForFileId(string $fileId): void
    {
        $tenantId = tenant('id');

        if (! is_string($tenantId) || $tenantId === '') {
            $file = ActivationFile::query()->find($fileId);

            if ($file !== null) {
                $this->process($file);
            }

            return;
        }

        ProcessActivationFileJob::dispatch($tenantId, $fileId);
    }

    public function dispatchProcess(ActivationFile $file): void
    {
        $this->dispatchProcessForFileId((string) $file->id);

        $this->progressBroadcaster->dispatch(
            (string) $file->activation_project_id,
            $file->fresh(),
            'file_queued',
        );
    }

    private function runAfterIngest(ActivationFile $file, bool $processSynchronously): void
    {
        if ($processSynchronously) {
            $this->process($file);

            return;
        }

        $this->dispatchProcess($file);
    }

    public function process(ActivationFile $file, ?string $contents = null): void
    {
        ActivationExecution::run(function () use ($file, $contents) {
            $projectId = (string) $file->activation_project_id;

            try {
                $contents ??= UserFileStorage::get($file->storage_path) ?? '';

                $documentKind = ActivationXmlDocumentClassifier::classify($contents);

                $kind = $documentKind['kind'];

                if (ActivationXmlDocumentClassifier::isSkippedKind($kind)) {
                    $file->update([
                        'state' => ActivationFileState::Skipped,
                        'error_message' => $documentKind['message'] ?? 'Tipo de arquivo ignorado na implantação.',
                        'classification' => [
                            'detected_kind' => $kind,
                            'detected_kind_label' => ActivationXmlDocumentClassifier::kindLabel($kind),
                            'deferred' => true,
                            'auxiliary' => true,
                        ],
                    ]);

                    return;
                }

                if (! $this->normalizers->forXmlKind($kind)->supportsXmlKind($kind)) {
                    $file->update([
                        'state' => ActivationFileState::Error,
                        'error_message' => $documentKind['message'] ?? 'Tipo de arquivo não suportado nesta onda.',
                        'classification' => [
                            'detected_kind' => $kind,
                            'detected_kind_label' => ActivationXmlDocumentClassifier::kindLabel($kind),
                        ],
                    ]);

                    return;
                }

                $normalized = $this->normalizers->forXmlKind($kind)->normalize($contents);
                $identity = $this->identities->resolve($normalized);

                $file->update([
                    'state' => ActivationFileState::Interpreted,
                    'normalized' => $normalized,
                    'detected_model' => $identity['model'],
                    'identity_strategy' => $identity['strategy'],
                    'identity_value' => $identity['value'],
                    'error_message' => null,
                ]);

                $errors = $this->validator->validate($normalized);

                if ($errors !== []) {
                    $file->update([
                        'state' => ActivationFileState::Error,
                        'error_message' => implode(' ', $errors),
                    ]);

                    return;
                }

                $branchResolution = $this->branches->resolveForDocument($normalized);
                $branch = $branchResolution['branch'];
                $branchRole = $this->branches->inferBranchRole($normalized);

                $intrinsicFindings = $this->xmlIntrinsicAudit->auditNormalized($normalized, (string) $file->id);
                $priorClassification = is_array($file->classification) ? $file->classification : [];

                $file->update([
                    'state' => ActivationFileState::Validated,
                    'classification' => array_merge($priorClassification, [
                        'xml_intrinsic_findings' => $intrinsicFindings,
                    ]),
                ]);

                $terminalStates = config('activation.defer_erp_commit', true)
                    ? [ActivationFileState::Effected, ActivationFileState::Staged]
                    : [ActivationFileState::Effected];

                $alreadyProcessed = ActivationFile::query()
                    ->where('activation_project_id', $file->activation_project_id)
                    ->where('identity_value', $identity['value'])
                    ->whereIn('state', $terminalStates)
                    ->where('id', '!=', $file->id)
                    ->exists();

                if ($alreadyProcessed) {
                    $file->update([
                        'state' => ActivationFileState::Error,
                        'error_message' => 'Esta identidade fiscal já foi processada neste projeto.',
                    ]);

                    return;
                }

                $classification = $this->classifier->classify($normalized, $branchRole);

                if (config('activation.defer_erp_commit', true)) {
                    $file->update([
                        'state' => ActivationFileState::Staged,
                        'classification' => array_merge($classification, [
                            'branch_role' => $branchRole,
                            'staging' => true,
                        ]),
                    ]);

                    $this->entityExtraction->extractForFile($file->fresh(), $branchRole);
                } else {
                    if ($branch === null) {
                        $file->update([
                            'state' => ActivationFileState::Error,
                            'error_message' => $branchResolution['error'] ?? 'Filial não encontrada.',
                        ]);

                        return;
                    }

                    $effect = $this->fiscalEffect->effect($normalized, $branch, $branchRole);

                    $file->update([
                        'state' => ActivationFileState::Effected,
                        'fiscal_document_id' => $effect['fiscal']->id,
                        'link_mode' => $effect['link_mode'],
                        'divergences' => $effect['divergences'],
                        'classification' => $classification,
                    ]);

                    $this->entityExtraction->extractForFile($file->fresh(), $branchRole);
                }

                ActivationProject::query()
                    ->whereKey($file->activation_project_id)
                    ->update(['status' => ActivationProjectStatus::Collecting]);
            } catch (Throwable $exception) {
                $file->update([
                    'state' => ActivationFileState::Error,
                    'error_message' => $exception->getMessage(),
                ]);
            } finally {
                $this->progressBroadcaster->dispatch($projectId, $file->fresh(), 'file_processed');
            }
        });
    }
}
