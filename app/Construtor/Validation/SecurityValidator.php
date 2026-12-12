<?php

namespace App\Construtor\Validation;

use App\Construtor\Catalog\OperationCatalog;

class SecurityValidator
{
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

        if (preg_match('/https?:\/\//i', $json) && ! $this->onlyAllowedUrls($schema)) {
            $errors[] = 'Links externos não são permitidos nesta tela.';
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

            $operation = $component['dataSource']['operation']
                ?? $component['action']['operation']
                ?? $component['submit']['action']['operation']
                ?? null;

            if ($operation !== null && OperationCatalog::find($operation) === null) {
                $errors[] = "Operação não cadastrada: {$operation}";
            }

            if (isset($component['components']) && is_array($component['components'])) {
                $this->walkComponents($component['components'], $errors);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function onlyAllowedUrls(array $schema): bool
    {
        return ! str_contains(json_encode($schema), 'http');
    }
}
