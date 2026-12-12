<?php

use App\Enums\ControlMode;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Services\Fiscal\NfeDanfeService;
use App\Services\Fiscal\NfeMakeAdapter;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('NF-e leva o SKU no cProd e a DANFE no nome do sistema', function () {
    $xml = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $branch->update([
            'crt' => 3,
            'document' => '11444777000161',
            'ibge_code' => '3550308',
            'state_registration' => '123456789012',
            'address' => [
                'street' => 'Rua da Filial',
                'number' => '10',
                'neighborhood' => 'Centro',
                'city' => 'Sao Paulo',
                'state' => 'SP',
                'zip_code' => '01001000',
            ],
        ]);
        $partner = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Cliente NF-e',
            'document' => '11444777000161',
            'is_client' => true,
        ]);
        $partner->addresses()->create([
            'type' => 'main',
            'street' => 'Rua do Cliente',
            'number' => '50',
            'neighborhood' => 'Centro',
            'city' => 'Sao Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
            'is_primary' => true,
        ]);
        $product = Product::query()->create([
            'name' => 'Cimento',
            'sku' => 'CIM-50KG',
            'control_mode' => ControlMode::QuantityTracked,
            'sale_enabled' => true,
            'is_service' => false,
            'origin' => '0',
        ]);
        $document = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'draft',
            'number' => '2',
            'series' => '1',
            'partner_id' => $partner->id,
            'branch_id' => $branch->id,
            'subtotal' => 50.30,
            'total' => 50.30,
            'gross_amount' => 50.30,
            'tax_snapshot' => ['cfop' => '5102', 'reform' => ['cst' => '000', 'class_trib' => '000001']],
        ]);
        $document->items()->create([
            'product_id' => $product->id,
            'description' => 'Cimento',
            'quantity' => 1,
            'unit_price' => 50.30,
            'total' => 50.30,
            'ncm' => '25232910',
            'cfop' => '5102',
        ]);

        return app(NfeMakeAdapter::class)->build($document->fresh());
    });

    expect($xml)->toContain('<cProd>CIM-50KG</cProd>');
    expect(ibsCbsItem($xml)['vBC'])->toBe('50.30');

    config(['app.name' => 'GestaoHub']);
    $pdf = app(NfeDanfeService::class)->renderXml($xml);
    $streams = pdfStreams($pdf);

    expect($streams)->toContain('GestaoHub')
        ->and($streams)->toContain('TOTAL DO IBS / CBS / IS')
        ->and($streams)->not->toContain('Powered by NFePHP');
});

test('base do IBS e da CBS desconta ICMS, PIS e COFINS do item', function () {
    $xml = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $branch->update([
            'crt' => 3,
            'document' => '11444777000161',
            'ibge_code' => '3550308',
            'state_registration' => '123456789012',
            'address' => [
                'street' => 'Rua da Filial',
                'number' => '10',
                'neighborhood' => 'Centro',
                'city' => 'Sao Paulo',
                'state' => 'SP',
                'zip_code' => '01001000',
            ],
        ]);
        $partner = Partner::query()->create([
            'type' => 'pj',
            'name' => 'Cliente NF-e',
            'document' => '11444777000161',
            'is_client' => true,
        ]);
        $partner->addresses()->create([
            'type' => 'main',
            'street' => 'Rua do Cliente',
            'number' => '50',
            'neighborhood' => 'Centro',
            'city' => 'Sao Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
            'ibge_code' => '3550308',
            'is_primary' => true,
        ]);
        $product = Product::query()->create([
            'name' => 'Cimento',
            'sku' => 'CIM-50KG',
            'control_mode' => ControlMode::QuantityTracked,
            'sale_enabled' => true,
            'is_service' => false,
            'origin' => '0',
        ]);
        $document = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'draft',
            'number' => '3',
            'series' => '1',
            'partner_id' => $partner->id,
            'branch_id' => $branch->id,
            'subtotal' => 50.30,
            'total' => 50.30,
            'gross_amount' => 50.30,
            'tax_snapshot' => [
                'cfop' => '5102',
                'gross_amount' => 50.30,
                'legacy' => [
                    'icms' => ['goods' => ['cst' => '00', 'origin' => 0, 'base' => 50.30, 'rate' => 18, 'amount' => 9.05]],
                    'pis' => ['cst' => '01', 'rate' => 0.65, 'amount' => 0.26],
                    'cofins' => ['cst' => '01', 'rate' => 3, 'amount' => 1.24],
                ],
                'reform' => [
                    'cst' => '000',
                    'class_trib' => '000001',
                    'cbs' => ['rate' => 0.9, 'amount' => 0.45, 'base' => 50.30],
                    'ibs_state' => ['rate' => 0.1, 'amount' => 0.05],
                    'ibs_municipal' => ['rate' => 0, 'amount' => 0],
                ],
            ],
        ]);
        $document->items()->create([
            'product_id' => $product->id,
            'description' => 'Cimento',
            'quantity' => 1,
            'unit_price' => 50.30,
            'total' => 50.30,
            'ncm' => '25232910',
            'cfop' => '5102',
        ]);

        return app(NfeMakeAdapter::class)->build($document->fresh());
    });

    $item = ibsCbsItem($xml);

    expect($item['vBC'])->toBe('39.75')
        ->and($item['pCBS'])->toBe('0.9000')
        ->and($item['vCBS'])->toBe('0.36')
        ->and($item['pIBSUF'])->toBe('0.1000')
        ->and($item['vIBSUF'])->toBe('0.04')
        ->and($xml)->toContain('<vBCIBSCBS>39.75</vBCIBSCBS>')
        ->and($xml)->toContain('<vICMS>9.05</vICMS>')
        ->and($xml)->toContain('<vPIS>0.26</vPIS>')
        ->and($xml)->toContain('<vCOFINS>1.24</vCOFINS>');
});

test('NFC-e de consumidor sem CPF válido não envia destinatário', function () {
    $anonymous = withTenant(function () {
        return nfceXmlFor([
            'type' => 'pf',
            'name' => 'AO CONSUMIDOR',
            'document' => '00000000000',
            'is_client' => true,
            'ind_final' => true,
        ]);
    });

    $identified = withTenant(function () {
        return nfceXmlFor([
            'type' => 'pf',
            'name' => 'Maria Souza',
            'document' => '52998224725',
            'is_client' => true,
            'ind_final' => true,
        ]);
    });

    expect($anonymous)->not->toContain('<dest>')
        ->and($anonymous)->not->toContain('<CPF>')
        ->and($identified)->toContain('<CPF>52998224725</CPF>');

    expect(fn () => withTenant(fn () => nfceXmlFor([
        'type' => 'pf',
        'name' => 'Maria Souza',
        'document' => '52998224726',
        'is_client' => true,
        'ind_final' => true,
    ])))->toThrow(InvalidArgumentException::class, 'CPF/CNPJ do destinatário inválido');
});

function nfceXmlFor(array $partnerAttributes): string
{
    $branch = Branch::query()->firstOrFail();
    $branch->update([
        'crt' => 3,
        'document' => '11444777000161',
        'ibge_code' => '3550308',
        'state_registration' => '123456789012',
        'address' => [
            'street' => 'Rua da Filial',
            'number' => '10',
            'neighborhood' => 'Centro',
            'city' => 'Sao Paulo',
            'state' => 'SP',
            'zip_code' => '01001000',
        ],
    ]);

    $partner = Partner::query()->create($partnerAttributes);
    $product = Product::query()->create([
        'name' => 'Cimento',
        'sku' => 'CIM-'.substr(md5((string) ($partnerAttributes['document'] ?? 'nfce')), 0, 8),
        'control_mode' => ControlMode::QuantityTracked,
        'sale_enabled' => true,
        'is_service' => false,
        'origin' => '0',
    ]);
    $document = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfce,
        'status' => 'draft',
        'number' => '222',
        'series' => '1',
        'partner_id' => $partner->id,
        'branch_id' => $branch->id,
        'subtotal' => 50.30,
        'total' => 50.30,
        'gross_amount' => 50.30,
        'tax_snapshot' => ['cfop' => '5102'],
    ]);
    $document->items()->create([
        'product_id' => $product->id,
        'description' => 'Cimento',
        'quantity' => 1,
        'unit_price' => 50.30,
        'total' => 50.30,
        'ncm' => '25232910',
        'cfop' => '5102',
    ]);

    return app(NfeMakeAdapter::class)->build($document->fresh());
}

function ibsCbsItem(string $xml): array
{
    expect($xml)->toMatch('/<IBSCBS>.*<\/IBSCBS>/s');
    preg_match('/<IBSCBS>(.*?)<\/IBSCBS>/s', $xml, $block);

    $value = function (string $tag) use ($block): string {
        preg_match('/<'.$tag.'>([^<]+)<\/'.$tag.'>/', $block[1], $match);

        return $match[1];
    };

    return [
        'vBC' => $value('vBC'),
        'pIBSUF' => $value('pIBSUF'),
        'vIBSUF' => $value('vIBSUF'),
        'pCBS' => $value('pCBS'),
        'vCBS' => $value('vCBS'),
    ];
}

function pdfStreams(string $pdf): string
{
    $text = '';
    if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches)) {
        return $text;
    }

    foreach ($matches[1] as $stream) {
        $decoded = @gzuncompress($stream);
        if (is_string($decoded)) {
            $text .= $decoded;
        }
    }

    return $text;
}
