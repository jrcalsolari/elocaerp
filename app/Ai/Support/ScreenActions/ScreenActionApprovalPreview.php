<?php

namespace App\Ai\Support\ScreenActions;

use App\Ai\Support\AiAssistantContext;
use App\Support\Status\StatusBehaviorResolver;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cartão de confirmação de uma ação de tela: rótulos do FormRequest, nomes no lugar dos ids de relação,
 * itens em linhas legíveis, registro alvo e nova situação. Nada específico por tela.
 */
class ScreenActionApprovalPreview
{
    /** @var list<string> campos de data da ação em exibição (mostrados em dd/mm/aaaa) */
    private array $dateFields = [];

    public const TOOL = 'ExecuteScreenActionTool';

    private const LABEL_ATTRIBUTES = ['number', 'name', 'trade_name', 'legal_name', 'title', 'code', 'sku', 'description'];

    public function __construct(
        private readonly ScreenActionCatalog $catalog,
        private readonly ScreenActionRunner $runner,
        private readonly FormRequestSchemaReader $schemaReader,
        private readonly ModelTableMap $models,
        private readonly RecordStateResolver $recordState,
        private readonly StatusModuleRegistry $statusModules,
        private readonly StatusBehaviorResolver $statusBehavior,
    ) {}

    public function handles(string $tool): bool
    {
        return $tool === self::TOOL;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    public function rows(array $arguments, ?AiAssistantContext $context): array
    {
        $action = $context !== null ? $this->catalog->find($context->route, (string) ($arguments['action'] ?? '')) : null;

        if ($action === null) {
            return [['label' => 'Ação', 'value' => (string) ($arguments['action'] ?? 'desconhecida'), 'source' => 'tela']];
        }

        $recordId = $this->recordId($action, $arguments, $context);
        $boundRequest = $this->runner->boundRequest($action, $recordId);
        $payload = is_array($arguments['payload'] ?? null) ? $arguments['payload'] : [];
        $rows = [];
        $record = $this->runner->resolveRecord($action, $recordId);

        if ($action->requiresRecord()) {
            $rows[] = ['label' => 'Registro', 'value' => $record !== null ? $this->label($record) : 'não encontrado', 'source' => 'tela'];
        }

        $attributes = $action->formRequest !== null ? $this->schemaReader->attributes($action->formRequest, $boundRequest) : [];
        $relations = $action->formRequest !== null ? $this->schemaReader->relations($action->formRequest, $boundRequest) : [];
        $options = $action->formRequest !== null ? $this->schemaReader->options($action->formRequest, $boundRequest) : [];
        $this->dateFields = $action->formRequest !== null ? $this->schemaReader->dateFields($action->formRequest, $boundRequest) : [];
        $transitionField = (string) config('ai_assistant.screen_actions.transition_field', 'status');
        $transitions = $record !== null ? ($this->recordState->stateFor($record)['transitions'] ?? null) : null;

        if (is_array($transitions)) {
            $options[$transitionField] = [...$transitions, ...($options[$transitionField] ?? [])];
        }

        if ($record !== null && isset($payload[$transitionField]) && is_scalar($payload[$transitionField])) {
            $options[$transitionField] = $this->withSituationLabels($record, (string) $payload[$transitionField], $options[$transitionField] ?? []);
        }

        foreach ($payload as $field => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if (is_array($value) && array_is_list($value) && isset($value[0]) && is_array($value[0])) {
                foreach ($value as $index => $item) {
                    $rows[] = [
                        'label' => $this->labelFor((string) $field, $attributes).(count($value) > 1 ? ' '.($index + 1) : ''),
                        'value' => $this->itemLine((string) $field, $item, $attributes, $relations, $options),
                        'source' => 'usuário',
                    ];
                }

                continue;
            }

            if (is_array($value) && ! array_is_list($value)) {
                foreach ($value as $key => $child) {
                    if ($child === null || $child === '' || $child === [] || is_array($child)) {
                        continue;
                    }

                    $path = $field.'.'.$key;
                    $rows[] = [
                        'label' => $this->labelFor($path, $attributes),
                        'value' => $this->display($path, $child, $relations, $options),
                        'source' => 'usuário',
                    ];
                }

                continue;
            }

            $rows[] = [
                'label' => $this->labelFor((string) $field, $attributes),
                'value' => $this->display((string) $field, $value, $relations, $options),
                'source' => 'usuário',
            ];
        }

        foreach ($this->runner->dryRunResult($action, $recordId) as $result) {
            $rows[] = [...$result, 'source' => 'tela'];
        }

        if ($action->irreversible) {
            $rows[] = ['label' => 'Atenção', 'value' => 'Ação com efeito externo ou difícil de desfazer. Confira antes de confirmar.', 'source' => 'tela'];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{action_label: string, confirm_label: string, message: string}
     */
    public function meta(array $arguments, ?AiAssistantContext $context): array
    {
        $action = $context !== null ? $this->catalog->find($context->route, (string) ($arguments['action'] ?? '')) : null;
        $summary = trim((string) ($arguments['summary'] ?? ''));

        return [
            'action_label' => $summary !== '' ? Str::limit($summary, 90) : Str::headline(Str::afterLast((string) ($arguments['action'] ?? 'ação'), '.')),
            'confirm_label' => 'Confirmar',
            'message' => $action?->irreversible
                ? 'Esta ação tem efeito externo ou não se desfaz facilmente. Revise e confirme para executar pela tela.'
                : 'Revise os dados abaixo e confirme para executar pela tela.',
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function recordId(ScreenAction $action, array $arguments, ?AiAssistantContext $context): ?string
    {
        $recordId = trim((string) ($arguments['record_id'] ?? ''));

        if ($recordId !== '' || ! $action->requiresRecord()) {
            return $recordId !== '' ? $recordId : null;
        }

        return $context?->currentRecord()['id'] ?? null;
    }

    /**
     * Rótulo do campo: attributes() do FormRequest, depois a tradução padrão de atributos de validação
     * (lang/{locale}/validation.php) e, por último, o nome do campo legível.
     *
     * @param  array<string, string>  $attributes
     */
    private function labelFor(string $path, array $attributes): string
    {
        $leaf = Str::afterLast($path, '.');
        $label = $attributes[$path] ?? $attributes[$leaf] ?? null;

        foreach ([$path, $leaf] as $key) {
            if ($label === null && Lang::has("validation.attributes.{$key}")) {
                $label = (string) __("validation.attributes.{$key}");
            }
        }

        return ucfirst($label ?? Str::headline($leaf));
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, string>  $attributes
     * @param  array<string, array{table: string, column: string, filters: array<string, mixed>}>  $relations
     * @param  array<string, list<array{value: string, label: string}>>  $options
     */
    private function itemLine(string $field, array $item, array $attributes, array $relations, array $options): string
    {
        return collect($item)
            ->reject(fn ($value) => $value === null || $value === '')
            ->map(function ($value, $key) use ($field, $attributes, $relations, $options) {
                $path = "{$field}.*.{$key}";

                return $this->labelFor($path, $attributes).': '.$this->display($path, $value, $relations, $options);
            })
            ->join(' · ');
    }

    /**
     * Situação mostrada pelo nome cadastrado em status_definitions, nunca pela chave técnica.
     *
     * @param  list<array{value: string, label: string}>  $options
     * @return list<array{value: string, label: string}>
     */
    private function withSituationLabels(Model $record, string $value, array $options): array
    {
        $entityType = $this->statusModules->entityTypeForRecord($record);

        if ($entityType === null) {
            return $options;
        }

        $label = $this->statusBehavior->definition($entityType, $value)?->label;

        if ($label === null || $label === '') {
            return $options;
        }

        return [['value' => $value, 'label' => (string) $label], ...$options];
    }

    /**
     * @param  array<string, array{table: string, column: string, filters: array<string, mixed>}>  $relations
     * @param  array<string, list<array{value: string, label: string}>>  $options
     */
    private function display(string $field, mixed $value, array $relations, array $options): mixed
    {
        if (in_array($field, $this->dateFields, true)) {
            return RelativeDate::display($value);
        }

        if (is_bool($value)) {
            return $value ? 'Sim' : 'Não';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        if (isset($options[$field])) {
            $match = collect($options[$field])->firstWhere('value', (string) $value);

            if ($match !== null) {
                return $match['label'];
            }
        }

        if (isset($relations[$field]) && is_scalar($value)) {
            $model = $this->models->modelFor($relations[$field]['table']);

            try {
                $related = $model !== null ? $model::query()->where($relations[$field]['column'], $value)->first() : null;
            } catch (Throwable) {
                $related = null;
            }

            return $related !== null ? $this->label($related) : $value.' (não encontrado)';
        }

        if (is_string($value) && preg_match('/^-?\\d+\\.\\d+$/', $value) === 1) {
            return rtrim(rtrim($value, '0'), '.');
        }

        return $value;
    }

    private function label(Model $record, bool $withParent = true): string
    {
        foreach (self::LABEL_ATTRIBUTES as $attribute) {
            $value = $record->getAttribute($attribute);

            if (is_scalar($value) && (string) $value !== '') {
                return Str::limit((string) $value, 80);
            }
        }

        $own = collect($record->getAttributes())
            ->first(fn ($value, string $attribute) => preg_match('/_(number|code|tag|name|title)$/', $attribute) && is_scalar($value) && (string) $value !== '');
        $parent = $withParent && ($own === null || is_numeric($own)) ? $this->parentLabel($record) : null;

        return match (true) {
            $own !== null && $parent !== null => Str::limit("{$parent} · {$own}", 80),
            $own !== null => Str::limit((string) $own, 80),
            $parent !== null => $parent,
            default => (string) $record->getKey(),
        };
    }

    /**
     * Registro sem nome nem número próprio (ex.: ciclo de faturamento, item) é identificado pelo registro pai.
     */
    private function parentLabel(Model $record): ?string
    {
        $labels = [];

        foreach ($record->getAttributes() as $attribute => $value) {
            if (! str_ends_with($attribute, '_id') || ! is_scalar($value) || in_array($attribute, ['branch_id', 'user_id', 'created_by', 'updated_by'], true)) {
                continue;
            }

            $parent = $this->parentRecord($record, $attribute, $value);

            if ($parent === null) {
                continue;
            }

            $label = $this->label($parent, false);

            if ($label !== (string) $parent->getKey()) {
                $labels[] = ['label' => $label, 'is_document' => filled($parent->getAttribute('number'))];
            }
        }

        return collect($labels)->sortByDesc('is_document')->first()['label'] ?? null;
    }

    /**
     * Pai pela relação belongsTo do model (ex.: origin_document_id → originDocument) ou, sem ela, pela tabela do nome do campo.
     */
    private function parentRecord(Model $record, string $attribute, mixed $value): ?Model
    {
        try {
            $relation = Str::camel(Str::beforeLast($attribute, '_id'));

            if (method_exists($record, $relation) && ($belongsTo = $record->{$relation}()) instanceof BelongsTo) {
                return $belongsTo->withoutGlobalScopes()->first();
            }

            $model = $this->models->modelFor(Str::plural(Str::beforeLast($attribute, '_id')));

            return $model !== null ? $model::query()->find($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
