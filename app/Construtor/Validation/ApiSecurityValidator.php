<?php

namespace App\Construtor\Validation;

use App\Construtor\Api\ApiDocumentationCatalog;

class ApiSecurityValidator
{
    public function __construct(
        private readonly ApiDocumentationCatalog $catalog,
    ) {}

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public function validate(array $schema): array
    {
        $errors = [];
        $forbidden = config('construtor.forbidden_component_types', []);
        $json = json_encode($schema, JSON_THROW_ON_ERROR);

        foreach ($forbidden as $type) {
            if (str_contains($json, '"type":"'.$type.'"') || str_contains($json, '"type": "'.$type.'"')) {
                $errors[] = 'A definição contém elementos não permitidos.';
            }
        }

        if (preg_match('/\beval\b|Function\(|<script|javascript:/i', $json)) {
            $errors[] = 'Conteúdo potencialmente inseguro detectado.';
        }

        if (preg_match('/https?:\/\//i', $json)) {
            $errors[] = 'Links externos não são permitidos nesta tela.';
        }

        if (preg_match('/"operation"\s*:/', $json)) {
            $errors[] = 'Schema legado com operation não é permitido. Use dataSource.api ou submit.action.api.';
        }

        if (preg_match('/navigate\.record|"route"\s*:/', $json)) {
            $errors[] = 'Navegação para rotas internas não é permitida.';
        }

        $this->walkComponents($schema['layout']['components'] ?? [], $errors);

        return $errors;
    }

    /**
     * @param  list<mixed>  $components
     * @param  list<string>  $errors
     */
    private function walkComponents(array $components, array &$errors): void
    {
        foreach ($components as $component) {
            if (! is_array($component)) {
                continue;
            }

            $this->validateApiRef($component['dataSource']['api'] ?? null, 'dataSource', $errors);
            $this->validateApiRef($component['action']['api'] ?? null, 'action', $errors);
            $this->validateApiRef($component['submit']['action']['api'] ?? null, 'submit', $errors);

            foreach ($component['fields'] ?? [] as $field) {
                if (is_array($field)) {
                    $this->validateApiRef($field['api'] ?? null, 'field', $errors);
                }
            }

            if (($component['type'] ?? '') === 'table' && is_array($component['columns'] ?? null)) {
                foreach ($component['columns'] as $column) {
                    if (! is_array($column)) {
                        continue;
                    }

                    foreach ($column['actions'] ?? [] as $rowAction) {
                        if (! is_array($rowAction)) {
                            continue;
                        }

                        $action = $rowAction['action'] ?? null;

                        if (is_array($action)) {
                            $this->validateApiRef($action['api'] ?? null, 'rowAction', $errors);
                        }
                    }
                }
            }

            if (isset($component['components']) && is_array($component['components'])) {
                $this->walkComponents($component['components'], $errors);
            }
        }
    }

    /**
     * @param  list<string>  $errors
     */
    private function validateApiRef(mixed $api, string $context, array &$errors): void
    {
        if ($api === null) {
            return;
        }

        if (! is_array($api)) {
            $errors[] = "Referência de API inválida em {$context}.";

            return;
        }

        $method = $api['method'] ?? null;
        $path = $api['path'] ?? null;

        if (! is_string($method) || ! is_string($path)) {
            $errors[] = "Referência de API inválida em {$context}.";

            return;
        }

        $normalizedPath = $this->catalog->normalizePath($path);

        if (! $this->catalog->isAllowedPath($normalizedPath)) {
            $errors[] = "Endpoint não permitido: {$method} {$path}";

            return;
        }

        if ($this->catalog->find($method, $normalizedPath) === null) {
            $errors[] = "Endpoint não documentado na API: {$method} {$normalizedPath}";
        }
    }
}
