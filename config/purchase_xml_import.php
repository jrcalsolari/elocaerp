<?php

return [
    'product_match_strategy' => env('PURCHASE_XML_PRODUCT_MATCH', 'code'),
    'auto_create_supplier' => true,
    'auto_create_product' => true,
    'auto_create_carrier' => true,
];
