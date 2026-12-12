<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundPrincipalRunMode;
use App\Enums\InboundWebhookOperationMode;
use App\Models\InboundWebhook;
use Illuminate\Support\Str;

/**
 * Estrutura do de/para: normaliza o que vem da tela, recusa o que é inválido e aponta pendências
 * (campos obrigatórios do destino ainda sem origem).
 */
class InboundMappingValidator
{
    public function __construct(
        private readonly InboundTargetRegistry $targets,
        private readonly InboundTargetFieldCatalog $fields,
        private readonly PayloadPathResolver $paths,
    ) {}

    /**
     * @param  array<string, mixed>  $mapping
     * @return array{fields: list<array<string, mixed>>, children: list<array<string, mixed>>}
     */
    public function normalize(array $mapping): array
    {
        return [
            'fields' => $this->normalizeFields((array) ($mapping['fields'] ?? [])),
            'children' => array_values(array_map(fn ($child) => [
                'child' => (string) ($child['child'] ?? ''),
                'source' => (string) ($child['source'] ?? ''),
                'fields' => $this->normalizeFields((array) ($child['fields'] ?? [])),
            ], array_filter((array) ($mapping['children'] ?? []), fn ($child) => is_array($child) && filled($child['child'] ?? null)))),
        ];
    }

    /**
     * Ações condicionais vindas da tela: chave estável, condições e de/para normalizados.
     *
     * @param  array<mixed>  $routes
     * @return list<array<string, mixed>>
     */
    public function normalizeRoutes(array $routes): array
    {
        $normalized = [];

        foreach ($routes as $route) {
            if (! is_array($route)) {
                continue;
            }

            $key = (string) ($route['key'] ?? '');

            $normalized[] = [
                'key' => preg_match('/^[a-z0-9_]{2,40}$/', $key) === 1 && $key !== InboundRoute::PRINCIPAL_KEY && ! in_array($key, array_column($normalized, 'key'), true)
                    ? $key
                    : $this->routeKey((string) ($route['name'] ?? ''), $normalized),
                'name' => trim((string) ($route['name'] ?? '')) ?: 'Ação '.(count($normalized) + 1),
                'enabled' => (bool) ($route['enabled'] ?? true),
                'stop_after' => (bool) ($route['stop_after'] ?? false),
                'conditions' => InboundFilterEvaluator::normalize((array) ($route['conditions'] ?? [])),
                'target_key' => (string) ($route['target_key'] ?? ''),
                'operation_mode' => InboundWebhookOperationMode::tryFrom((string) ($route['operation_mode'] ?? ''))?->value ?? InboundWebhookOperationMode::Upsert->value,
                'external_id_path' => filled($route['external_id_path'] ?? null) ? trim((string) $route['external_id_path']) : null,
                'mapping' => $this->normalize((array) ($route['mapping'] ?? [])),
            ];
        }

        return $normalized;
    }

    /**
     * Chave legível e única da ação (usada em $actions.<chave>.id), derivada do nome.
     *
     * @param  list<array<string, mixed>>  $existing
     */
    private function routeKey(string $name, array $existing): string
    {
        $base = Str::limit(Str::slug($name, '_'), 30, '') ?: 'acao';
        $base = $base === InboundRoute::PRINCIPAL_KEY ? 'acao_principal' : $base;
        $taken = array_column($existing, 'key');
        $key = $base;

        for ($suffix = 2; in_array($key, $taken, true); $suffix++) {
            $key = $base.'_'.$suffix;
        }

        return $key;
    }

    /**
     * Erros das ações condicionais, por chave do formulário (routes.0.target_key, routes.0.mapping.fields.1.source…).
     *
     * @param  list<array<string, mixed>>  $routes
     * @return array<string, string>
     */
    public function routeErrors(array $routes): array
    {
        $errors = [];

        foreach ($routes as $index => $route) {
            if ($this->targets->find((string) $route['target_key']) === null) {
                $errors["routes.{$index}.target_key"] = 'Escolha o destino desta ação.';

                continue;
            }

            foreach ($route['conditions']['rules'] as $ruleIndex => $rule) {
                if (! $this->paths->isValid($rule['path'])) {
                    $errors["routes.{$index}.conditions.rules.{$ruleIndex}.path"] = 'Caminho inválido. Use o formato $.campo.';
                }
            }

            if ($route['external_id_path'] !== null && ! $this->paths->isValid($route['external_id_path'])) {
                $errors["routes.{$index}.external_id_path"] = 'Caminho inválido. Use o formato $.campo.';
            }

            foreach ($this->errors($route['mapping'], (string) $route['target_key']) as $key => $message) {
                $errors["routes.{$index}.{$key}"] = $message;
            }
        }

        return $errors;
    }

    /**
     * Erros que impedem salvar, por chave de campo do formulário.
     *
     * @param  array<string, mixed>  $mapping
     * @return array<string, string>
     */
    public function errors(array $mapping, string $targetKey): array
    {
        $target = $this->targets->find($targetKey);
        if ($target === null) {
            return ['target_key' => 'Destino inválido.'];
        }

        $catalog = $this->fields->describe($target);
        $rootNames = array_column($catalog['fields'], 'name');
        $children = collect($catalog['children'])->keyBy('key');
        $transforms = InboundValueTransformer::functionNames();
        $errors = [];

        foreach ((array) ($mapping['fields'] ?? []) as $index => $field) {
            $errors += $this->fieldErrors((array) $field, $rootNames, $transforms, "mapping.fields.{$index}");
        }

        foreach ((array) ($mapping['children'] ?? []) as $index => $child) {
            $childKey = (string) ($child['child'] ?? '');

            if (! $children->has($childKey)) {
                $errors["mapping.children.{$index}.child"] = "Tabela filha \"{$childKey}\" não existe neste destino.";

                continue;
            }

            if (! $this->paths->isValid((string) ($child['source'] ?? ''))) {
                $errors["mapping.children.{$index}.source"] = 'Informe o caminho da lista no payload (ex.: $.items[*]).';
            }

            $childNames = array_column($children[$childKey]['fields'], 'name');
            foreach ((array) ($child['fields'] ?? []) as $fieldIndex => $field) {
                $errors += $this->fieldErrors((array) $field, $childNames, $transforms, "mapping.children.{$index}.fields.{$fieldIndex}");
            }
        }

        return $errors;
    }

    /**
     * Pendências exibidas na tela (não impedem salvar), do destino principal e de cada ação condicional.
     *
     * @return list<array{level: string, field: string, message: string, route: ?string}>
     */
    public function issues(InboundWebhook $webhook): array
    {
        $routes = array_values(array_filter((array) ($webhook->routes ?? []), fn ($route) => is_array($route) && filled($route['key'] ?? null)));
        $issues = [];

        $principalUnused = $webhook->principal_mode === InboundPrincipalRunMode::Never;

        foreach ($principalUnused ? [] : $this->routeIssues(InboundRoute::principal($webhook)) as $issue) {
            $issues[] = $issue + ['route' => null];
        }

        foreach ($routes as $route) {
            if (($route['enabled'] ?? true) === false) {
                continue;
            }

            $resolved = InboundRoute::fromArray($route);
            foreach ($this->routeIssues($resolved) as $issue) {
                $issues[] = array_merge($issue, [
                    'route' => $resolved->key,
                    'message' => "Ação \"{$resolved->name}\": {$issue['message']}",
                ]);
            }
        }

        return $issues;
    }

    /**
     * @return list<array{level: string, field: string, message: string}>
     */
    private function routeIssues(InboundRoute $route): array
    {
        $target = $this->targets->find($route->targetKey);
        if ($target === null) {
            return [['level' => 'error', 'field' => 'target_key', 'message' => 'Destino indisponível.']];
        }

        $catalog = $this->fields->describe($target);
        $mapping = $route->mapping;
        $mappedRoot = array_column((array) ($mapping['fields'] ?? []), 'target');
        $issues = [];

        foreach ($catalog['fields'] as $field) {
            if ($field['required'] && ! in_array($field['name'], $mappedRoot, true) && ! array_key_exists($field['name'], $target->defaults()) && ! array_key_exists($field['name'], $target->forcedValues()) && ! in_array($field['name'], $target->inferredFields(), true)) {
                $issues[] = ['level' => 'warning', 'field' => $field['name'], 'message' => "\"{$field['label']}\" é obrigatório e ainda não tem origem."];
            }
        }

        $mappedChildren = collect((array) ($mapping['children'] ?? []))->keyBy('child');
        foreach ($catalog['children'] as $child) {
            if ($child['required'] && ! $mappedChildren->has($child['key'])) {
                $issues[] = ['level' => 'warning', 'field' => $child['key'], 'message' => "\"{$child['label']}\" é obrigatório: ligue uma lista do payload."];

                continue;
            }

            if (! $mappedChildren->has($child['key'])) {
                continue;
            }

            $mappedChildFields = array_column((array) ($mappedChildren[$child['key']]['fields'] ?? []), 'target');
            foreach ($child['fields'] as $field) {
                if ($field['required'] && ! in_array($field['name'], $mappedChildFields, true)) {
                    $issues[] = ['level' => 'warning', 'field' => $child['key'].'.'.$field['name'], 'message' => "{$child['label']}: \"{$field['label']}\" é obrigatório e ainda não tem origem."];
                }
            }
        }

        if ($route->externalIdPath === null) {
            $issues[] = ['level' => 'info', 'field' => 'external_id_path', 'message' => 'Sem caminho do ID externo, cada evento cria um registro novo (não há como atualizar).'];
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<string>  $allowedTargets
     * @param  list<string>  $transforms
     * @return array<string, string>
     */
    private function fieldErrors(array $field, array $allowedTargets, array $transforms, string $prefix): array
    {
        $errors = [];
        $target = (string) ($field['target'] ?? '');

        if (! in_array($target, $allowedTargets, true)) {
            $errors["{$prefix}.target"] = "Campo \"{$target}\" não existe no destino.";
        }

        $source = $field['source'] ?? null;
        $hasFixed = isset($field['fixed']) && $field['fixed'] !== '';

        if (! $hasFixed && ! $this->paths->isValid(is_string($source) ? self::rebase($source) : null)
            && ! $this->hasTemplate($field)) {
            $errors["{$prefix}.source"] = 'Informe um caminho do payload, um valor fixo ou um modelo de texto.';
        }

        foreach ((array) ($field['transforms'] ?? []) as $step) {
            if (! in_array((string) ($step['fn'] ?? ''), $transforms, true)) {
                $errors["{$prefix}.transforms"] = 'Transformação desconhecida.';
            }
        }

        return $errors;
    }

    /**
     * Caminhos especiais ($root.x, $actions.chave.id) validados como caminho comum.
     */
    private static function rebase(string $source): string
    {
        foreach (['$actions', '$root'] as $prefix) {
            if (str_starts_with($source, $prefix)) {
                return '$'.substr($source, strlen($prefix));
            }
        }

        return $source;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function hasTemplate(array $field): bool
    {
        foreach ((array) ($field['transforms'] ?? []) as $step) {
            if (($step['fn'] ?? null) === 'template' && filled($step['template'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<mixed>  $fields
     * @return list<array<string, mixed>>
     */
    private function normalizeFields(array $fields): array
    {
        $normalized = [];

        foreach ($fields as $field) {
            if (! is_array($field) || blank($field['target'] ?? null)) {
                continue;
            }

            $entry = ['target' => (string) $field['target']];

            if (filled($field['source'] ?? null)) {
                $entry['source'] = trim((string) $field['source']);
            }

            if (isset($field['fixed']) && $field['fixed'] !== '' && $field['fixed'] !== null) {
                $entry['fixed'] = $field['fixed'];
            }

            $entry['transforms'] = array_values(array_filter(
                (array) ($field['transforms'] ?? []),
                fn ($step) => is_array($step) && filled($step['fn'] ?? null),
            ));

            $normalized[] = $entry;
        }

        return $normalized;
    }
}
