<?php

namespace App\Construtor\Validation;

class SchemaValidator
{
    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public function validate(array $schema): array
    {
        $errors = [];

        if (! isset($schema['name']) || ! is_string($schema['name'])) {
            $errors[] = 'A tela precisa de um nome.';
        }

        if (! isset($schema['layout']) || ! is_array($schema['layout'])) {
            $errors[] = 'A estrutura da tela está incompleta.';

            return $errors;
        }

        if (($schema['layout']['type'] ?? null) !== 'page') {
            $errors[] = 'A tela deve começar com uma página.';
        }

        $this->validateComponents($schema['layout']['components'] ?? [], $errors);

        return $errors;
    }

    /**
     * @param  list<mixed>  $components
     * @param  list<string>  $errors
     */
    private function validateComponents(array $components, array &$errors): void
    {
        $allowed = array_merge(
            config('construtor.layout_components', []),
            config('construtor.leaf_components', []),
        );

        foreach ($components as $component) {
            if (! is_array($component)) {
                $errors[] = 'Componente inválido encontrado.';

                continue;
            }

            $type = $component['type'] ?? null;

            if (! is_string($type) || ! in_array($type, $allowed, true)) {
                $errors[] = "Componente não suportado: {$type}";
            }

            if (! isset($component['id']) || ! is_string($component['id'])) {
                $errors[] = 'Todo componente precisa de um identificador.';
            }

            if (isset($component['components']) && is_array($component['components'])) {
                $this->validateComponents($component['components'], $errors);
            }
        }
    }
}
