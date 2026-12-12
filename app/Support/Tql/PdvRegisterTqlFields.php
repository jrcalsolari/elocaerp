<?php

namespace App\Support\Tql;

class PdvRegisterTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'code' => ['column' => 'code', 'kind' => 'text'],
            'branch' => ['column' => 'branch_id', 'kind' => 'relation'],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'name' => 'Nome',
            'code' => 'Código',
            'branch' => 'Filial',
            'active' => 'Ativo',
            'created_at' => 'Cadastrado em',
        ];
    }

    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: mixed, name: string}>}>
     */
    public static function definitionsWithLookups(): array
    {
        $fields = self::definitions();
        $fields['branch']['values'] = TqlRelationValues::branches();

        return $fields;
    }
}
