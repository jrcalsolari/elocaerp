<?php

/**
 * Mapa de constraints UNIQUE esperadas no schema tenant (RN-UNQ).
 * Usado por schema:check-uniques para gate CI.
 *
 * @return array<string, array<string, string>>
 */
return [
    'cost_centers' => ['code' => 'RN-UNQ-CFG-03'],
    'warehouses' => ['code' => 'RN-UNQ-ORG-03'],
    'contact_types' => ['name' => 'RN-UNQ-CFG-05'],
    'address_types' => ['name' => 'RN-UNQ-CFG-04'],
    'partner_origins' => ['name' => 'RN-UNQ-CFG-06'],
    'partner_classifications' => ['name' => 'RN-UNQ-CFG-06'],
    'product_labels' => ['name' => 'RN-UNQ-CFG-07'],
    'payment_methods' => ['name' => 'RN-UNQ-CFG-08'],
    'sales_channels' => ['name' => 'RN-UNQ-CFG-14'],
    'financial_accounts' => ['name' => 'RN-UNQ-CFG-09'],
    'products' => [
        'is_service,sku_key' => 'RN-UNQ-PRD-01/RN-UNQ-SRV-01',
        'gtin_key' => 'RN-UNQ-PRD-02',
    ],
    'product_variants' => ['sku_key' => 'RN-UNQ-PRD-03'],
    'branches' => ['document_digits' => 'RN-UNQ-ORG-01'],
    'assets' => ['asset_tag_key' => 'RN-UNQ-AST-02'],
    'partners' => [
        'document_digits' => 'RN-UNQ-PAR-01',
        'foreign_document_key' => 'RN-UNQ-PAR-02',
    ],
    'service_activities' => [
        'service_code' => 'RN-UNQ-FIS-03',
        'nbs_code' => 'RN-UNQ-FIS-03',
    ],
    'contract_templates' => ['name' => 'RN-UNQ-FIS-04'],
    'price_tables' => ['name' => 'RN-UNQ-COM-01'],
    'price_table_item_periods' => ['price_table_item_id,up_to_days' => 'RN-UNQ-COM-03'],
    'product_categories' => ['parent_id,name' => 'RN-UNQ-CFG-10'],
];
