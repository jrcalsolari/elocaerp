<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Enums\ImportMode;
use App\Enums\ImportRunPhase;
use App\Events\Realtime\ImportRunProgressed;
use App\Jobs\Import\ProcessImportRunJob;
use App\Models\ImportRun;
use App\Models\User;
use App\Support\Authorization\PermissionChecker;
use App\Support\Import\ForeignKeyResolver;
use App\Support\Import\ImportableEntity;
use App\Support\Import\ImportableEntityRegistry;
use App\Support\Import\ImportColumnMatcher;
use App\Support\Import\ImportFieldCatalog;
use App\Support\Import\ImportFileException;
use App\Support\Import\Readers\TabularFile;
use App\Support\Storage\TemporaryObjectTransfer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Orquestra o assistente de importação: o arquivo fica no bucket temporário e todo trabalho pesado
 * (análise, simulação, gravação) roda na fila. A tela acompanha pelo canal realtime do run.
 */
class ImportRunService
{
    public const ACTION_ANALYZE = 'analyze';

    public const ACTION_VALIDATE = 'validate';

    public const ACTION_COMMIT = 'commit';

    public function __construct(
        private readonly ImportableEntityRegistry $registry,
        private readonly ImportFieldCatalog $catalog,
        private readonly ImportEngine $engine,
        private readonly TemporaryObjectTransfer $transfer,
    ) {}

    public function canImport(User $user, ImportableEntity $entity): bool
    {
        $permission = $entity->createPermission() ?? $entity->updatePermission();

        return PermissionChecker::userCan($user, 'platform.import_export.create')
            && ($permission === null || PermissionChecker::userCan($user, $permission));
    }

    /**
     * Registra o arquivo já enviado ao bucket temporário e enfileira a análise.
     */
    public function start(ImportableEntity $entity, User $user, string $key, string $name): ImportRun
    {
        $this->transfer->assertIncomingKey($key);
        $disk = Storage::disk($this->transfer->diskName());

        if (! $disk->exists($key)) {
            throw ValidationException::withMessages(['file' => 'O arquivo enviado não está mais disponível. Envie novamente.']);
        }

        $size = (int) $disk->size($key);
        $maxBytes = (int) config('import.max_bytes');

        if ($size > $maxBytes) {
            $disk->delete($key);

            throw ValidationException::withMessages(['file' => 'Arquivo grande demais (máximo '.intdiv($maxBytes, 1024 * 1024).' MB).']);
        }

        $extension = Str::lower(pathinfo($name, PATHINFO_EXTENSION));

        if (! in_array($extension, ['xlsx', 'xlsm', 'csv', 'txt', 'tsv', 'json'], true)) {
            $disk->delete($key);

            throw ValidationException::withMessages(['file' => 'Envie um arquivo Excel (.xlsx), CSV ou JSON.']);
        }

        $run = ImportRun::query()->create([
            'user_id' => $user->getKey(),
            'entity_key' => $entity->key(),
            'phase' => ImportRunPhase::Analyzing,
            'file_key' => $key,
            'file_name' => Str::limit($name, 250, ''),
            'file_size' => $size,
            'message' => 'Lendo o arquivo…',
            'started_at' => now(),
        ]);

        $this->dispatch($run, self::ACTION_ANALYZE);

        return $run;
    }

    /**
     * Salva o de/para e as regras e enfileira a simulação. Trocar a aba ou a linha do cabeçalho reanalisa o arquivo.
     *
     * @param  array<string, string|null>  $columnMap
     * @param  array<string, mixed>  $options
     */
    public function configure(ImportRun $run, ?string $sheet, int $headerRow, array $columnMap, array $options): ImportRun
    {
        if ($run->phase->isRunning() || $run->phase === ImportRunPhase::Completed) {
            throw ValidationException::withMessages(['import' => 'Esta importação não pode mais ser alterada.']);
        }

        if (($sheet !== null && $sheet !== $run->sheet) || $headerRow !== $run->header_row) {
            $run->update([
                'sheet' => $sheet ?? $run->sheet,
                'header_row' => max(1, $headerRow),
                'column_map' => null,
                'phase' => ImportRunPhase::Analyzing,
                'message' => 'Relendo o arquivo…',
                'summary' => null,
                'errors' => null,
                'error_count' => 0,
            ]);

            $this->dispatch($run, self::ACTION_ANALYZE);

            return $run;
        }

        $entity = $this->registry->get($run->entity_key);
        $fields = $this->catalog->keyed($entity);
        $map = $this->cleanMap($run, $columnMap, $fields);
        $options = $this->cleanOptions($entity, $options, $map, $fields);

        $run->update([
            'column_map' => $map,
            'options' => $options,
            'phase' => ImportRunPhase::Validating,
            'processed_rows' => 0,
            'message' => 'Simulando a importação…',
            'started_at' => now(),
        ]);

        $this->dispatch($run, self::ACTION_VALIDATE);

        return $run;
    }

    public function commit(ImportRun $run, User $user): ImportRun
    {
        $entity = $this->registry->get($run->entity_key);
        $mode = ImportMode::tryFrom((string) ($run->options['mode'] ?? '')) ?? ImportMode::CreateOnly;

        if ($mode !== ImportMode::CreateOnly && ($permission = $entity->updatePermission()) !== null && ! PermissionChecker::userCan($user, $permission)) {
            throw ValidationException::withMessages(['import' => 'Você não tem permissão para atualizar '.Str::lower($entity->label()).'.']);
        }

        if ($run->phase !== ImportRunPhase::Review || $run->error_count > 0 || $run->validated_hash !== $run->configurationHash()) {
            throw ValidationException::withMessages(['import' => 'Simule a importação de novo e corrija os erros antes de importar.']);
        }

        $run->update([
            'phase' => ImportRunPhase::Importing,
            'processed_rows' => 0,
            'message' => 'Importando…',
            'started_at' => now(),
        ]);

        $this->dispatch($run, self::ACTION_COMMIT);

        return $run;
    }

    public function discard(ImportRun $run): void
    {
        if ($run->phase->isRunning()) {
            throw ValidationException::withMessages(['import' => 'Aguarde a etapa em andamento terminar.']);
        }

        $this->deleteFile($run);
        $run->delete();
    }

    /**
     * Trabalho pesado, chamado pelo job dentro do tenant.
     */
    public function process(ImportRun $run, string $action, ?User $user): void
    {
        $path = null;

        try {
            $path = $this->download($run);

            match ($action) {
                self::ACTION_ANALYZE => $this->analyze($run, $path, $user),
                self::ACTION_VALIDATE => $this->execute($run, $path, $user, dryRun: true),
                self::ACTION_COMMIT => $this->execute($run, $path, $user, dryRun: false),
                default => throw new RuntimeException("Ação de importação desconhecida: {$action}"),
            };
        } catch (ImportFileException $exception) {
            $this->fail($run, $exception->getMessage(), $action === self::ACTION_ANALYZE);
        } finally {
            if ($path !== null) {
                @unlink($path);
            }
        }
    }

    public function fail(ImportRun $run, string $message, bool $terminal = true): void
    {
        $run->update([
            'phase' => $terminal ? ImportRunPhase::Failed : ImportRunPhase::Mapping,
            'message' => Str::limit($message, 480),
            'finished_at' => $terminal ? now() : null,
        ]);

        $this->broadcast($run);
    }

    /**
     * Estado completo do run para o assistente.
     *
     * @return array<string, mixed>
     */
    public function payload(ImportRun $run): array
    {
        $entity = $this->registry->get($run->entity_key);
        $previewErrors = (int) config('import.max_preview_errors', 200);

        return [
            'id' => $run->id,
            'entity' => ['key' => $entity->key(), 'label' => $entity->label(), 'singular' => $entity->singular()],
            'phase' => $run->phase->value,
            'phase_label' => $run->phase->label(),
            'file' => ['name' => $run->file_name, 'size' => $run->file_size, 'format' => $run->format],
            'sheets' => $run->sheets ?? [],
            'sheet' => $run->sheet,
            'header_row' => $run->header_row,
            'headers' => $run->headers ?? [],
            'sample' => $run->sample ?? [],
            'total_rows' => $run->total_rows,
            'column_map' => (object) ($run->column_map ?? []),
            'options' => $run->options ?? ['mode' => ImportMode::CreateOnly->value, 'match_key' => null, 'fk_policies' => []],
            'fields' => $run->headers !== null ? $this->catalog->fields($entity) : [],
            'match_keys' => $this->catalog->matchKeys($entity),
            'modes' => array_map(fn (ImportMode $mode) => ['value' => $mode->value, 'label' => $mode->label()], ImportMode::cases()),
            'summary' => $run->summary,
            'errors' => array_slice($run->errors ?? [], 0, $previewErrors),
            'error_count' => $run->error_count,
            'processed_rows' => $run->processed_rows,
            'message' => $run->message,
            'can_commit' => $run->phase === ImportRunPhase::Review
                && $run->error_count === 0
                && $run->validated_hash === $run->configurationHash()
                && (int) ($run->summary['processed'] ?? 0) > 0,
        ];
    }

    private function analyze(ImportRun $run, string $path, ?User $user): void
    {
        $file = TabularFile::open($path, $run->file_name, $run->sheet, $run->header_row);
        $headers = $file->headers();
        $maxRows = (int) config('import.max_rows', 50000);
        ['sample' => $sample, 'total' => $total] = $file->sampleAndCount((int) config('import.sample_rows', 5), $maxRows);

        if ($total > $maxRows) {
            throw new ImportFileException('O arquivo tem mais de '.number_format($maxRows, 0, ',', '.').' linhas. Divida em partes menores: cada importação é gravada de uma vez só.');
        }

        if ($total === 0) {
            throw new ImportFileException('Nenhuma linha de dados abaixo do cabeçalho.');
        }

        $entity = $this->registry->get($run->entity_key);
        $fields = $this->catalog->fields($entity);
        $signature = ImportColumnMatcher::signature($headers);
        $remembered = ImportRun::query()
            ->where('user_id', $run->user_id)
            ->where('entity_key', $run->entity_key)
            ->where('header_signature', $signature)
            ->whereKeyNot($run->getKey())
            ->whereNotNull('column_map')
            ->latest('updated_at')
            ->first();

        $suggestion = ImportColumnMatcher::suggest($headers, $fields);
        $map = $remembered?->column_map ?? $suggestion['map'];
        $keyed = $this->catalog->keyed($entity);

        $run->update([
            'format' => $file->format,
            'sheets' => $file->sheets(),
            'sheet' => $file->sheet(),
            'headers' => $headers,
            'sample' => array_map(fn (array $row) => array_map(fn (string $cell) => Str::limit($cell, 120), $row), $sample),
            'total_rows' => $total,
            'header_signature' => $signature,
            'column_map' => $map,
            'options' => $remembered?->options ?? $this->cleanOptions($entity, ['mode' => ImportMode::CreateOnly->value], $map, $keyed, $user),
            'summary' => ['suggestion' => $remembered !== null ? 'remembered' : 'auto', 'confidence' => $remembered !== null ? [] : $suggestion['confidence']],
            'phase' => ImportRunPhase::Mapping,
            'message' => null,
        ]);

        $this->broadcast($run);
    }

    private function execute(ImportRun $run, string $path, ?User $user, bool $dryRun): void
    {
        $outcome = $this->engine->run($run, $path, $dryRun, $user, function (int $processed) use ($run): void {
            $run->forceFill(['processed_rows' => $processed])->saveQuietly();
            $this->broadcast($run);
        });

        $summary = [...($run->summary ?? []), ...$outcome->summary()];

        if ($dryRun) {
            $run->update([
                'phase' => ImportRunPhase::Review,
                'summary' => $summary,
                'errors' => $outcome->errors,
                'error_count' => $outcome->errorCount,
                'processed_rows' => $outcome->processed,
                'validated_hash' => $run->configurationHash(),
                'message' => $outcome->aborted
                    ? 'Simulação interrompida: erros demais. Confira o de/para.'
                    : ($outcome->hasErrors() ? 'Corrija os erros e simule de novo.' : 'Tudo certo para importar.'),
            ]);
        } elseif ($outcome->committed) {
            $run->update([
                'phase' => ImportRunPhase::Completed,
                'summary' => $summary,
                'errors' => [],
                'error_count' => 0,
                'processed_rows' => $outcome->processed,
                'message' => 'Importação concluída.',
                'finished_at' => now(),
            ]);
            $this->deleteFile($run);
        } else {
            $run->update([
                'phase' => ImportRunPhase::Review,
                'summary' => $summary,
                'errors' => $outcome->errors,
                'error_count' => $outcome->errorCount,
                'processed_rows' => $outcome->processed,
                'validated_hash' => null,
                'message' => 'Nada foi gravado: surgiram erros durante a importação. Corrija e simule de novo.',
            ]);
        }

        $this->broadcast($run);
    }

    /**
     * @param  array<string, string|null>  $columnMap
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, string>
     */
    private function cleanMap(ImportRun $run, array $columnMap, array $fields): array
    {
        $headers = array_flip($run->headers ?? []);
        $map = [];
        $used = [];

        foreach ($columnMap as $header => $fieldKey) {
            if (! is_string($fieldKey) || $fieldKey === '' || ! isset($headers[$header])) {
                continue;
            }

            if (! isset($fields[$fieldKey])) {
                throw ValidationException::withMessages(['column_map' => "Campo desconhecido no de/para: {$fieldKey}."]);
            }

            if (isset($used[$fieldKey])) {
                throw ValidationException::withMessages(['column_map' => "O campo \"{$fields[$fieldKey]['label']}\" está ligado a mais de uma coluna ({$used[$fieldKey]} e {$header})."]);
            }

            $map[(string) $header] = $fieldKey;
            $used[$fieldKey] = (string) $header;
        }

        if ($map === []) {
            throw ValidationException::withMessages(['column_map' => 'Ligue ao menos uma coluna do arquivo a um campo.']);
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, string>  $map
     * @param  array<string, array<string, mixed>>  $fields
     * @return array{mode: string, match_key: ?string, fk_policies: array<string, string>}
     */
    private function cleanOptions(ImportableEntity $entity, array $options, array $map, array $fields, ?User $user = null): array
    {
        $mode = ImportMode::tryFrom((string) ($options['mode'] ?? '')) ?? ImportMode::CreateOnly;
        $matchKeys = array_column($this->catalog->matchKeys($entity), 'key');
        $mapped = array_flip($map);
        $matchKey = is_string($options['match_key'] ?? null) && in_array($options['match_key'], $matchKeys, true)
            ? $options['match_key']
            : collect($matchKeys)->first(fn (string $key) => isset($mapped[$key]) && $key !== 'id') ?? collect($matchKeys)->first(fn (string $key) => isset($mapped[$key]));

        if ($mode !== ImportMode::CreateOnly && ($matchKey === null || ! isset($mapped[$matchKey]))) {
            throw ValidationException::withMessages(['match_key' => 'Para atualizar registros, ligue ao arquivo a coluna usada como chave (ex.: documento, código ou ID).']);
        }

        $policies = [];
        $requested = (array) ($options['fk_policies'] ?? []);
        $actingUser = $user ?? auth()->user();

        foreach ($map as $fieldKey) {
            if (($fields[$fieldKey]['type'] ?? null) !== 'reference') {
                continue;
            }

            $policy = $requested[$fieldKey] ?? null;
            $policies[$fieldKey] = in_array($policy, [ForeignKeyResolver::POLICY_CREATE, ForeignKeyResolver::POLICY_ERROR, ForeignKeyResolver::POLICY_NULL], true)
                ? $policy
                : $this->engine->defaultPolicy($fields[$fieldKey], $actingUser instanceof User ? $actingUser : null);
        }

        return ['mode' => $mode->value, 'match_key' => $matchKey, 'fk_policies' => $policies];
    }

    private function dispatch(ImportRun $run, string $action): void
    {
        $this->broadcast($run);

        ProcessImportRunJob::dispatch((string) tenant('id'), $run->id, $action);
    }

    public function broadcast(ImportRun $run): void
    {
        $tenantId = tenant('id');

        if (! is_string($tenantId) || config('broadcasting.default') === 'null') {
            return;
        }

        try {
            event(new ImportRunProgressed(
                tenantId: $tenantId,
                runId: $run->id,
                phase: $run->phase->value,
                processed: (int) $run->processed_rows,
                total: $run->total_rows,
                message: $run->message,
            ));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Copia o objeto do bucket temporário para /tmp (o leitor de Excel precisa de arquivo local).
     */
    private function download(ImportRun $run): string
    {
        $this->transfer->assertIncomingKey($run->file_key);
        $stream = Storage::disk($this->transfer->diskName())->readStream($run->file_key);

        if (! is_resource($stream)) {
            throw new ImportFileException('O arquivo enviado expirou. Envie novamente.');
        }

        $extension = Str::lower(pathinfo($run->file_name, PATHINFO_EXTENSION)) ?: 'bin';
        $path = sys_get_temp_dir().'/import-'.$run->id.'-'.Str::random(8).'.'.$extension;
        $target = fopen($path, 'wb');

        try {
            stream_copy_to_stream($stream, $target);
        } finally {
            fclose($target);
            fclose($stream);
        }

        return $path;
    }

    private function deleteFile(ImportRun $run): void
    {
        try {
            Storage::disk($this->transfer->diskName())->delete($run->file_key);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
