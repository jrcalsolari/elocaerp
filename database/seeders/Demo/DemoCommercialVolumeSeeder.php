<?php

namespace Database\Seeders\Demo;

use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Models\CommercialDocument;
use App\Models\DocumentSequence;
use App\Models\Partner;
use App\Models\Product;
use App\Services\Commercial\NegotiationService;
use App\Services\Commercial\ProposalService;
use App\Services\Commercial\QuotationService;
use App\Services\Commercial\RentalService;
use App\Services\Operation\PurchaseQuoteService;
use App\Services\Operation\PurchaseService;
use App\Services\Operation\SaleService;
use App\Services\Operation\ServiceOrderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DemoCommercialVolumeSeeder extends Seeder
{
    public function run(DemoConstructionRentalContext $context): void
    {
        $this->ensureDocumentSequences();

        $clients = $context->clients->where('status', 'active')->values();
        $suppliers = $context->suppliers->values();
        $products = $context->products->values();
        $services = $context->services->values();

        if ($clients->isEmpty() || $products->isEmpty()) {
            return;
        }

        $quotationService = app(QuotationService::class);
        $rentalService = app(RentalService::class);
        $saleService = app(SaleService::class);
        $negotiationService = app(NegotiationService::class);
        $proposalService = app(ProposalService::class);
        $purchaseQuoteService = app(PurchaseQuoteService::class);
        $purchaseService = app(PurchaseService::class);
        $serviceOrderService = app(ServiceOrderService::class);

        $this->seedUntilCount(CommercialDocumentType::Quotation, 25, function (int $i) use ($quotationService, $context, $clients, $products) {
            $client = $clients[$i % $clients->count()];
            $product = $products[$i % $products->count()];
            $qty = ($i % 3) + 1;
            $unit = (float) $product->sale_price;

            return $quotationService->create([
                'branch_id' => $context->branches[$i % $context->branches->count()]->id,
                'partner_id' => $client->id,
                'price_table_id' => $context->priceTable->id,
                'valid_until' => now()->addDays(15 + $i)->toDateString(),
                'items' => [[
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'total' => $qty * $unit,
                ]],
            ]);
        });

        // Locações em situações fixas (canceladas, reservadas…) entram primeiro e contam para o total de 25.
        $this->seedStaticRentals($context, $clients, $products);

        $this->seedUntilCount(CommercialDocumentType::Rental, 25, function (int $i) use ($rentalService, $context, $clients, $products) {
            if ($i < 3) {
                return null;
            }

            $client = $clients[$i % $clients->count()];
            $product = $products[$i % $products->count()];
            $branch = $context->branches[$i % $context->branches->count()];
            $unit = (float) $product->sale_price;
            $days = 7 + ($i % 4) * 7;

            // O RentalService recusa locação acima do saldo livre (RN-DSP-09): o seed pula a combinação sem saldo.
            try {
                return $rentalService->create([
                    'branch_id' => $branch->id,
                    'warehouse_id' => $context->warehouses[$i % $context->warehouses->count()]->id,
                    'partner_id' => $client->id,
                    'start_date' => now()->subDays($i % 20)->toDateString(),
                    'end_date' => now()->addDays($days)->toDateString(),
                    'initial_status' => $i % 5 === 0 ? 'draft' : 'active',
                    'recurrence_cycle_days' => 30,
                    'billing_next_due_date' => now()->addDays(30)->toDateString(),
                    'items' => [[
                        'product_id' => $product->id,
                        'description' => $product->name,
                        'quantity' => 1,
                        'unit_price' => $unit,
                        'total' => $unit,
                    ]],
                ]);
            } catch (ValidationException) {
                return null;
            }
        });

        $this->seedUntilCount(CommercialDocumentType::Sale, 25, function (int $i) use ($saleService, $context, $clients, $products) {
            $quantityProducts = $products->filter(
                fn (Product $product) => $product->control_mode === ControlMode::QuantityTracked,
            )->values();

            if ($quantityProducts->isEmpty()) {
                return null;
            }

            $client = $clients[$i % $clients->count()];
            $product = $quantityProducts[$i % $quantityProducts->count()];
            $qty = ($i % 2) + 1;
            $unit = (float) $product->sale_price;
            $mainWarehouse = $context->warehouses->first();

            return $saleService->create([
                'branch_id' => $context->mainBranch->id,
                'warehouse_id' => $mainWarehouse->id,
                'partner_id' => $client->id,
                'issue_date' => now()->subDays($i % 45)->toDateString(),
                'payment_method' => $context->paymentMethods[$i % $context->paymentMethods->count()]->name,
                'items' => [[
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'total' => $qty * $unit,
                ]],
            ]);
        });

        $this->seedUntilCount(CommercialDocumentType::Negotiation, 20, function (int $i) use ($negotiationService, $context, $clients) {
            return $negotiationService->create([
                'branch_id' => $context->mainBranch->id,
                'partner_id' => $clients[$i % $clients->count()]->id,
                'notes' => 'Negociação obra '.$i.' — pacote equipamentos',
                'issue_date' => now()->subDays($i)->toDateString(),
            ]);
        });

        $this->seedUntilCount(CommercialDocumentType::Proposal, 20, function (int $i) use ($proposalService, $context, $clients, $products) {
            $product = $products[$i % $products->count()];
            $unit = (float) $product->sale_price;

            return $proposalService->create([
                'branch_id' => $context->mainBranch->id,
                'partner_id' => $clients[$i % $clients->count()]->id,
                'valid_until' => now()->addDays(20)->toDateString(),
                'items' => [[
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => 1,
                    'unit_price' => $unit,
                    'total' => $unit,
                ]],
            ]);
        });

        if ($suppliers->isNotEmpty()) {
            $this->seedUntilCount(CommercialDocumentType::PurchaseQuote, 20, function (int $i) use ($purchaseQuoteService, $context, $suppliers, $products) {
                $product = $products[$i % $products->count()];
                $unit = (float) ($product->cost_price ?: $product->sale_price * 0.6);

                $supplier = $suppliers[$i % $suppliers->count()];

                return $purchaseQuoteService->create([
                    'branch_id' => $context->mainBranch->id,
                    'supplier_ids' => [$supplier->id],
                    'items' => [[
                        'product_id' => $product->id,
                        'description' => $product->name,
                        'quantity' => ($i % 5) + 1,
                        'unit_price' => $unit,
                        'total' => $unit * (($i % 5) + 1),
                    ]],
                ]);
            });

            $this->seedUntilCount(CommercialDocumentType::PurchaseOrder, 20, function (int $i) use ($purchaseService, $context, $suppliers, $products) {
                $product = $products[$i % $products->count()];
                $qty = ($i % 4) + 1;
                $unit = (float) ($product->cost_price ?: $product->sale_price * 0.55);

                return $purchaseService->create([
                    'branch_id' => $context->mainBranch->id,
                    'partner_id' => $suppliers[$i % $suppliers->count()]->id,
                    'issue_date' => now()->subDays($i % 30)->toDateString(),
                    'items' => [[
                        'product_id' => $product->id,
                        'description' => $product->name,
                        'quantity' => $qty,
                        'unit_price' => $unit,
                        'total' => $qty * $unit,
                    ]],
                ]);
            });
        }

        $this->seedUntilCount(CommercialDocumentType::ServiceOrder, 20, function (int $i) use ($serviceOrderService, $context, $clients, $services) {
            $service = $services[$i % max(1, $services->count())];
            $unit = (float) $service->sale_price;

            return $serviceOrderService->create([
                'branch_id' => $context->mainBranch->id,
                'partner_id' => $clients[$i % $clients->count()]->id,
                'notes' => 'O.S. manutenção equipamento #'.$i,
                'items' => [[
                    'product_id' => $service->id,
                    'description' => $service->name,
                    'quantity' => 1,
                    'unit_price' => $unit,
                    'total' => $unit,
                ]],
            ]);
        });
    }

    private function ensureDocumentSequences(): void
    {
        foreach ([
            [CommercialDocumentType::PurchaseOrder, 'PC-', 1],
            [CommercialDocumentType::PurchaseQuote, 'COT-', 1],
        ] as [$type, $prefix, $nextNumber]) {
            DocumentSequence::query()->firstOrCreate(
                ['document_type' => $type->value, 'branch_id' => null],
                ['prefix' => $prefix, 'next_number' => $nextNumber],
            );
        }
    }

    /**
     * @param  Collection<int, Partner>  $clients
     * @param  Collection<int, Product>  $products
     */
    private function seedStaticRentals(DemoConstructionRentalContext $context, $clients, $products): void
    {
        $statuses = ['cancelled', 'reserved', 'approved', 'signed'];
        $existingExtra = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereIn('status', $statuses)
            ->count();

        foreach ($statuses as $index => $status) {
            $needed = 5 - (int) floor($existingExtra / count($statuses));
            for ($i = 0; $i < max(0, 5 - ($existingExtra > 0 ? 1 : 0)); $i++) {
                if (CommercialDocument::query()->where('type', CommercialDocumentType::Rental)->where('status', $status)->count() >= 5) {
                    break;
                }

                $client = $clients[($index + $i) % $clients->count()];
                $product = $products[($index + $i) % $products->count()];
                $number = 'LOC-DEMO-'.strtoupper($status).'-'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);

                if (CommercialDocument::query()->where('number', $number)->exists()) {
                    continue;
                }

                $unit = (float) $product->sale_price;
                $rental = CommercialDocument::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'type' => CommercialDocumentType::Rental,
                    'status' => $status,
                    'number' => $number,
                    'branch_id' => $context->mainBranch->id,
                    'start_date' => now()->subDays(60 - ($i * 5)),
                    'end_date' => now()->subDays(10 - $i),
                    'subtotal' => $unit,
                    'total' => $unit,
                ]);

                $rental->parties()->create(['partner_id' => $client->id, 'role' => 'client']);
                $rental->items()->create([
                    'product_id' => $product->id,
                    'description' => $product->name,
                    'quantity' => 1,
                    'unit_price' => $unit,
                    'total' => $unit,
                ]);
                $reservation = $rental->commitments()->create([
                    'reservation_product_id' => $product->id,
                    'commitment_type' => CommitmentType::Rental,
                    'availability_type' => 'reserved',
                    'start_date' => $rental->start_date,
                    'end_date' => $rental->end_date,
                    'operational_quantity' => 1,
                    'status' => $status === 'cancelled' ? 'cancelled' : 'active',
                ]);
                $reservation->items()->create([
                    'product_id' => $product->id,
                    'quantity' => 1,
                ]);
            }
        }
    }

    private function seedUntilCount(CommercialDocumentType $type, int $target, callable $factory): void
    {
        $count = CommercialDocument::query()->where('type', $type)->count();
        $attempts = 0;
        // Índice próprio: quando uma combinação é recusada (ex.: sem saldo livre), a próxima tentativa usa outra combinação.
        $index = $count;

        while ($count < $target && $attempts < $target * 2) {
            $result = $factory($index++);
            $attempts++;

            if ($result === null) {
                continue;
            }

            $count = CommercialDocument::query()->where('type', $type)->count();
        }
    }
}
