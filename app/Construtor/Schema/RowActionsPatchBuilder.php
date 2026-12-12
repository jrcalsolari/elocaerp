<?php

namespace App\Construtor\Schema;

use App\Construtor\Validation\SchemaIntentValidator;

/**
 * Aplica coluna Ações (editar/excluir) de forma determinística quando a IA falha.
 *
 * @deprecated v3 codegen — usar templates TSX; mantido apenas para render_mode=schema
 */
class RowActionsPatchBuilder
{
    public function __construct(
        private readonly SchemaIntentValidator $intentValidator,
    ) {}

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    public function tryApply(string $userMessage, array $schema): ?array
    {
        if ($this->intentValidator->isAlreadySatisfied($userMessage, $schema)) {
            return null;
        }

        if ($this->intentValidator->missingRowActionErrors($userMessage, $schema) === []) {
            return null;
        }

        $table = $this->findTable($schema);

        if ($table === null) {
            return null;
        }

        $tableId = (string) ($table['id'] ?? '');
        $collectionPath = (string) ($table['dataSource']['api']['path'] ?? '');

        if ($tableId === '' || $collectionPath === '') {
            return null;
        }

        $uiKey = $this->findFormUiKey($schema);

        if ($uiKey === null) {
            return null;
        }

        $form = $this->findFormByUiKey($schema, $uiKey);
        $editFields = $this->resolveEditFields($form, $table);
        $entityLabel = $this->entityLabel($collectionPath);
        $prefix = $this->entityPrefix($collectionPath);
        $message = mb_strtolower($userMessage);

        $needsEdit = $this->intentValidator->mentionsRowEdit($message)
            && ! $this->intentValidator->schemaHasEditRow($schema);
        $needsDelete = $this->intentValidator->mentionsRowDelete($message)
            && ! $this->intentValidator->schemaHasRowDelete($schema);

        $operations = [];

        if ($needsEdit || $needsDelete) {
            if ($this->findActionsColumn($table) === null) {
                $actions = [];

                if ($needsEdit) {
                    $actions[] = [
                        'id' => "edit-{$prefix}",
                        'label' => 'Editar',
                        'icon' => 'pen',
                        'variant' => 'secondary',
                        'action' => [
                            'type' => 'editRow',
                            'uiKey' => $uiKey,
                            'fields' => $editFields,
                        ],
                    ];
                }

                if ($needsDelete) {
                    $actions[] = [
                        'id' => "delete-{$prefix}",
                        'label' => 'Excluir',
                        'icon' => 'trash',
                        'variant' => 'secondary',
                        'action' => [
                            'type' => 'api',
                            'confirm' => "Deseja realmente excluir este {$entityLabel}?",
                            'api' => [
                                'method' => 'DELETE',
                                'path' => "{$collectionPath}/{{row.id}}",
                            ],
                        ],
                    ];
                }

                $operations[] = [
                    'action' => 'appendColumn',
                    'id' => $tableId,
                    'column' => [
                        'type' => 'actions',
                        'label' => 'Ações',
                        'actions' => $actions,
                    ],
                ];
            }
        }

        if ($needsEdit && $form !== null) {
            $formId = (string) ($form['id'] ?? '');

            if ($formId !== '') {
                $formChanges = $this->formChangesForEdit($form, $collectionPath);

                if ($formChanges !== []) {
                    $operations[] = [
                        'action' => 'update',
                        'id' => $formId,
                        'changes' => $formChanges,
                    ];
                }
            }

            $buttonId = $this->findToggleButtonId($schema, $uiKey);

            if ($buttonId !== null) {
                $operations[] = [
                    'action' => 'update',
                    'id' => $buttonId,
                    'changes' => [
                        'action' => [
                            'type' => 'toggleUi',
                            'key' => $uiKey,
                            'resetForm' => true,
                        ],
                    ],
                ];
            }
        }

        if ($operations === []) {
            return null;
        }

        $patched = PatchApplier::apply($schema, ['operations' => $operations]);

        return $this->intentValidator->isAlreadySatisfied($userMessage, $patched)
            ? $patched
            : null;
    }

    public function successMessage(string $userMessage): string
    {
        $message = mb_strtolower($userMessage);

        if ($this->intentValidator->mentionsRowEdit($message)
            && $this->intentValidator->mentionsRowDelete($message)) {
            return 'Adicionei a coluna Ações com Editar e Excluir na tabela. Ao excluir, uma confirmação será exibida.';
        }

        if ($this->intentValidator->mentionsRowDelete($message)) {
            return 'Adicionei a opção de excluir na coluna Ações, com confirmação antes de apagar.';
        }

        return 'Adicionei a opção de editar na coluna Ações da tabela.';
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    private function findTable(array $schema): ?array
    {
        foreach ($this->flattenComponents($schema['layout']['components'] ?? []) as $component) {
            if (($component['type'] ?? '') === 'table') {
                return $component;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function findFormUiKey(array $schema): ?string
    {
        foreach ($this->flattenComponents($schema['layout']['components'] ?? []) as $component) {
            if (($component['type'] ?? '') !== 'form') {
                continue;
            }

            $uiKey = $component['visibleWhen']['ui'] ?? null;

            if (is_string($uiKey) && $uiKey !== '') {
                return $uiKey;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    private function findFormByUiKey(array $schema, string $uiKey): ?array
    {
        foreach ($this->flattenComponents($schema['layout']['components'] ?? []) as $component) {
            if (($component['type'] ?? '') === 'form' && ($component['visibleWhen']['ui'] ?? '') === $uiKey) {
                return $component;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function findToggleButtonId(array $schema, string $uiKey): ?string
    {
        foreach ($this->flattenComponents($schema['layout']['components'] ?? []) as $component) {
            if (($component['type'] ?? '') !== 'button') {
                continue;
            }

            $action = is_array($component['action'] ?? null) ? $component['action'] : [];
            $key = $action['key'] ?? null;

            if ($key === $uiKey) {
                return is_string($component['id'] ?? null) ? $component['id'] : null;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $table
     * @return array<string, mixed>|null
     */
    private function findActionsColumn(array $table): ?array
    {
        foreach ($table['columns'] ?? [] as $column) {
            if (! is_array($column)) {
                continue;
            }

            if (($column['type'] ?? '') === 'actions' || is_array($column['actions'] ?? null)) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $form
     * @param  array<string, mixed>  $table
     * @return list<string>
     */
    private function resolveEditFields(?array $form, array $table): array
    {
        $fields = ['id'];

        if ($form !== null) {
            foreach ($form['fields'] ?? [] as $field) {
                if (! is_array($field)) {
                    continue;
                }

                $bindTo = (string) ($field['bindTo'] ?? '');

                if (str_starts_with($bindTo, 'form.')) {
                    $fields[] = substr($bindTo, 5);
                }
            }
        }

        if (count($fields) === 1) {
            foreach ($table['columns'] ?? [] as $column) {
                if (! is_array($column)) {
                    continue;
                }

                $field = $column['field'] ?? null;

                if (is_string($field) && $field !== '' && $field !== 'actions') {
                    $fields[] = $field;
                }
            }
        }

        return array_values(array_unique($fields));
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    private function formChangesForEdit(array $form, string $collectionPath): array
    {
        $changes = [];
        $fields = $form['fields'] ?? [];
        $hasHiddenId = false;

        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }

            if (($field['bindTo'] ?? '') === 'form.id' || ($field['id'] ?? '') === 'field-id') {
                $hasHiddenId = true;

                break;
            }
        }

        if (! $hasHiddenId) {
            $changes['fields'] = array_merge([
                [
                    'id' => 'field-id',
                    'type' => 'hidden',
                    'label' => '',
                    'bindTo' => 'form.id',
                ],
            ], $fields);
        }

        $api = is_array($form['submit']['action']['api'] ?? null)
            ? $form['submit']['action']['api']
            : [];

        if (! isset($api['update'])) {
            $changes['submit'] = [
                'action' => [
                    'api' => array_replace_recursive($api, [
                        'update' => [
                            'method' => 'PATCH',
                            'path' => "{$collectionPath}/{{form.id}}",
                        ],
                    ]),
                ],
            ];

            if (isset($form['submit']['label'])) {
                $changes['submit']['label'] = $form['submit']['label'];
            }
        }

        return $changes;
    }

    private function entityLabel(string $collectionPath): string
    {
        return match ($this->entityPrefix($collectionPath)) {
            'client' => 'cliente',
            'lead' => 'lead',
            'product' => 'produto',
            'supplier' => 'fornecedor',
            'carrier' => 'transportadora',
            'employee' => 'funcionário',
            default => 'registro',
        };
    }

    private function entityPrefix(string $collectionPath): string
    {
        $segment = trim((string) str($collectionPath)->afterLast('/'));

        return match ($segment) {
            'clients' => 'client',
            'leads' => 'lead',
            'products' => 'product',
            'suppliers' => 'supplier',
            'carriers' => 'carrier',
            'employees' => 'employee',
            default => str($segment)->singular()->toString(),
        };
    }

    /**
     * @param  list<mixed>  $components
     * @return list<array<string, mixed>>
     */
    private function flattenComponents(array $components): array
    {
        $flat = [];

        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $flat[] = $component;

            if (isset($component['components']) && is_array($component['components'])) {
                $flat = array_merge($flat, $this->flattenComponents($component['components']));
            }
        }

        return $flat;
    }
}
