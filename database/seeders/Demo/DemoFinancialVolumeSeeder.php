<?php

namespace Database\Seeders\Demo;

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Models\BillingCycle;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Services\Financial\SettlementService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class DemoFinancialVolumeSeeder extends Seeder
{
    public function run(DemoConstructionRentalContext $context): void
    {
        if ($context->adminUser) {
            Auth::login($context->adminUser);
        }

        $this->seedReceivables($context);
        $this->seedPayables($context);
        $this->seedSettlements($context);
        $this->seedFiscalDocuments($context);

        Auth::logout();
    }

    private function seedReceivables(DemoConstructionRentalContext $context): void
    {
        $target = 30;
        $existing = FinancialTitle::query()->where('type', FinancialTitleType::Receivable)->count();

        $clients = $context->clients->where('status', 'active')->values();
        $rentals = CommercialDocument::query()->where('type', CommercialDocumentType::Rental)->get();
        $sales = CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->get();

        $i = 0;
        foreach ($rentals as $rental) {
            if ($existing >= $target) {
                break;
            }

            $cycles = BillingCycle::query()->where('commercial_document_id', $rental->id)->get();
            foreach ($cycles as $cycle) {
                if ($existing >= $target) {
                    break 2;
                }

                $description = 'Locação '.$rental->number.' - ciclo '.$cycle->cycle_number;
                if (FinancialTitle::query()->where('description', $description)->exists()) {
                    continue;
                }

                FinancialTitle::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'type' => FinancialTitleType::Receivable,
                    'status' => match ($i % 4) {
                        0 => 'open',
                        1 => 'paid',
                        2 => 'partial',
                        default => 'open',
                    },
                    'partner_id' => $rental->parties()->whereIn('role', ['client', 'customer'])->value('partner_id')
                        ?? $clients->random()?->id,
                    'commercial_document_id' => $rental->id,
                    'billing_cycle_id' => $cycle->id,
                    'cost_center_id' => $context->costCenter->id,
                    'amount' => $cycle->amount,
                    'due_date' => $cycle->due_date ?? now()->addDays(10 + $i),
                    'issue_date' => now()->subDays($i % 20),
                    'description' => $description,
                    'paid_amount' => $i % 4 === 1 ? $cycle->amount : ($i % 4 === 2 ? $cycle->amount * 0.5 : 0),
                ]);
                $existing++;
                $i++;
            }
        }

        foreach ($sales as $sale) {
            if ($existing >= $target) {
                break;
            }

            if (FinancialTitle::query()->where('commercial_document_id', $sale->id)->exists()) {
                continue;
            }

            FinancialTitle::query()->create([
                'uuid' => (string) Str::uuid(),
                'type' => FinancialTitleType::Receivable,
                'status' => $i % 3 === 0 ? 'paid' : 'open',
                'partner_id' => $sale->parties()->whereIn('role', ['client', 'customer'])->value('partner_id'),
                'commercial_document_id' => $sale->id,
                'cost_center_id' => $context->costCenter->id,
                'amount' => $sale->total,
                'due_date' => now()->addDays(5 + ($i % 15)),
                'issue_date' => $sale->issue_date ?? now(),
                'description' => 'Venda '.$sale->number,
                'paid_amount' => $i % 3 === 0 ? $sale->total : 0,
            ]);
            $existing++;
            $i++;
        }

        while ($existing < $target && $clients->isNotEmpty()) {
            $client = $clients[$existing % $clients->count()];
            FinancialTitle::query()->create([
                'uuid' => (string) Str::uuid(),
                'type' => FinancialTitleType::Receivable,
                'status' => $existing % 5 === 0 ? 'paid' : 'open',
                'partner_id' => $client->id,
                'cost_center_id' => $context->costCenter->id,
                'amount' => 500 + ($existing * 47),
                'due_date' => now()->subDays($existing % 10)->addDays(30),
                'issue_date' => now()->subDays($existing % 25),
                'description' => 'Locação avulsa demo #'.$existing,
                'paid_amount' => $existing % 5 === 0 ? 500 + ($existing * 47) : 0,
            ]);
            $existing++;
        }
    }

    private function seedPayables(DemoConstructionRentalContext $context): void
    {
        $target = 25;
        $existing = FinancialTitle::query()->where('type', FinancialTitleType::Payable)->count();
        $suppliers = $context->suppliers->values();

        $descriptions = [
            'Compra equipamentos betoneira', 'Manutenção frota compactadores', 'Frete andaimes',
            'Peças reposição geradores', 'Serviço calibração', 'Seguro equipamentos',
            'Combustível geradores', 'Aluguel galpão depósito', 'EPI equipe expedição',
        ];

        while ($existing < $target && $suppliers->isNotEmpty()) {
            $supplier = $suppliers[$existing % $suppliers->count()];
            FinancialTitle::query()->create([
                'uuid' => (string) Str::uuid(),
                'type' => FinancialTitleType::Payable,
                'status' => match ($existing % 4) {
                    0 => 'open',
                    1 => 'paid',
                    2 => 'partial',
                    default => 'open',
                },
                'partner_id' => $supplier->id,
                'cost_center_id' => $context->costCenter->id,
                'amount' => 800 + ($existing * 120),
                'due_date' => now()->addDays(7 + ($existing % 20)),
                'issue_date' => now()->subDays($existing % 15),
                'description' => $descriptions[$existing % count($descriptions)].' #'.$existing,
                'paid_amount' => $existing % 4 === 1 ? 800 + ($existing * 120) : ($existing % 4 === 2 ? 400 : 0),
            ]);
            $existing++;
        }
    }

    private function seedSettlements(DemoConstructionRentalContext $context): void
    {
        $settlementService = app(SettlementService::class);
        $paymentMethod = $context->paymentMethods->first();
        $target = 20;
        $existing = FinancialSettlement::query()->count();

        $titles = FinancialTitle::query()
            ->whereIn('status', ['open', 'partial'])
            ->orderBy('due_date')
            ->limit($target * 2)
            ->get();

        foreach ($titles as $title) {
            if ($existing >= $target) {
                break;
            }

            if (! in_array($title->status, ['open', 'partial'], true)) {
                continue;
            }

            $amount = $title->remainingAmount();
            if ($amount <= 0) {
                continue;
            }

            try {
                $settlementService->settle($title, [
                    'financial_account_id' => $context->financialAccount->id,
                    'payment_method_id' => $paymentMethod?->id,
                    'amount' => min($amount, $amount * 0.5 + 100),
                    'settled_at' => now()->subDays($existing % 10)->toDateString(),
                    'notes' => 'Baixa demo Obra Fácil',
                ]);
                $existing++;
            } catch (\Throwable) {
                //
            }
        }
    }

    /**
     * Garante NF-e / NFS-e / NFC-e autorizadas (homolog/fake) sem depender do
     * count() global — as NF de compra em rascunho (PurchaseService) não bloqueiam.
     */
    public function seedFiscalDocuments(DemoConstructionRentalContext $context): void
    {
        $branchId = $context->mainBranch->id
            ?? Branch::query()->where('is_main', true)->value('id');
        $client = $context->clients->first()
            ?? Partner::query()->where('is_client', true)->first();
        $consumer = Partner::query()->where('name', 'AO CONSUMIDOR')->first() ?? $client;
        $supplier = $context->suppliers->first()
            ?? Partner::query()->where('is_supplier', true)->first()
            ?? $client;

        $rental = CommercialDocument::query()->where('type', CommercialDocumentType::Rental)->first();
        $sale = CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->first();

        $this->upsertAuthorizedFiscal($context, [
            'number' => 'DEMO-NFE-001',
            'type' => FiscalDocumentType::Nfe,
            'model' => '55',
            'series' => '1',
            'access_key' => '35260952567322000119550010000000011123456780',
            'protocol' => 'FAKE-NFE-DEMO001',
            'partner_id' => $sale?->parties()->whereIn('role', ['client', 'customer'])->value('partner_id') ?? $client?->id,
            'commercial_document_id' => $sale?->id,
            'branch_id' => $sale?->branch_id ?? $branchId,
            'total' => (float) ($sale?->total ?? 1850.00),
            'issue_offset_days' => 3,
        ]);

        $this->upsertAuthorizedFiscal($context, [
            'number' => 'DEMO-NFSE-001',
            'type' => FiscalDocumentType::Nfse,
            'model' => null,
            'series' => '1',
            'access_key' => 'NFS352609525673220001190000000000000000000001',
            'protocol' => 'FAKE-NFSE-DEMO001',
            'partner_id' => $rental?->parties()->whereIn('role', ['client', 'customer'])->value('partner_id') ?? $client?->id,
            'commercial_document_id' => $rental?->id,
            'branch_id' => $rental?->branch_id ?? $branchId,
            'total' => (float) ($rental?->total ?? 1050.00),
            'issue_offset_days' => 2,
        ]);

        $this->upsertAuthorizedFiscal($context, [
            'number' => 'DEMO-NFCE-001',
            'type' => FiscalDocumentType::Nfce,
            'model' => '65',
            'series' => '1',
            'access_key' => '35260952567322000119650010000000011123456781',
            'protocol' => 'FAKE-NFCE-DEMO001',
            'partner_id' => $consumer?->id,
            'commercial_document_id' => null,
            'branch_id' => $branchId,
            'total' => 89.90,
            'issue_offset_days' => 1,
        ]);

        $this->seedPurchaseDraftsIfMissing($branchId, $supplier?->id);

        $this->seedAuthorizedFiscalVolume($context, $branchId, $client?->id);
    }

    /**
     * @param  array{
     *     number: string,
     *     type: FiscalDocumentType,
     *     model: ?string,
     *     series: string,
     *     access_key: string,
     *     protocol: string,
     *     partner_id: ?string,
     *     commercial_document_id: ?string,
     *     branch_id: ?string,
     *     total: float,
     *     issue_offset_days: int
     * }  $spec
     */
    private function upsertAuthorizedFiscal(DemoConstructionRentalContext $context, array $spec): void
    {
        $issuedAt = now()->subDays($spec['issue_offset_days']);
        $total = round($spec['total'], 2);

        FiscalDocument::query()->firstOrCreate(
            ['number' => $spec['number']],
            [
                'uuid' => (string) Str::uuid(),
                'type' => $spec['type'],
                'status' => 'authorized',
                'model' => $spec['model'],
                'series' => $spec['series'],
                'environment' => 'homologation',
                'access_key' => $spec['access_key'],
                'protocol' => $spec['protocol'],
                'status_code' => '100',
                'status_message' => 'Autorizado (ambiente fake)',
                'xml_content' => $this->fakeAuthorizedXml($spec['type'], $spec['number'], $spec['access_key'], $spec['protocol']),
                'partner_id' => $spec['partner_id'],
                'commercial_document_id' => $spec['commercial_document_id'],
                'branch_id' => $spec['branch_id'] ?? $context->mainBranch->id ?? null,
                'issue_date' => $issuedAt,
                'competence_date' => $issuedAt,
                'subtotal' => $total,
                'tax_total' => 0,
                'total' => $total,
                'gross_amount' => $total,
                'net_amount' => $total,
                'authorized_at' => $issuedAt,
            ]
        );
    }

    private function seedPurchaseDraftsIfMissing(?string $branchId, ?string $supplierId): void
    {
        $existing = FiscalDocument::query()
            ->where('type', FiscalDocumentType::NfPurchase)
            ->where('status', 'draft')
            ->count();

        for ($i = $existing; $i < 3; $i++) {
            $total = 420 + ($i * 80);

            FiscalDocument::query()->firstOrCreate(
                ['number' => 'DEMO-NFP-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT)],
                [
                    'uuid' => (string) Str::uuid(),
                    'type' => FiscalDocumentType::NfPurchase,
                    'status' => 'draft',
                    'model' => '55',
                    'series' => '1',
                    'environment' => 'homologation',
                    'partner_id' => $supplierId,
                    'branch_id' => $branchId,
                    'issue_date' => now()->subDays(8 + $i),
                    'subtotal' => $total,
                    'tax_total' => 0,
                    'total' => $total,
                    'gross_amount' => $total,
                    'net_amount' => $total,
                ]
            );
        }
    }

    private function seedAuthorizedFiscalVolume(
        DemoConstructionRentalContext $context,
        ?string $branchId,
        ?string $clientId,
    ): void {
        $rentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->orderBy('created_at')
            ->limit(2)
            ->get();

        foreach ($rentals as $index => $rental) {
            $this->upsertAuthorizedFiscal($context, [
                'number' => 'STUB-NFS-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'type' => FiscalDocumentType::Nfse,
                'model' => null,
                'series' => '1',
                'access_key' => 'NFS35260952567322000119000000000000000000'.str_pad((string) ($index + 2), 2, '0', STR_PAD_LEFT),
                'protocol' => 'FAKE-NFSE-STUB'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                'partner_id' => $rental->parties()->whereIn('role', ['client', 'customer'])->value('partner_id') ?? $clientId,
                'commercial_document_id' => $rental->id,
                'branch_id' => $rental->branch_id ?? $branchId,
                'total' => (float) $rental->total,
                'issue_offset_days' => 5 + $index,
            ]);
        }

        $sales = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->orderBy('created_at')
            ->limit(2)
            ->get();

        foreach ($sales as $index => $sale) {
            $this->upsertAuthorizedFiscal($context, [
                'number' => 'STUB-NFE-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'type' => FiscalDocumentType::Nfe,
                'model' => '55',
                'series' => '1',
                'access_key' => '352609525673220001195500100000000'.str_pad((string) ($index + 2), 2, '0', STR_PAD_LEFT).'123456780',
                'protocol' => 'FAKE-NFE-STUB'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                'partner_id' => $sale->parties()->whereIn('role', ['client', 'customer'])->value('partner_id') ?? $clientId,
                'commercial_document_id' => $sale->id,
                'branch_id' => $sale->branch_id ?? $branchId,
                'total' => (float) $sale->total,
                'issue_offset_days' => 6 + $index,
            ]);
        }
    }

    private function fakeAuthorizedXml(
        FiscalDocumentType $type,
        string $number,
        string $accessKey,
        string $protocol,
    ): string {
        $safeNumber = htmlspecialchars($number, ENT_XML1);
        $safeKey = htmlspecialchars($accessKey, ENT_XML1);
        $safeProtocol = htmlspecialchars($protocol, ENT_XML1);

        if ($type === FiscalDocumentType::Nfse) {
            return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<NFSe xmlns="http://www.sped.fazenda.gov.br/nfse">
  <infNFSe Id="{$safeKey}">
    <nNFSe>{$safeNumber}</nNFSe>
    <tpAmb>2</tpAmb>
    <nProt>{$safeProtocol}</nProt>
    <cStat>100</cStat>
    <xMotivo>Autorizado (ambiente fake)</xMotivo>
  </infNFSe>
</NFSe>
XML;
        }

        $model = $type === FiscalDocumentType::Nfce ? '65' : '55';

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<nfeProc versao="4.00" xmlns="http://www.portalfiscal.inf.br/nfe">
  <NFe>
    <infNFe Id="NFe{$safeKey}" versao="4.00">
      <ide>
        <mod>{$model}</mod>
        <serie>1</serie>
        <nNF>{$safeNumber}</nNF>
        <tpAmb>2</tpAmb>
        <finNFe>1</finNFe>
      </ide>
    </infNFe>
  </NFe>
  <protNFe versao="4.00">
    <infProt>
      <tpAmb>2</tpAmb>
      <chNFe>{$safeKey}</chNFe>
      <nProt>{$safeProtocol}</nProt>
      <cStat>100</cStat>
      <xMotivo>Autorizado (ambiente fake)</xMotivo>
    </infProt>
  </protNFe>
</nfeProc>
XML;
    }
}
