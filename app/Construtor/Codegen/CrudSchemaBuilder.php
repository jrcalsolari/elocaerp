<?php

namespace App\Construtor\Codegen;

class CrudSchemaBuilder
{
    /**
     * Schema v2 espelhando o template TSX CRUD — usado para preview via PageRenderer.
     *
     * @param  array<string, string>  $params
     * @return array<string, mixed>
     */
    public function build(array $params): array
    {
        $apiPath = $params['path'] ?? '/api/v1/partners/leads';
        $label = $params['label'] ?? 'Registro';
        $plural = $params['plural'] ?? 'Registros';
        $role = $params['role'] ?? 'leads';
        $uiKey = 'show'.ucfirst($role).'Form';
        $prefix = str_replace('-', '', $role);

        return [
            'name' => $plural,
            'description' => '',
            'layout' => [
                'type' => 'page',
                'id' => 'page-root',
                'components' => [
                    ['id' => 'page-heading', 'type' => 'heading', 'text' => $plural, 'level' => 1],
                    [
                        'id' => 'new-button',
                        'type' => 'button',
                        'label' => "Novo {$label}",
                        'variant' => 'primary',
                        'icon' => 'plus',
                        'action' => ['type' => 'setUi', 'key' => $uiKey, 'value' => true, 'resetForm' => true],
                    ],
                    [
                        'id' => "{$role}-form",
                        'type' => 'form',
                        'title' => "Novo {$label}",
                        'visibleWhen' => ['ui' => $uiKey],
                        'columns' => 2,
                        'fields' => [
                            ['id' => 'form-id', 'type' => 'hidden', 'label' => 'ID', 'bindTo' => 'form.id'],
                            ['id' => 'name', 'type' => 'text', 'label' => 'Nome', 'bindTo' => 'form.name', 'required' => true],
                            ['id' => 'email', 'type' => 'email', 'label' => 'E-mail', 'bindTo' => 'form.email'],
                            ['id' => 'phone', 'type' => 'text', 'label' => 'Telefone', 'bindTo' => 'form.phone'],
                            ['id' => 'document', 'type' => 'text', 'label' => 'Documento', 'bindTo' => 'form.document'],
                        ],
                        'submit' => [
                            'label' => 'Salvar',
                            'action' => [
                                'api' => [
                                    'method' => 'POST',
                                    'path' => $apiPath,
                                    'body' => [
                                        'type' => 'pf',
                                        'name' => '{{form.name}}',
                                        'email' => '{{form.email}}',
                                        'phone' => '{{form.phone}}',
                                        'document' => '{{form.document}}',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'id' => "{$role}-table",
                        'type' => 'table',
                        'title' => $plural,
                        'dataSource' => [
                            'api' => [
                                'method' => 'GET',
                                'path' => $apiPath,
                                'query' => ['per_page' => 50],
                            ],
                        ],
                        'columns' => [
                            ['field' => 'name', 'label' => 'Nome'],
                            ['field' => 'email', 'label' => 'E-mail'],
                            [
                                'type' => 'actions',
                                'label' => 'Ações',
                                'actions' => [
                                    [
                                        'id' => "edit-{$prefix}",
                                        'label' => 'Editar',
                                        'icon' => 'pen',
                                        'variant' => 'secondary',
                                        'action' => [
                                            'type' => 'editRow',
                                            'uiKey' => $uiKey,
                                            'fields' => ['id', 'name', 'email', 'phone', 'document'],
                                        ],
                                    ],
                                    [
                                        'id' => "delete-{$prefix}",
                                        'label' => 'Excluir',
                                        'icon' => 'trash',
                                        'variant' => 'secondary',
                                        'action' => [
                                            'type' => 'api',
                                            'confirm' => 'Deseja realmente excluir este registro?',
                                            'api' => [
                                                'method' => 'DELETE',
                                                'path' => "{$apiPath}/{{row.id}}",
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'pagination' => true,
                    ],
                ],
            ],
        ];
    }
}
