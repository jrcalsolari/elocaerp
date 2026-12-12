<?php

namespace App\Services\Tql;

/**
 * Monta o catálogo campo→tipo→operadores→valores (mesma forma que
 * TicketQlSchemaService/TqlSchemaService) a partir da MESMA definição de
 * campos usada por SimpleFieldQlService/SimpleFieldQlCompiler — uma única
 * fonte de verdade por catálogo, sem repetir a lista de campos duas vezes.
 *
 * Rótulos de campo NÃO entram aqui — resolvidos no frontend via
 * t('automations.field.' + key), igual ao resto do sistema TQL
 * (TicketQlSchemaService/TqlSchemaService também não carregam label).
 *
 * @phpstan-type FieldDef array{column: string, kind: 'text'|'bool'|'select'|'relation'|'date'|'number'|'party'|'has_one_text'|'has_one_select'|'has_one_date'|'has_one_number', values?: array, hasSlug?: bool, relation?: string, lookupEntity?: string, roles?: array<int, string>}
 */
class SimpleFieldQlSchema
{
    /**
     * @param  array<string, FieldDef>  $fields
     * @return array{conditionFields: array, operators: array, values: array}
     */
    public static function build(array $fields): array
    {
        $conditionFields = [];
        $operators = [];
        $values = [];

        foreach ($fields as $key => $def) {
            $hasLookup = ! empty($def['lookupEntity']);

            $fieldEntry = [
                'key' => $key,
                'type' => match ($def['kind']) {
                    'text', 'has_one_text' => 'text',
                    'bool' => 'bool',
                    'date', 'has_one_date' => 'date',
                    'number', 'has_one_number' => 'number',
                    default => 'select',
                },
                'source' => in_array($def['kind'], ['select', 'relation', 'party', 'has_one_select'], true) ? $key : null,
            ];

            if ($hasLookup) {
                $fieldEntry['lookupEntity'] = $def['lookupEntity'];
            }

            $conditionFields[] = $fieldEntry;

            $operators[$key] = match ($def['kind']) {
                'text', 'has_one_text' => ['=', '!=', '~', '!~', '^', '$', 'IS EMPTY', 'IS NOT EMPTY'],
                'bool' => ['=', '!='],
                'select', 'has_one_select', 'party' => $hasLookup
                    ? ['=', '!=', 'IN', 'NOT IN', 'IS EMPTY', 'IS NOT EMPTY']
                    : ['=', '!=', 'IN', 'NOT IN', 'IS EMPTY', 'IS NOT EMPTY'],
                'relation' => ['=', '!=', 'IN', 'NOT IN', 'IS EMPTY', 'IS NOT EMPTY'],
                'date', 'has_one_date' => ['=', '!=', '>', '<', '>=', '<=', 'BETWEEN', 'IN MONTH', 'IS EMPTY', 'IS NOT EMPTY'],
                'number', 'has_one_number' => ['=', '!=', '>', '<', '>=', '<=', 'BETWEEN', 'IS EMPTY', 'IS NOT EMPTY'],
            };

            if (isset($def['values'])) {
                $values[$key] = $def['values'];
            }
        }

        return [
            'conditionFields' => $conditionFields,
            'operators' => $operators,
            'values' => $values,
        ];
    }

    /**
     * Extrai só o mapa campo→{column,kind,hasSlug,values} que
     * SimpleFieldQlService precisa, evitando declarar os campos duas vezes
     * (uma pro compilador, outra pro schema do frontend). 'values' vai junto
     * (não é só metadado de UI) — SimpleFieldQlCompiler::applySelect() usa
     * pra resolver um valor recebido por nome, não só por id.
     *
     * @param  array<string, FieldDef>  $fields
     * @return array<string, array{column: string, kind: string, hasSlug?: bool, values?: array}>
     */
    public static function compilerFields(array $fields): array
    {
        return array_map(
            fn (array $def) => array_intersect_key($def, ['column' => true, 'kind' => true, 'hasSlug' => true, 'values' => true, 'relation' => true, 'roles' => true]),
            $fields,
        );
    }
}
