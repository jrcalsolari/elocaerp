<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FiscalDocumentType;
use App\Exceptions\CancellationBlockedException;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalNumberSequence;
use App\Models\Warehouse;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Fiscal\FiscalNumberingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

/**
 * Série própria destes cenários: a regra "há NF posterior?" olha a série inteira da filial, e documentos
 * de outros testes ou da seed na série 1 não podem interferir.
 */
const SALE_CLOSURE_SERIES = '77';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    Carbon::setTestNow('2026-11-02 12:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

test('cancela a venda e devolve o número quando não há NF posterior', function () {
    $result = withTenant(function () {
        [$branch] = fiscalBranch('SP');
        $sale = openSale($branch);
        $fiscal = fiscalNote($sale, $branch, '2', 'rejected');
        sequenceAt($branch, 3);

        app(EntityCancellationService::class)->cancel($sale, reason: 'Teste de cancelamento');
        $fiscal = $fiscal->fresh();

        return [
            'sale' => $sale->fresh()->status,
            'status' => $fiscal->status,
            'number' => $fiscal->number,
            'released' => $fiscal->metadata['released_number'] ?? null,
            'next' => (int) FiscalNumberSequence::query()->where('branch_id', $branch->id)->value('next_number'),
            'inutilized' => $fiscal->events()->where('event_type', 'inutilizacao')->exists(),
        ];
    });

    expect($result['sale'])->toBe('cancelled')
        ->and($result['status'])->toBe('cancelled')
        ->and($result['number'])->toBeNull()
        ->and($result['released'])->toBe('2')
        ->and($result['next'])->toBe(2)
        ->and($result['inutilized'])->toBeFalse();
});

test('não devolve nem retransmite número quando já existe NF autorizada posterior', function () {
    $result = withTenant(function () {
        [$branch] = fiscalBranch('SP');
        $sale = openSale($branch);
        $rejected = fiscalNote($sale, $branch, '2', 'rejected', '1069');
        $laterSale = openSale($branch);
        $authorized = fiscalNote($laterSale, $branch, '4', 'authorized');
        sequenceAt($branch, 5);

        app(EntityCancellationService::class)->cancel($sale, reason: 'Teste de cancelamento');

        return [
            'status' => $rejected->fresh()->status,
            'number' => $rejected->fresh()->number,
            'inutilized' => $rejected->events()->where('event_type', 'inutilizacao')->exists(),
            'authorized_status' => $authorized->fresh()->status,
            'authorized_number' => $authorized->fresh()->number,
            'next' => (int) FiscalNumberSequence::query()->where('branch_id', $branch->id)->value('next_number'),
        ];
    });

    expect($result['status'])->toBe('cancelled')
        ->and($result['number'])->toBe('2')
        ->and($result['inutilized'])->toBeFalse()
        ->and($result['authorized_status'])->toBe('authorized')
        ->and($result['authorized_number'])->toBe('4')
        ->and($result['next'])->toBe(5);
});

test('inutiliza a faixa na UF que ainda exige quando o número já foi pulado', function () {
    $result = withTenant(function () {
        [$branch] = fiscalBranch('RJ');
        $sale = openSale($branch);
        $fiscal = fiscalNote($sale, $branch, '2', 'rejected');
        $later = openSale($branch);
        fiscalNote($later, $branch, '4', 'authorized');
        sequenceAt($branch, 5);

        app(EntityCancellationService::class)->cancel($sale, reason: 'Teste de cancelamento');
        $fiscal = $fiscal->fresh();

        return [
            'status' => $fiscal->status,
            'number' => $fiscal->number,
            'event' => $fiscal->events()->where('event_type', 'inutilizacao')->where('status', 'authorized')->exists(),
        ];
    });

    expect($result['status'])->toBe('inutilized')
        ->and($result['number'])->toBe('2')
        ->and($result['event'])->toBeTrue();
});

test('número já inutilizado na SEFAZ não volta para a sequência', function () {
    $result = withTenant(function () {
        [$branch] = fiscalBranch('SP');
        $sale = openSale($branch);
        $fiscal = fiscalNote($sale, $branch, '2', 'rejected', '206');
        sequenceAt($branch, 3);

        app(EntityCancellationService::class)->cancel($sale, reason: 'Teste de cancelamento');
        $fiscal = $fiscal->fresh();

        return [
            'status' => $fiscal->status,
            'number' => $fiscal->number,
            'next' => (int) FiscalNumberSequence::query()->where('branch_id', $branch->id)->value('next_number'),
            'event' => $fiscal->events()->where('event_type', 'inutilizacao')->exists(),
        ];
    });

    expect($result['status'])->toBe('inutilized')
        ->and($result['number'])->toBe('2')
        ->and($result['next'])->toBe(3)
        ->and($result['event'])->toBeFalse();
});

test('não cancela a venda com NF autorizada ou pendente', function () {
    $result = withTenant(function () {
        [$branch] = fiscalBranch('SP');
        $authorizedSale = openSale($branch);
        fiscalNote($authorizedSale, $branch, '8', 'authorized');
        $pendingSale = openSale($branch);
        fiscalNote($pendingSale, $branch, '9', 'pending');
        $service = app(EntityCancellationService::class);
        $authorizedBlocked = false;
        $pendingBlocked = false;

        try {
            $service->cancel($authorizedSale, reason: 'Teste de cancelamento');
        } catch (CancellationBlockedException) {
            $authorizedBlocked = true;
        }

        try {
            $service->cancel($pendingSale, reason: 'Teste de cancelamento');
        } catch (CancellationBlockedException) {
            $pendingBlocked = true;
        }

        return [
            'authorized_blocked' => $authorizedBlocked,
            'pending_blocked' => $pendingBlocked,
            'authorized_status' => $authorizedSale->fresh()->status,
            'pending_status' => $pendingSale->fresh()->status,
        ];
    });

    expect($result['authorized_blocked'])->toBeTrue()
        ->and($result['pending_blocked'])->toBeTrue()
        ->and($result['authorized_status'])->not->toBe('cancelled')
        ->and($result['pending_status'])->not->toBe('cancelled');
});

test('alocação não reutiliza número de NF já autorizada', function () {
    $number = withTenant(function () {
        [$branch] = fiscalBranch('SP');
        $sale = openSale($branch);
        fiscalNote($sale, $branch, '4', 'authorized');
        sequenceAt($branch, 4);

        return app(FiscalNumberingService::class)->allocate($branch, FiscalDocumentType::Nfe, SALE_CLOSURE_SERIES)['number'];
    });

    expect($number)->toBe('5');
});

function fiscalBranch(string $state): array
{
    $branch = Branch::query()->firstOrFail();
    $address = $branch->address ?? [];
    $address['state'] = $state;
    $branch->update([
        'address' => $address,
        'fiscal_environment' => 'homologation',
    ]);

    return [$branch->fresh()];
}

function openSale(Branch $branch): CommercialDocument
{
    return CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'draft',
        'number' => 'VEN-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 50.30,
        'total' => 50.30,
        'branch_id' => $branch->id,
        'warehouse_id' => Warehouse::query()->value('id'),
    ]);
}

function fiscalNote(
    CommercialDocument $sale,
    Branch $branch,
    string $number,
    string $status,
    ?string $statusCode = null,
): FiscalDocument {
    return FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => $status,
        'number' => $number,
        'series' => SALE_CLOSURE_SERIES,
        'model' => '55',
        'environment' => 'homologation',
        'status_code' => $statusCode,
        'subtotal' => 50.30,
        'total' => 50.30,
        'gross_amount' => 50.30,
        'branch_id' => $branch->id,
        'commercial_document_id' => $sale->id,
    ]);
}

function sequenceAt(Branch $branch, int $next): void
{
    FiscalNumberSequence::query()->updateOrCreate(
        [
            'branch_id' => $branch->id,
            'type' => FiscalDocumentType::Nfe->value,
            'series' => SALE_CLOSURE_SERIES,
            'environment' => 'homologation',
        ],
        ['next_number' => $next],
    );
}
