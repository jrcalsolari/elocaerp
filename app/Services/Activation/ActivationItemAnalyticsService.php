<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Support\Activation\ActivationXmlProductIdentity;
use App\Support\Activation\DecimalScale;

final class ActivationItemAnalyticsService
{
    /** @var array<string, array{label: string, count: int, qty: string, total: string, notes: int, ncm: string, csts: array<string, true>, ncms: array<string, true>}> */
    private array $products = [];

    /** @var array<string, array{count: int, total: string}> */
    private array $ncm = [];

    /** @var array<string, array{count: int, total: string}> */
    private array $cfop = [];

    /** @var array<string, array{count: int, total: string}> */
    private array $paymentMethods = [];

    /** @var array<string, array{label: string, count: int, total: string}> */
    private array $partners = [];

    private int $serviceNotes = 0;

    /** @var array<string, array{label: string, count: int, total: string, municipality?: string}> */
    private array $services = [];

    /** @var array<string, int> */
    private array $itemsPerNote = [];

    /** @var array<string, array{count: int, total: string}> */
    private array $ncmChapter = [];

    /** @var array<string, string> */
    private array $itemTaxTotals = [
        'icms' => '0.00',
        'pis' => '0.00',
        'cofins' => '0.00',
    ];

    private int $cteNotes = 0;

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function consume(array $normalized): void
    {
        $kind = (string) ($normalized['document']['document_kind'] ?? '');
        if (str_starts_with($kind, 'nfse')) {
            $this->serviceNotes++;
        }

        if ($kind === 'cte') {
            $this->cteNotes++;
        }

        $itemCount = count($normalized['items'] ?? []);
        $bucket = $itemCount <= 1 ? '1' : ($itemCount <= 5 ? '2-5' : '6+');
        $this->itemsPerNote[$bucket] = ($this->itemsPerNote[$bucket] ?? 0) + 1;

        $issuerDoc = (string) ($normalized['participants']['issuer']['document'] ?? '');
        $issuerName = (string) ($normalized['participants']['issuer']['name'] ?? '');
        if ($issuerDoc !== '') {
            $this->partners[$issuerDoc] ??= [
                'label' => $issuerName !== '' ? $issuerName : $issuerDoc,
                'count' => 0,
                'total' => '0.00',
            ];
            $this->partners[$issuerDoc]['count']++;
            $this->partners[$issuerDoc]['total'] = DecimalScale::sum([
                $this->partners[$issuerDoc]['total'],
                (string) ($normalized['totals']['total'] ?? '0'),
            ], 2);
        }

        foreach ($normalized['payments']['methods'] ?? [] as $method) {
            if (! is_array($method)) {
                continue;
            }
            $code = (string) ($method['t_pag'] ?? '99');
            $amount = (string) ($method['v_pag'] ?? $method['amount'] ?? '0');
            $this->paymentMethods[$code] ??= ['count' => 0, 'total' => '0.00'];
            $this->paymentMethods[$code]['count']++;
            $this->paymentMethods[$code]['total'] = DecimalScale::sum([$this->paymentMethods[$code]['total'], $amount], 2);
        }

        foreach ($normalized['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $key = ActivationXmlProductIdentity::key($item);
            $ncm = (string) ($item['ncm'] ?? '');
            $cst = trim((string) ($item['cst_icms'] ?? ''));

            $this->products[$key] ??= [
                'label' => ActivationXmlProductIdentity::label($item),
                'count' => 0,
                'qty' => '0.0000',
                'total' => '0.00',
                'notes' => 0,
                'ncm' => $ncm,
                'csts' => [],
                'ncms' => [],
            ];

            if ($ncm !== '') {
                $this->products[$key]['ncms'][$ncm] = true;
            }

            if ($cst !== '') {
                $this->products[$key]['csts'][$cst] = true;
            }
            $this->products[$key]['count']++;
            $this->products[$key]['qty'] = DecimalScale::sum([
                $this->products[$key]['qty'],
                (string) ($item['quantity'] ?? '0'),
            ], 4);
            $this->products[$key]['total'] = DecimalScale::sum([
                $this->products[$key]['total'],
                (string) ($item['total'] ?? '0'),
            ], 2);

            $ncm = (string) ($item['ncm'] ?? '—');
            $this->ncm[$ncm] ??= ['count' => 0, 'total' => '0.00'];
            $this->ncm[$ncm]['count']++;
            $this->ncm[$ncm]['total'] = DecimalScale::sum([$this->ncm[$ncm]['total'], (string) ($item['total'] ?? '0')], 2);

            if (strlen(preg_replace('/\D/', '', $ncm) ?: '') >= 4) {
                $chapter = substr(preg_replace('/\D/', '', $ncm), 0, 4);
                $this->ncmChapter[$chapter] ??= ['count' => 0, 'total' => '0.00'];
                $this->ncmChapter[$chapter]['count']++;
                $this->ncmChapter[$chapter]['total'] = DecimalScale::sum([
                    $this->ncmChapter[$chapter]['total'],
                    (string) ($item['total'] ?? '0'),
                ], 2);
            }

            foreach ($item['taxes'] ?? [] as $tax) {
                if (! is_array($tax)) {
                    continue;
                }
                $code = mb_strtolower((string) ($tax['tax_code'] ?? ''));
                $amount = (string) ($tax['amount'] ?? '0');
                if (str_contains($code, 'icms')) {
                    $this->itemTaxTotals['icms'] = DecimalScale::sum([$this->itemTaxTotals['icms'], $amount], 2);
                } elseif (str_contains($code, 'pis')) {
                    $this->itemTaxTotals['pis'] = DecimalScale::sum([$this->itemTaxTotals['pis'], $amount], 2);
                } elseif (str_contains($code, 'cofins')) {
                    $this->itemTaxTotals['cofins'] = DecimalScale::sum([$this->itemTaxTotals['cofins'], $amount], 2);
                }
            }

            if (str_starts_with($kind, 'nfse')) {
                $svcKey = mb_substr((string) ($item['description'] ?? 'serviço'), 0, 80);
                $this->services[$svcKey] ??= [
                    'label' => $svcKey,
                    'count' => 0,
                    'total' => '0.00',
                    'municipality' => (string) ($normalized['participants']['issuer']['address']['city'] ?? ''),
                ];
                $this->services[$svcKey]['count']++;
                $this->services[$svcKey]['total'] = DecimalScale::sum([
                    $this->services[$svcKey]['total'],
                    (string) ($item['total'] ?? '0'),
                ], 2);
            }

            $cfop = (string) ($item['cfop'] ?? '—');
            $this->cfop[$cfop] ??= ['count' => 0, 'total' => '0.00'];
            $this->cfop[$cfop]['count']++;
            $this->cfop[$cfop]['total'] = DecimalScale::sum([$this->cfop[$cfop]['total'], (string) ($item['total'] ?? '0')], 2);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'services' => [
                'note_count' => $this->serviceNotes,
                'top' => $this->topServices(25),
            ],
            'transport' => [
                'cte_notes' => $this->cteNotes,
            ],
            'identity' => 'xml_sku',
            'product_count' => count($this->products),
            'inconsistencies' => $this->productInconsistencies(),
            'item_taxes_emission' => $this->itemTaxTotals,
            'items_per_note' => $this->itemsPerNote,
            'top' => [
                'products' => $this->topProducts(200),
                'ncm' => $this->topByTotal($this->ncm, 30),
                'ncm_chapter' => $this->topByTotal($this->ncmChapter, 15),
                'cfop' => $this->topByTotal($this->cfop, 20),
                'partners' => $this->topPartners(15),
                'payment_methods' => $this->topByTotal($this->paymentMethods, 12),
            ],
            'charts' => [
                'cfop' => $this->chartFromMap($this->topByTotal($this->cfop, 10)),
                'payment_methods' => $this->chartFromMap($this->topByTotal($this->paymentMethods, 8)),
                'items_per_note' => $this->chartFromCounts($this->itemsPerNote),
                'services' => $this->chartFromServices($this->topServices(8)),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function topProducts(int $limit): array
    {
        $rows = [];
        foreach ($this->products as $key => $row) {
            $rows[] = ['key' => $key, ...$row];
        }
        usort($rows, fn (array $a, array $b) => bccomp($b['total'], $a['total'], 2));

        return array_map(function (array $row): array {
            unset($row['csts'], $row['ncms']);

            return $row;
        }, array_slice($rows, 0, $limit));
    }

    /**
     * @return list<array{key: string, label: string, kind: string, values: list<string>}>
     */
    private function productInconsistencies(): array
    {
        $rows = [];

        foreach ($this->products as $key => $product) {
            $ncms = array_keys($product['ncms']);
            $csts = array_keys($product['csts']);

            if (count($ncms) > 1) {
                $rows[] = [
                    'key' => $key,
                    'label' => $product['label'],
                    'kind' => 'ncm',
                    'values' => $ncms,
                ];
            }

            if (count($csts) > 1) {
                $rows[] = [
                    'key' => $key,
                    'label' => $product['label'],
                    'kind' => 'icms_cst',
                    'values' => $csts,
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, array{count: int, total: string}>  $map
     * @return list<array{key: string, count: int, total: string}>
     */
    private function topByTotal(array $map, int $limit): array
    {
        $rows = [];
        foreach ($map as $key => $row) {
            $rows[] = ['key' => $key, ...$row];
        }
        usort($rows, fn (array $a, array $b) => bccomp($b['total'], $a['total'], 2));

        return array_slice($rows, 0, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function topPartners(int $limit): array
    {
        $rows = [];
        foreach ($this->partners as $doc => $row) {
            $rows[] = ['document' => $doc, ...$row];
        }
        usort($rows, fn (array $a, array $b) => bccomp($b['total'], $a['total'], 2));

        return array_slice($rows, 0, $limit);
    }

    /**
     * @param  list<array{key: string, total: string}>  $rows
     * @return array{categories: list<string>, data: list<float>}
     */
    private function chartFromMap(array $rows): array
    {
        return [
            'categories' => array_map(fn (array $row) => (string) $row['key'], $rows),
            'data' => array_map(fn (array $row) => (float) $row['total'], $rows),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function topServices(int $limit): array
    {
        $rows = array_values($this->services);
        usort($rows, fn (array $a, array $b) => bccomp($b['total'], $a['total'], 2));

        return array_slice($rows, 0, $limit);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{categories: list<string>, data: list<float>}
     */
    private function chartFromServices(array $rows): array
    {
        return [
            'categories' => array_map(fn (array $row) => (string) ($row['label'] ?? ''), $rows),
            'data' => array_map(fn (array $row) => (float) ($row['total'] ?? 0), $rows),
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @return array{categories: list<string>, data: list<int>}
     */
    private function chartFromCounts(array $counts): array
    {
        return [
            'categories' => array_keys($counts),
            'data' => array_values($counts),
        ];
    }
}
