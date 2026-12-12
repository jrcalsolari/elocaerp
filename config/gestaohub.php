<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tipos de endereço padrão
    |--------------------------------------------------------------------------
    |
    | Semeados no catálogo address_types de cada tenant (migration
    | seed_address_types). O primeiro é o tipo principal. Os nomes precisam
    | bater com os aliases de PartnerRelationCatalog::addressTypeAliases().
    |
    */

    'default_address_types' => ['Principal', 'Cobrança', 'Entrega', 'Correspondência'],

    /*
    |--------------------------------------------------------------------------
    | Paginação das listagens
    |--------------------------------------------------------------------------
    */

    'list_per_page' => [
        'options' => [5, 10, 20, 50, 100],
        'default' => 10,
    ],

];
