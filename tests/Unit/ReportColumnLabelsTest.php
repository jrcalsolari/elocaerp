<?php

use App\Reports\ReportCatalog;
use App\Reports\Support\ReportColumnLabels;
use App\Reports\Support\ReportColumnRegistry;

test('catálogo de colunas do hub não usa fallback legado em inglês', function () {
    $failures = [];

    foreach (ReportCatalog::all() as $definition) {
        foreach (ReportColumnRegistry::columnsFor($definition) as $column) {
            $key = $column['key'];
            $label = $column['label'];

            if (str_contains($key, '_') && ReportColumnLabels::isLegacyEnglishFallback($key, $label)) {
                $failures[] = "{$definition->id}.{$key} => {$label}";
            }
        }
    }

    expect($failures)->toBeEmpty('Colunas com rótulo em inglês: '.implode('; ', $failures));
});

test('resolve prioriza overrides e catálogo pt-BR', function () {
    expect(ReportColumnLabels::resolve('total_value'))->toBe('Valor total')
        ->and(ReportColumnLabels::resolve('orders_count'))->toBe('Pedidos')
        ->and(ReportColumnLabels::resolve('custom', ['custom' => 'Meu rótulo']))->toBe('Meu rótulo');
});
