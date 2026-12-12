<?php

namespace App\Construtor\Validation;

/**
 * QA estático: detecta schemas gerados pela IA com UX quebrada (botão/form desalinhados, colunas inventadas).
 */
class SchemaCoherenceValidator
{
    /** @var array<string, list<string>> */
    private const array KNOWN_FIELDS = [
        'partners' => ['name', 'document', 'email', 'phone', 'status', 'created_at', 'legal_name', 'trade_name'],
        'products' => ['sku', 'name', 'description', 'sale_price', 'cost_price', 'status'],
        'commercial-documents' => ['number', 'type', 'status', 'total', 'issue_date', 'end_date', 'valid_until'],
        'financial-titles' => ['description', 'amount', 'due_date', 'status', 'type'],
    ];

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public function validate(array $schema): array
    {
        $errors = [];
        $components = $this->flattenComponents($schema['layout']['components'] ?? []);
        $buttons = array_values(array_filter($components, fn (array $c) => ($c['type'] ?? '') === 'button'));
        $forms = array_values(array_filter($components, fn (array $c) => ($c['type'] ?? '') === 'form'));
        $tables = array_values(array_filter($components, fn (array $c) => ($c['type'] ?? '') === 'table'));

        foreach ($forms as $form) {
            $visibleWhen = $form['visibleWhen'] ?? null;

            if (! is_array($visibleWhen)) {
                continue;
            }

            $key = $visibleWhen['ui'] ?? $visibleWhen['key'] ?? null;

            if (! is_string($key) || $key === '') {
                continue;
            }

            $buttonKeys = array_values(array_filter(array_map(
                fn (array $button) => is_array($button['action'] ?? null) ? ($button['action']['key'] ?? null) : null,
                $buttons,
            )));

            if ($buttonKeys === []) {
                $errors[] = "Formulário oculto ({$form['id']}) sem botão toggle/setUi correspondente (key={$key}).";
            } elseif (! in_array($key, $buttonKeys, true)) {
                $errors[] = "Form key={$key} não corresponde aos botões: ".implode(', ', $buttonKeys).'.';
            }
        }

        foreach ($buttons as $button) {
            $action = $button['action'] ?? null;

            if (! is_array($action) || ! in_array($action['type'] ?? '', ['toggleUi', 'setUi'], true)) {
                continue;
            }

            $key = $action['key'] ?? null;

            if (! is_string($key) || $forms === []) {
                continue;
            }

            $formKeys = array_values(array_filter(array_map(function (array $form) {
                $visibleWhen = $form['visibleWhen'] ?? null;

                if (! is_array($visibleWhen)) {
                    return null;
                }

                return $visibleWhen['ui'] ?? $visibleWhen['key'] ?? null;
            }, $forms)));

            if ($formKeys !== [] && ! in_array($key, $formKeys, true)) {
                $label = $button['label'] ?? $button['id'] ?? 'botão';
                $errors[] = "Botão \"{$label}\" usa key={$key} mas nenhum form visibleWhen usa essa chave.";
            }
        }

        foreach ($tables as $table) {
            $path = $table['dataSource']['api']['path'] ?? null;

            if (! is_string($path)) {
                continue;
            }

            $allowed = $this->allowedFieldsForPath($path);

            if ($allowed === null) {
                continue;
            }

            foreach ($table['columns'] ?? [] as $column) {
                if (($column['type'] ?? '') === 'actions' || (($column['field'] ?? '') === 'actions' && is_array($column['actions'] ?? null))) {
                    continue;
                }

                $field = $column['field'] ?? null;

                if (is_string($field) && $field !== '' && ! in_array($field, $allowed, true)) {
                    $errors[] = "Coluna \"{$field}\" não existe na API de {$path} (use: ".implode(', ', array_slice($allowed, 0, 6)).').';
                }
            }
        }

        return array_values(array_unique($errors));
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

    /**
     * @return list<string>|null
     */
    private function allowedFieldsForPath(string $path): ?array
    {
        foreach (self::KNOWN_FIELDS as $segment => $fields) {
            if (str_contains($path, $segment)) {
                return $fields;
            }
        }

        return null;
    }
}
