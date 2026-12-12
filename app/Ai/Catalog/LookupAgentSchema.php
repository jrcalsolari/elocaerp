<?php

namespace App\Ai\Catalog;

final class LookupAgentSchema
{
    public function __construct(
        private readonly LookupAgentCatalog $catalog,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(string $lookupKey): array
    {
        $definition = $this->catalog->get($lookupKey);

        return [
            'domain' => $definition['entity_type'],
            'lookup_key' => $lookupKey,
            'modelo' => [
                'tabela' => $definition['table'],
                'campos' => $definition['fields'],
            ],
            'tools' => [
                'get_lookup_schema' => 'Este catálogo',
                'query_lookups' => 'Listar registros existentes',
                'create_lookup' => 'Criar (com confirmação na UI)',
                'update_lookup' => 'Atualizar (com confirmação na UI)',
                'delete_lookup' => 'Excluir (confirmação UI)',
                'export_catalog_list' => 'Exportar Excel/PDF/CSV/TXT',
            ],
            'regras' => $definition['rules'] ?? [
                'name' => 'Único no tenant — consulte query_lookups antes de criar',
            ],
        ];
    }
}
