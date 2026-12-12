<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalNumberSequence;
use App\Services\Fiscal\FiscalNumberingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('atualiza o próximo número fiscal e a alocação usa esse valor', function () {
    actingAsTenantUser();

    $result = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $branch->update(['fiscal_environment' => 'homologation']);

        $sequence = FiscalNumberSequence::query()->updateOrCreate(
            [
                'branch_id' => $branch->id,
                'type' => FiscalDocumentType::Nfe->value,
                'series' => '1',
                'environment' => 'homologation',
            ],
            ['next_number' => 10],
        );

        return [
            'branch' => $branch,
            'sequence_id' => $sequence->id,
        ];
    });

    $this->put(route('settings.fiscal-number-sequences.sync'), [
        'sequences' => [[
            'id' => $result['sequence_id'],
            'branch_id' => $result['branch']->id,
            'type' => FiscalDocumentType::Nfe->value,
            'series' => '1',
            'next_number' => 25,
        ]],
    ])->assertRedirect()->assertSessionHas('success');

    $allocated = withTenant(fn () => app(FiscalNumberingService::class)->allocate(
        $result['branch']->fresh(),
        FiscalDocumentType::Nfe,
        '1',
    ));

    expect($allocated['number'])->toBe('25');
    expect(withTenant(fn () => (int) FiscalNumberSequence::query()->find($result['sequence_id'])?->next_number))->toBe(26);
});

test('recusa próximo número já usado por NF da mesma série', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $branch->update(['fiscal_environment' => 'homologation']);

        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => 'completed',
            'number' => 'VEN-SEQ-'.uniqid(),
            'subtotal' => 10,
            'total' => 10,
            'branch_id' => $branch->id,
        ]);

        FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'authorized',
            'number' => '7',
            'series' => '1',
            'environment' => 'homologation',
            'branch_id' => $branch->id,
            'commercial_document_id' => $sale->id,
            'subtotal' => 10,
            'total' => 10,
            'gross_amount' => 10,
            'model' => '55',
        ]);

        $sequence = FiscalNumberSequence::query()->updateOrCreate(
            [
                'branch_id' => $branch->id,
                'type' => FiscalDocumentType::Nfe->value,
                'series' => '1',
                'environment' => 'homologation',
            ],
            ['next_number' => 8],
        );

        return [
            'branch_id' => $branch->id,
            'sequence_id' => $sequence->id,
        ];
    });

    $this->from(route('settings.general.index'))
        ->put(route('settings.fiscal-number-sequences.sync'), [
            'sequences' => [[
                'id' => $payload['sequence_id'],
                'branch_id' => $payload['branch_id'],
                'type' => FiscalDocumentType::Nfe->value,
                'series' => '1',
                'next_number' => 7,
            ]],
        ])
        ->assertRedirect(route('settings.general.index'))
        ->assertSessionHasErrors('sequences.0.next_number');
});

test('impede remover sequência fiscal que já possui documentos', function () {
    actingAsTenantUser();

    $payload = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $branch->update(['fiscal_environment' => 'homologation']);

        $sequence = FiscalNumberSequence::query()->updateOrCreate(
            [
                'branch_id' => $branch->id,
                'type' => FiscalDocumentType::Nfe->value,
                'series' => '1',
                'environment' => 'homologation',
            ],
            ['next_number' => 9],
        );

        FiscalDocument::query()->create([
            'type' => FiscalDocumentType::Nfe,
            'status' => 'rejected',
            'number' => '8',
            'series' => '1',
            'environment' => 'homologation',
            'branch_id' => $branch->id,
            'subtotal' => 10,
            'total' => 10,
            'gross_amount' => 10,
            'model' => '55',
        ]);

        return ['branch_id' => $branch->id];
    });

    $this->from(route('settings.general.index'))
        ->put(route('settings.fiscal-number-sequences.sync'), [
            'sequences' => [],
        ])
        ->assertRedirect(route('settings.general.index'))
        ->assertSessionHasErrors('sequences');

    expect(withTenant(fn () => FiscalNumberSequence::query()->where('branch_id', $payload['branch_id'])->count()))->toBe(1);
});
