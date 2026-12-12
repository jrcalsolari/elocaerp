<?php

namespace App\Ai\Catalog;

final class PdvScaleAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'pdv_scales',
            'modelo' => [
                'tabela' => 'pdv_scales',
                'campos' => [
                    'name' => 'Nome da balança (obrigatório)',
                    'model' => 'Modelo (opcional)',
                    'protocol' => 'Protocolo — somente stub (v1)',
                    'active' => 'Ativo (padrão true)',
                ],
                'canais' => [
                    'branch_id' => 'Filial do canal — branch_name ou branch_id',
                    'port' => 'Porta serial (opcional)',
                    'baud_rate' => 'Baud rate (opcional, inteiro)',
                    'active' => 'Canal ativo',
                ],
            ],
            'tools' => [
                'get_pdv_scale_schema' => 'Este catálogo',
                'query_pdv_scales' => 'Listar balanças',
                'create_pdv_scale' => 'Criar (com confirmação na UI)',
                'update_pdv_scale' => 'Atualizar (com confirmação na UI)',
                'delete_pdv_scale' => 'Excluir (confirmação UI)',
                'create_pdv_scale_channel' => 'Adicionar canal à balança',
                'delete_pdv_scale_channel' => 'Remover canal (confirmação UI)',
            ],
        ];
    }
}
