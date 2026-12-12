<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Enums\ImportMode;
use App\Models\ImportRun;
use App\Models\User;
use App\Support\Activation\ActivationExecution;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\Import\ForeignKeyResolver;
use App\Support\Import\ImportableEntity;
use App\Support\Import\ImportableEntityRegistry;
use App\Support\Import\ImportFieldCatalog;
use App\Support\Import\ImportValueNormalizer;
use App\Support\Import\Readers\TabularFile;
use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Executa a importação de um arquivo em UMA transação: qualquer erro desfaz tudo.
 *
 * A simulação percorre exatamente o mesmo caminho (inclusive criar relacionamentos e gravar pelos
 * services da tela) e sempre termina em rollback, então a revisão mostra o que de fato aconteceria.
 *
 * Por linha: converte os valores → resolve relacionamentos → acha o existente pela chave → valida com
 * a regra da tela → grava pelo service da tela → grava colunas extras e campos personalizados.
 */
final class ImportEngine
{
    public function __construct(
        private readonly ImportableEntityRegistry $registry,
        private readonly ImportFieldCatalog $catalog,
    ) {}

    /**
     * @param  Closure(int $processed): void|null  $onProgress
     */
    public function run(ImportRun $run, string $path, bool $dryRun, ?User $user, ?Closure $onProgress = null): ImportOutcome
    {
        $entity = $this->registry->get($run->entity_key);
        $fields = $this->catalog->keyed($entity);
        $options = $run->options ?? [];
        $mode = ImportMode::tryFrom((string) ($options['mode'] ?? '')) ?? ImportMode::CreateOnly;
        $matchKey = $mode === ImportMode::CreateOnly ? null : (string) ($options['match_key'] ?? 'id');
        $policies = (array) ($options['fk_policies'] ?? []);

        $file = TabularFile::open($path, $run->file_name, $run->sheet, $run->header_row);
        $headers = $file->headers();
        $mapping = $this->columnIndexes($headers, $run->column_map ?? [], $fields);

        $resolver = new ForeignKeyResolver($this->registry, $user);
        $outcome = new ImportOutcome(
            maxStoredErrors: (int) config('import.max_stored_errors', 1000),
            abortAfterErrors: (int) config('import.abort_after_errors', 5000),
        );
        $progressEvery = max(1, (int) config('import.progress_every', 200));
        $seenKeys = [];
        $tableColumns = array_flip(Schema::getColumnListing($entity->table()));

        $connection = DB::connection();
        $connection->beginTransaction();

        try {
            ActivationExecution::run(function () use (
                $file, $entity, $fields, $mapping, $mode, $matchKey, $policies, $resolver, $outcome,
                $onProgress, $progressEvery, &$seenKeys, $tableColumns, $headers
            ): void {
                foreach ($file->dataRows() as $line => $cells) {
                    if ($outcome->shouldAbort()) {
                        break;
                    }

                    $this->importRow(
                        line: $line,
                        cells: $cells,
                        headers: $headers,
                        entity: $entity,
                        fields: $fields,
                        mapping: $mapping,
                        mode: $mode,
                        matchKey: $matchKey,
                        policies: $policies,
                        resolver: $resolver,
                        outcome: $outcome,
                        seenKeys: $seenKeys,
                        tableColumns: $tableColumns,
                    );

                    if ($onProgress !== null && $outcome->processed % $progressEvery === 0) {
                        $onProgress($outcome->processed);
                    }
                }
            });
        } catch (Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }

        $outcome->unresolved = $this->unresolvedSummary($resolver, $fields, $policies);

        if ($dryRun || $outcome->hasErrors()) {
            $connection->rollBack();
            $outcome->committed = false;
        } else {
            $connection->commit();
            $outcome->committed = true;
        }

        if ($onProgress !== null) {
            $onProgress($outcome->processed);
        }

        return $outcome;
    }

    /**
     * Política padrão de cada relacionamento: criar quando o cadastro relacionado aceita criação automática.
     *
     * @param  array<string, mixed>  $field
     */
    public function defaultPolicy(array $field, ?User $user): string
    {
        $resolver = new ForeignKeyResolver($this->registry, $user);

        return $resolver->creationTarget($field)['entity'] !== null
            ? ForeignKeyResolver::POLICY_CREATE
            : ForeignKeyResolver::POLICY_ERROR;
    }

    /**
     * @param  list<string>  $cells
     * @param  list<string>  $headers
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<int, string>  $mapping  índice da coluna => campo
     * @param  array<string, string>  $policies
     * @param  array<string, int>  $seenKeys
     * @param  array<string, int>  $tableColumns
     */
    private function importRow(
        int $line,
        array $cells,
        array $headers,
        ImportableEntity $entity,
        array $fields,
        array $mapping,
        ImportMode $mode,
        ?string $matchKey,
        array $policies,
        ForeignKeyResolver $resolver,
        ImportOutcome $outcome,
        array &$seenKeys,
        array $tableColumns,
    ): void {
        $outcome->processed++;
        $values = [];
        $rowErrors = 0;

        foreach ($mapping as $index => $fieldKey) {
            $field = $fields[$fieldKey];
            $raw = $cells[$index] ?? '';

            if ($field['type'] === 'reference') {
                $resolved = $resolver->resolve($field, $raw, (string) ($policies[$fieldKey] ?? ForeignKeyResolver::POLICY_ERROR));
            } else {
                $resolved = ImportValueNormalizer::cast($raw, $field);
            }

            if ($resolved['error'] !== null) {
                $outcome->addError($line, $headers[$index], $field['label'], $raw, $resolved['error']);
                $rowErrors++;

                continue;
            }

            if ($resolved['value'] !== null || ! array_key_exists($fieldKey, $values)) {
                $values[$fieldKey] = $resolved['value'];
            }
        }

        if ($rowErrors > 0) {
            return;
        }

        $existing = null;

        if ($matchKey !== null) {
            $keyValue = $values[$matchKey] ?? null;

            if (blank($keyValue)) {
                $this->rowError($outcome, $line, $headers, $mapping, $fields, $matchKey, '', 'chave de correspondência vazia');

                return;
            }

            $existing = $this->findExisting($entity, $matchKey, $keyValue, $tableColumns);

            if ($existing === null && $mode === ImportMode::UpdateOnly) {
                $this->rowError($outcome, $line, $headers, $mapping, $fields, $matchKey, (string) $keyValue, 'nenhum registro com este valor para atualizar');

                return;
            }
        }

        $duplicateKey = $this->duplicateKey($entity, $matchKey, $values);

        if ($duplicateKey !== null) {
            if (isset($seenKeys[$duplicateKey['token']])) {
                $this->rowError($outcome, $line, $headers, $mapping, $fields, $duplicateKey['field'], (string) $values[$duplicateKey['field']], 'repetido no arquivo (linha '.$seenKeys[$duplicateKey['token']].')');

                return;
            }

            $seenKeys[$duplicateKey['token']] = $line;
        }

        if ($existing !== null && ($reason = $entity->lockReason($existing)) !== null) {
            $outcome->addError($line, '—', 'Registro', $this->recordLabel($entity, $existing), $reason);

            return;
        }

        [$requestValues, $extraValues, $customValues] = $this->split($values, $fields, $matchKey);

        $payload = $existing === null ? [...$entity->defaults(), ...$requestValues] : $requestValues;

        if ($customValues !== []) {
            $payload['custom_fields'] = [...((array) ($existing?->getAttribute('custom_fields') ?? [])), ...$customValues];
        }

        $payload = $entity->preparePayload([...$payload, ...$entity->forcedValues()], $existing);
        $validation = $entity->validate($payload, $existing);

        if (! $validation['valid'] && $existing !== null) {
            $completed = $this->completeWithCurrentValues($payload, $validation['errors'], $existing, $fields);

            if ($completed !== null) {
                $payload = $completed;
                $validation = $entity->validate($payload, $existing);
            }
        }

        if (! $validation['valid']) {
            foreach ($validation['errors'] as $key => $messages) {
                $fieldKey = Str::before((string) $key, '.');
                $fieldKey = $fieldKey === 'custom_fields' ? (string) $key : $fieldKey;
                $this->rowError($outcome, $line, $headers, $mapping, $fields, $fieldKey, (string) Arr::get($payload, (string) $key, ''), (string) ($messages[0] ?? 'inválido'));
            }

            return;
        }

        $data = [...$validation['data'], ...array_diff_key($entity->forcedValues(), $validation['data'])];

        if ($customValues !== [] && ! array_key_exists('custom_fields', $data)) {
            $data['custom_fields'] = $payload['custom_fields'];
        }

        try {
            DB::transaction(function () use ($entity, $existing, $data, $extraValues, $tableColumns, $outcome): void {
                $record = $existing === null ? $entity->create($data) : $entity->update($existing, $data);
                $extra = array_intersect_key($extraValues, $tableColumns);

                if ($extra !== []) {
                    $record->forceFill($extra)->save();
                }

                $existing === null ? $outcome->created++ : $outcome->updated++;
            });
        } catch (Throwable $exception) {
            $outcome->addError($line, '—', 'Registro', '', $this->friendlyException($exception));
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array<string, mixed>>  $fields
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>}
     */
    private function split(array $values, array $fields, ?string $matchKey): array
    {
        $request = [];
        $extra = [];
        $custom = [];

        foreach ($values as $key => $value) {
            if ($fields[$key]['source'] === 'match') {
                continue;
            }

            match ($fields[$key]['source']) {
                'custom' => $custom[Str::after($key, 'custom_fields.')] = $value,
                'column' => $extra[$key] = $value,
                default => Arr::set($request, $key, $value),
            };
        }

        return [$request, $extra, $custom];
    }

    /**
     * Na alteração, só os campos do arquivo são enviados. Quando a regra da tela exige um campo que o arquivo
     * não trouxe (validação de registro completo), ele é completado com o valor atual do registro.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, list<string>>  $errors
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, mixed>|null
     */
    private function completeWithCurrentValues(array $payload, array $errors, Model $existing, array $fields): ?array
    {
        $current = $this->currentValues($existing, $fields);
        $missing = array_filter(
            array_map(fn ($key) => Str::before((string) $key, '.'), array_keys($errors)),
            fn (string $key) => ! array_key_exists($key, $payload) && array_key_exists($key, $current),
        );

        if ($missing === []) {
            return null;
        }

        foreach ($missing as $key) {
            $payload[$key] = $current[$key];
        }

        return $payload;
    }

    /**
     * Valores atuais do registro para os campos da tela.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function currentValues(Model $record, array $fields): array
    {
        $values = [];

        foreach ($fields as $key => $field) {
            if ($field['source'] !== 'request') {
                continue;
            }

            $value = $record->getAttribute($key);

            $values[$key] = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $field['type'] === 'datetime' ? $value->format('Y-m-d H:i:s') : $value->format('Y-m-d'),
                default => $value,
            };
        }

        return array_filter($values, fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, int>  $tableColumns
     */
    private function findExisting(ImportableEntity $entity, string $matchKey, mixed $value, array $tableColumns): ?Model
    {
        $query = $entity->query();

        if ($matchKey === 'document' && isset($tableColumns['document_digits'])) {
            $digits = BrazilianInputNormalizer::digitsOnly((string) $value);

            return $digits === null || $digits === '' ? null : $query->where('document_digits', $digits)->first();
        }

        if (in_array($matchKey, ['sku', 'gtin'], true) && isset($tableColumns[$matchKey.'_key'])) {
            return $query->whereRaw('LOWER('.$matchKey.') = ?', [mb_strtolower(trim((string) $value))])->first();
        }

        if ($matchKey === 'id') {
            return Str::isUuid((string) $value) ? $query->whereKey($value)->first() : null;
        }

        return $query->whereRaw('LOWER('.DB::connection()->getQueryGrammar()->wrap($matchKey).') = ?', [mb_strtolower(trim((string) $value))])->first();
    }

    /**
     * Chave que não pode se repetir no arquivo: a de correspondência ou, sem ela, o documento/código/SKU.
     *
     * @param  array<string, mixed>  $values
     * @return array{field: string, token: string}|null
     */
    private function duplicateKey(ImportableEntity $entity, ?string $matchKey, array $values): ?array
    {
        foreach (array_filter([$matchKey, 'document', 'sku', 'code']) as $candidate) {
            if (! blank($values[$candidate] ?? null)) {
                $value = (string) $values[$candidate];
                $token = $candidate === 'document' ? (BrazilianInputNormalizer::digitsOnly($value) ?? $value) : Str::lower(trim($value));

                return ['field' => $candidate, 'token' => $candidate.'|'.$token];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $headers
     * @param  array<int, string>  $mapping
     * @param  array<string, array<string, mixed>>  $fields
     */
    private function rowError(ImportOutcome $outcome, int $line, array $headers, array $mapping, array $fields, string $fieldKey, string $value, string $message): void
    {
        $index = array_search($fieldKey, $mapping, true);

        $outcome->addError(
            $line,
            $index !== false ? $headers[$index] : '—',
            $fields[$fieldKey]['label'] ?? Str::ucfirst(str_replace('_', ' ', $fieldKey)),
            $value,
            $message,
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, string>  $columnMap  nome da coluna => campo
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<int, string>
     */
    private function columnIndexes(array $headers, array $columnMap, array $fields): array
    {
        $mapping = [];

        foreach ($headers as $index => $header) {
            $fieldKey = $columnMap[$header] ?? null;

            if (is_string($fieldKey) && isset($fields[$fieldKey])) {
                $mapping[$index] = $fieldKey;
            }
        }

        return $mapping;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<string, string>  $policies
     * @return list<array<string, mixed>>
     */
    private function unresolvedSummary(ForeignKeyResolver $resolver, array $fields, array $policies): array
    {
        $limit = (int) config('import.unresolved_sample', 12);
        $summary = [];

        foreach ($resolver->unresolved() as $fieldKey => $values) {
            $field = $fields[$fieldKey];
            $target = $resolver->creationTarget($field);

            $summary[] = [
                'field' => $fieldKey,
                'label' => $field['label'],
                'entity_label' => $target['entity']?->label() ?? $field['reference']['entity_label'] ?? $field['label'],
                'policy' => (string) ($policies[$fieldKey] ?? ForeignKeyResolver::POLICY_ERROR),
                'creatable' => $target['entity'] !== null,
                'reason' => $target['reason'],
                'required' => (bool) $field['required'],
                'distinct' => count($values),
                'rows' => array_sum(array_column($values, 'count')),
                'created' => count(array_filter($values, fn (array $value) => $value['created'])),
                'values' => array_slice(array_values(array_map(fn (array $value) => $value['value'], $values)), 0, $limit),
            ];
        }

        return $summary;
    }

    private function recordLabel(ImportableEntity $entity, Model $record): string
    {
        return (string) ($record->getAttribute($entity->displayColumn()) ?? $record->getKey());
    }

    private function friendlyException(Throwable $exception): string
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'Duplicate entry') || str_contains($message, 'UNIQUE constraint failed')) {
            return 'já existe um registro com este valor único (código, nome ou documento)';
        }

        if (str_contains($message, 'cannot be null') || str_contains($message, 'NOT NULL constraint failed')) {
            preg_match("/Column '([^']+)'|NOT NULL constraint failed: [a-z_]+\.([a-z_]+)/", $message, $match);

            return 'campo obrigatório não informado'.(($match[1] ?? $match[2] ?? '') !== '' ? ' ('.($match[1] ?: $match[2]).')' : '');
        }

        return Str::limit($message, 200);
    }
}
