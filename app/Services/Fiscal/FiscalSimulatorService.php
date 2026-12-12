<?php

namespace App\Services\Fiscal;

use App\Models\Branch;
use App\Models\OperationNature;
use App\Models\Partner;
use App\Models\Product;
use App\Models\TaxGroup;

class FiscalSimulatorService
{
    public function __construct(
        private readonly TaxEngineService $taxEngine,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function simulate(array $input): array
    {
        return $this->taxEngine->simulate($this->applyScenario($input));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function applyScenario(array $input): array
    {
        $scenario = collect($this->officialScenarios())->firstWhere('id', $input['scenario'] ?? null);

        if (! $scenario) {
            return $input;
        }

        $input = $this->mergeScenarioPayload($scenario['payload'] ?? [], $input);

        return match ($scenario['id']) {
            'uniao' => array_merge($input, [
                'partner' => new Partner([
                    'type' => 'pj',
                    'is_public_law' => true,
                    'tp_ente_gov' => 1,
                ]),
            ]),
            'municipio' => array_merge($input, [
                'partner' => new Partner([
                    'type' => 'pj',
                    'is_public_law' => true,
                    'tp_ente_gov' => 4,
                ]),
            ]),
            'simples_2026' => array_merge($input, [
                'branch' => (new Branch([
                    'tax_regime' => 'simples_nacional',
                    'crt' => 1,
                    'simples_hybrid' => false,
                ]))->forceFill(['id' => Branch::query()->where('is_main', true)->value('id')]),
            ]),
            default => $input,
        };
    }

    /**
     * O cenário pronto só preenche o que o usuário não informou; o valor base digitado prevalece
     * e as linhas do cenário são redistribuídas proporcionalmente a ele.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function mergeScenarioPayload(array $payload, array $input): array
    {
        $merged = array_merge($payload, array_filter($input, fn (mixed $value): bool => $value !== null));
        $baseAmount = (float) ($merged['base_amount'] ?? 0);
        $lines = $merged['lines'] ?? null;

        if (! is_array($lines) || $lines === [] || $baseAmount <= 0) {
            return $merged;
        }

        $linesTotal = array_sum(array_map(fn (array $line): float => (float) ($line['amount'] ?? 0), $lines));

        if ($linesTotal <= 0 || abs($linesTotal - $baseAmount) < 0.005) {
            return $merged;
        }

        $factor = $baseAmount / $linesTotal;
        $merged['lines'] = array_map(
            fn (array $line): array => array_merge($line, ['amount' => round((float) ($line['amount'] ?? 0) * $factor, 2)]),
            $lines,
        );

        return $merged;
    }

    /**
     * @return array<string, mixed>
     */
    public function formCatalog(): array
    {
        return [
            'taxGroups' => TaxGroup::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'operationNatures' => OperationNature::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'defaultTaxGroupId' => (string) (TaxGroup::query()->where('active', true)->where('is_default', true)->value('id') ?? ''),
            'products' => Product::query()->orderBy('name')->limit(50)->get(['id', 'name', 'default_tax_group_id']),
            'brazilianStates' => collect(config('locerp.brazilian_states', []))->map(fn ($label, $code) => [
                'code' => $code,
                'label' => $label,
            ])->values(),
            'scenarios' => $this->officialScenarios(),
        ];
    }

    /**
     * @return list<array{id: string, label: string, payload: array<string, mixed>}>
     */
    private function officialScenarios(): array
    {
        return [
            ['id' => 'private_2026', 'label' => 'Locação privada 2026', 'payload' => ['base_amount' => 1000, 'destination_state' => 'SP', 'lines' => [['type' => 'rental_movable', 'amount' => 1000]]]],
            ['id' => 'uniao', 'label' => 'Tomador União IN 1234', 'payload' => ['base_amount' => 1000, 'lines' => [['type' => 'rental_movable', 'amount' => 1000]]]],
            ['id' => 'municipio', 'label' => 'Tomador Município IR 4,80%', 'payload' => ['base_amount' => 1000, 'lines' => [['type' => 'rental_movable', 'amount' => 1000]]]],
            ['id' => 'simples_2026', 'label' => 'Emitente Simples 2026 (skip DAS)', 'payload' => ['base_amount' => 1000, 'lines' => [['type' => 'rental_movable', 'amount' => 1000]]]],
            ['id' => 'realty_70', 'label' => 'Imóvel 70% (200027)', 'payload' => ['base_amount' => 1000, 'lines' => [['type' => 'rental_realty', 'amount' => 1000]]]],
            ['id' => 'mixed', 'label' => 'Misto aluguel + 14.01', 'payload' => ['base_amount' => 1000, 'lines' => [['type' => 'rental_movable', 'amount' => 700], ['type' => 'service', 'amount' => 300, 'lc116_code' => '14.01', 'pcr_applicable' => true, 'iss_rate' => 5]]]],
            ['id' => 'shipment', 'label' => 'Remessa 5908', 'payload' => ['base_amount' => 1000, 'is_shipment' => true, 'destination_state' => 'SP', 'lines' => [['type' => 'rental_movable', 'amount' => 1000]]]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function simulateProduct(Product $product, array $input): array
    {
        $input['tax_group_id'] = $input['tax_group_id'] ?? $product->default_tax_group_id;

        return $this->simulate($input);
    }
}
