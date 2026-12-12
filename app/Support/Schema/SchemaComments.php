<?php

namespace App\Support\Schema;

/**
 * Atalhos para colunas técnicas repetidas em migrations tenant.
 */
final class SchemaComments
{
    public const PK = 'Identificador único do registro. Formato: UUID v4';

    public const CREATED_AT = 'Data e hora de criação do registro';

    public const UPDATED_AT = 'Data e hora da última alteração do registro';

    public const DELETED_AT = 'Data e hora da exclusão lógica (soft delete)';

    public static function partnerId(): string
    {
        return ColumnCommentBuilder::make('Parceiro vinculado')
            ->fk('partners')
            ->build();
    }

    public static function activeFlag(string $entity): string
    {
        return "Indica se {$entity} está ativo no catálogo";
    }
}
