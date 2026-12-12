<?php

use App\Construtor\Codegen\GeneratedCodeSanitizer;
use App\Construtor\Codegen\GeneratedInsightQualityValidator;

it('rejects repeated generic outros labels in chart series', function () {
    $validator = app(GeneratedInsightQualityValidator::class);

    $content = <<<'TSX'
import { Chart } from '@/Components/Chart';
export default function Page() {
  return (
    <Chart
      chartType="pie"
      title="Categorias"
      series={[
        { label: 'Outro', value: 10 },
        { label: 'Outro', value: 20 },
      ]}
    />
  );
}
TSX;

    $errors = $validator->validate(['pages/x/Page.tsx' => $content]);

    expect($errors)->not->toBeEmpty();
});

it('rejects chart series built from map without quality helpers', function () {
    $validator = app(GeneratedInsightQualityValidator::class);

    $content = <<<'TSX'
import { Chart } from '@/Components/Chart';
export default function Page() {
  const rows = [{ name: 'A', amount: 10 }];
  return <Chart chartType="bar" title="Teste" series={rows.map((row) => ({ label: row.name ?? 'Outro', value: row.amount }))} />;
}
TSX;

    $errors = $validator->validate(['pages/x/Page.tsx' => $content]);

    expect($errors)->not->toBeEmpty();
});

it('accepts chart series using data quality helpers', function () {
    $validator = app(GeneratedInsightQualityValidator::class);

    $content = <<<'TSX'
import { Chart } from '@/Components/Chart';
import { safeLabel, topNWithOthers } from '@/utils/construtorDataQuality';
export default function Page() {
  const rows = [{ name: 'A', amount: 10 }];
  const series = topNWithOthers(rows.map((row) => ({ label: safeLabel(row.name, 'Sem nome'), value: row.amount })));
  return <Chart chartType="bar" title="Teste" series={series} />;
}
TSX;

    expect($validator->validate(['pages/x/Page.tsx' => $content]))->toBeEmpty();
});

it('sanitizer envolve series map com topNWithOthers e passa no quality gate', function () {
    $sanitizer = app(GeneratedCodeSanitizer::class);
    $validator = app(GeneratedInsightQualityValidator::class);

    $content = <<<'TSX'
import { Chart } from '@/Components/Chart';
export default function Page() {
  const rows = [{ name: 'A', amount: 10 }, { name: 'B', amount: 20 }];
  return <Chart chartType="bar" title="Teste" series={rows.map((row) => ({ label: row.name, value: row.amount }))} />;
}
TSX;

    $sanitized = $sanitizer->sanitizeSource($content);

    expect($sanitized)
        ->toContain('topNWithOthers(')
        ->toContain("from '@/utils/construtorDataQuality'");

    expect($validator->validate(['pages/x/Page.tsx' => $sanitized]))->toBeEmpty();
});

it('rejects Metric with formatMoney value and hardcoded cash-flow year', function () {
    $validator = app(GeneratedInsightQualityValidator::class);

    $content = <<<'TSX'
import { Metric } from '@/Components/Metric';
import { Chart } from '@/Components/Chart';
export default function Page() {
  const cash = await requestApi({ method: 'GET', path: '/api/v1/cash-flow', query: { from: '2023-01-01', to: '2023-12-31' } });
  return (
    <>
      <Metric label="Saldo" value={formatMoney(100)} format="currency" />
      <Chart title="Fluxo" series={topNWithOthers((cash.data ?? []).map((item) => ({ label: item.date, value: item.amount })))} />
    </>
  );
}
TSX;

    $errors = $validator->validate(['pages/x/Page.tsx' => $content]);

    expect($errors)->not->toBeEmpty();
    expect(implode("\n", $errors))->toContain('formatMoney');
    expect(implode("\n", $errors))->toContain('ano fixo');
    expect(implode("\n", $errors))->toContain('entry_date');
});
