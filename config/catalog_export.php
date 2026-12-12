<?php

return [
    'pdf_max_columns' => (int) env('CATALOG_EXPORT_PDF_MAX_COLUMNS', 8),
    'max_rows' => (int) env('CATALOG_EXPORT_MAX_ROWS', 10000),
];
