<?php

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Services\Fiscal\FiscalTransmitter;
use App\Services\Fiscal\NfeMakeAdapter;
use App\Services\Fiscal\SefazConsumptionGuard;
use App\Support\Cache\GlobalCache;
use Illuminate\Support\Facades\DB;
use NFePHP\Common\Exception\ValidatorException;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

test('rejeição da validação da NF-e fica gravada no documento', function () {
    $detail = str_repeat('Elemento NCM: This element is not expected. ', 8);
    $validation = ValidatorException::xmlErrors([$detail]);

    $this->mock(NfeMakeAdapter::class, function ($mock) use ($validation) {
        $mock->shouldReceive('build')->once()->andThrow($validation);
    });

    $document = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $document = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'pending',
            'status_code' => '656',
            'status_message' => 'Rejeição: Consumo Indevido',
            'number' => '2',
            'series' => '1',
            'branch_id' => $branch->id,
            'subtotal' => 50.30,
            'total' => 50.30,
        ]);

        return DB::transaction(fn () => app(FiscalTransmitter::class)->transmitNow($document));
    });

    $reason = trim($validation->getMessage());

    expect($document->status)->toBe('rejected')
        ->and($document->status_code)->toBeNull()
        ->and($document->status_message)->toBe($reason)
        ->and(mb_strlen($reason))->toBeGreaterThan(255);

    $stored = withTenant(fn () => FiscalDocument::query()->findOrFail($document->id));

    expect($stored->status)->toBe('rejected')
        ->and($stored->status_message)->toBe($reason);
});

test('rejeição 656 antiga não bloqueia um novo envio', function () {
    config([
        'fiscal.sefaz.fake' => false,
        'fiscal.consumption.cooldown_minutes' => 60,
    ]);
    GlobalCache::repository()->flush();

    $message = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $branch->update(['document' => '50355890000122']);
        $document = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'pending',
            'status_code' => '656',
            'status_message' => 'Rejeição: Consumo Indevido',
            'number' => '2',
            'series' => '1',
            'branch_id' => $branch->id,
            'subtotal' => 10,
            'total' => 10,
        ]);
        $document->touch();

        app(SefazConsumptionGuard::class)->absorbStoredRejection('50355890000122', now());

        return app(FiscalTransmitter::class)->consumoIndevidoMessage($document->fresh());
    });

    expect($message)->toBeNull();
});

test('rejeição 656 recente continua segurando o CNPJ', function () {
    config([
        'fiscal.sefaz.fake' => false,
        'fiscal.consumption.cooldown_minutes' => 60,
    ]);
    GlobalCache::repository()->flush();

    $message = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $branch->update(['document' => '50355890000122']);
        $document = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'rejected',
            'status_code' => '656',
            'status_message' => 'Rejeição: Consumo Indevido',
            'number' => '2',
            'series' => '1',
            'branch_id' => $branch->id,
            'subtotal' => 10,
            'total' => 10,
            'metadata' => ['consumo_indevido_at' => now()->subMinutes(10)->toIso8601String()],
        ]);
        $document->touch();

        return app(FiscalTransmitter::class)->consumoIndevidoMessage($document->fresh());
    });

    expect($message)->toContain('consumo indevido');
});

test('nota que já chega numerada grava o ambiente da filial ao ser transmitida', function () {
    $this->mock(NfeMakeAdapter::class, function ($mock) {
        $mock->shouldReceive('build')->once()->andThrow(ValidatorException::xmlErrors(['Elemento NCM inválido']));
    });

    $document = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $branch->update(['fiscal_environment' => 'homologation']);
        $document = FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'pending',
            'number' => '7',
            'series' => '1',
            'branch_id' => $branch->id,
            'subtotal' => 10,
            'total' => 10,
        ]);

        DB::transaction(fn () => app(FiscalTransmitter::class)->transmitNow($document));

        return $document->fresh();
    });

    expect($document->environment)->toBe('homologation');
});
