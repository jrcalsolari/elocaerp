<?php

namespace App\Support\Tql;

class FiscalDocumentTqlFields
{
    public static function definitions(): array
    {
        return [
            'number' => ['column' => 'number', 'kind' => 'text'],
            'type' => ['column' => 'type', 'kind' => 'select'],
            'status' => ['column' => 'status', 'kind' => 'select'],
            'access_key' => ['column' => 'access_key', 'kind' => 'text'],
            'partner' => ['column' => 'partner_id', 'kind' => 'relation'],
            'branch' => ['column' => 'branch_id', 'kind' => 'relation'],
            'document' => ['column' => 'commercial_document_id', 'kind' => 'relation'],
            'issue_date' => ['column' => 'issue_date', 'kind' => 'date'],
            'subtotal' => ['column' => 'subtotal', 'kind' => 'number'],
            'tax_total' => ['column' => 'tax_total', 'kind' => 'number'],
            'total' => ['column' => 'total', 'kind' => 'number'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'number' => 'Número',
            'type' => 'Tipo',
            'status' => 'Situação',
            'access_key' => 'Chave de acesso',
            'partner' => 'Parceiro',
            'branch' => 'Filial',
            'document' => 'Documento comercial',
            'issue_date' => 'Emissão',
            'subtotal' => 'Subtotal',
            'tax_total' => 'Impostos',
            'total' => 'Total',
            'created_at' => 'Cadastrado em',
        ];
    }
}
