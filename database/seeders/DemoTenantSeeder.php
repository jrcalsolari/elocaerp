<?php

namespace Database\Seeders;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Enums\FinancialTitleType;
use App\Enums\PartnerType;
use App\Enums\PriceTablePurpose;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\BillingCycle;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\ContractTemplate;
use App\Models\CostCenter;
use App\Models\DocumentSequence;
use App\Models\Domain;
use App\Models\EmailTemplate;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PdvRegister;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\PriceTableItemPeriod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\SalesChannel;
use App\Models\SlaPolicy;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Models\Webhook;
use App\Services\Organization\BranchAttendanceService;
use App\Services\Platform\PdvSettingService;
use App\Services\Status\StatusRecordBackfiller;
use Database\Seeders\Demo\DemoAuthorizedFiscalSeeder;
use Database\Seeders\Demo\DemoConstrutorPublishedPageSeeder;
use Database\Seeders\Demo\DemoExploratoryMinimumSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Tests\Support\DemoTenantDatabase;

class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing')) {
            $tenant = DemoTenantDatabase::ensureDemoTenant();
            DemoTenantDatabase::ensureSqliteWritable(DemoTenantDatabase::databaseName());
        } else {
            $tenant = Tenant::query()->find('demo');

            if (! $tenant) {
                $tenant = Tenant::create([
                    'id' => 'demo',
                    'name' => 'Obra Fácil Locações',
                    'trade_name' => 'Obra Fácil',
                    'person_type' => 'pj',
                    'document' => '52.567.322/0001-19',
                    'document_digits' => '52567322000119',
                    'phone' => '(11) 3333-4400',
                    'email' => 'matriz@obrafacil.com.br',
                    'address' => [
                        'street' => 'Av. Engenheiro Luís Carlos Berrini',
                        'number' => '1500',
                        'neighborhood' => 'Brooklin',
                        'city' => 'São Paulo',
                        'state' => 'SP',
                        'zip_code' => '04571000',
                        'ibge_code' => '3550308',
                    ],
                ]);
            }
        }

        Domain::query()->firstOrCreate([
            'domain' => self::demoHostName(),
            'tenant_id' => $tenant->id,
        ]);

        $this->seedInto($tenant);
    }

    /**
     * Popula a empresa Obra Fácil (cadastros, comercial, financeiro, fiscal, agentes) no tenant informado.
     * Usado pelo tenant demo e pelo tenant da apresentação (`demo:presentation-tenant`).
     */
    public function seedInto(Tenant $tenant): void
    {
        $tenant->update([
            'name' => $tenant->name ?: 'Obra Fácil Locações',
            'trade_name' => $tenant->trade_name ?: 'Obra Fácil',
            'person_type' => $tenant->person_type?->value ?? 'pj',
            'document' => $tenant->document ?: '52.567.322/0001-19',
            'document_digits' => $tenant->document_digits ?: '52567322000119',
            'phone' => $tenant->phone ?: '(11) 3333-4400',
            'email' => $tenant->email ?: 'matriz@obrafacil.com.br',
            'address' => $tenant->address ?: [
                'street' => 'Av. Engenheiro Luís Carlos Berrini',
                'number' => '1500',
                'neighborhood' => 'Brooklin',
                'city' => 'São Paulo',
                'state' => 'SP',
                'zip_code' => '04571000',
                'ibge_code' => '3550308',
            ],
        ]);

        tenancy()->initialize($tenant);

        $this->call(FiscalCatalogSeeder::class);
        $this->call(FiscalSeeder::class);
        $this->call(AssetTypeSeeder::class);
        $this->call(StatusDefinitionSeeder::class);

        $mainBranch = Branch::query()->firstOrCreate(
            ['name' => 'Matriz'],
            [
                'trade_name' => 'Obra Fácil',
                'is_main' => true,
                'active' => true,
                'crt' => 3,
                'tax_regime' => 'lucro_presumido',
                'state_registration' => 'ISENTO',
                'ibge_code' => '3550308',
                'fiscal_environment' => 'homologation',
                'csc' => 'GPB0JBWLUR6HWFTVEAS6RJ69GPCROFPBBB8G',
                'csc_id' => '000001',
                'municipal_registration' => '123456',
                'document' => '52.567.322/0001-19',
                'rental_billing_mode' => 'invoice_and_nfse',
                'cnae' => '7732201',
                'email' => 'matriz@obrafacil.com.br',
                'phone' => '1133334400',
                'address' => [
                    'street' => 'Av. Engenheiro Luís Carlos Berrini',
                    'number' => '1500',
                    'neighborhood' => 'Brooklin',
                    'city' => 'São Paulo',
                    'state' => 'SP',
                    'zip_code' => '04571000',
                    'ibge_code' => '3550308',
                ],
            ]
        );
        $mainBranch->fill([
            'trade_name' => $mainBranch->trade_name ?: 'Obra Fácil',
            'crt' => $mainBranch->crt ?: 3,
            'tax_regime' => $mainBranch->tax_regime ?: 'lucro_presumido',
            'state_registration' => $mainBranch->state_registration ?: 'ISENTO',
            'ibge_code' => $mainBranch->ibge_code ?: '3550308',
            'fiscal_environment' => $mainBranch->fiscal_environment ?: 'homologation',
            'rental_billing_mode' => $mainBranch->rental_billing_mode?->value ?? 'invoice_and_nfse',
            'cnae' => $mainBranch->cnae ?: '7732201',
            'email' => $mainBranch->email ?: 'matriz@obrafacil.com.br',
            'phone' => $mainBranch->phone ?: '1133334400',
            'address' => array_merge($mainBranch->address ?? [], [
                'street' => 'Av. Engenheiro Luís Carlos Berrini',
                'number' => '1500',
                'neighborhood' => 'Brooklin',
                'city' => 'São Paulo',
                'state' => 'SP',
                'zip_code' => '04571000',
                'ibge_code' => '3550308',
            ]),
        ])->save();

        app(BranchAttendanceService::class)->seedDefaults($mainBranch);

        SlaPolicy::query()->firstOrCreate(
            ['is_default' => true],
            [
                'name' => 'Padrão',
                'pause_on_waiting' => true,
                'use_business_hours' => true,
                'targets' => SlaPolicy::defaultTargets(),
            ],
        );

        $warehouse = Warehouse::query()->firstOrCreate(
            ['code' => 'DEP01'],
            ['branch_id' => $mainBranch->id, 'name' => 'Depósito Principal', 'active' => true]
        );

        if ($warehouse->branch_id !== $mainBranch->id) {
            $warehouse->update(['branch_id' => $mainBranch->id]);
        }

        Branch::query()->firstOrCreate(
            ['name' => 'Filial Campinas'],
            ['is_main' => false, 'active' => true]
        );

        if (Partner::query()->count() === 0) {
            $partners = [
                [
                    'type' => PartnerType::Pj,
                    'name' => 'Silva Locações Ltda',
                    'legal_name' => 'Silva Locações Ltda',
                    'trade_name' => 'Silva Locações',
                    'document' => '12345678000199',
                    'email' => 'contato@silva.com',
                    'phone' => '11999990001',
                    'status' => 'active',
                    'is_client' => true,
                ],
                [
                    'type' => PartnerType::Pj,
                    'name' => 'TechRent Equipamentos',
                    'legal_name' => 'TechRent Equipamentos SA',
                    'document' => '98765432000188',
                    'email' => 'vendas@techrent.com',
                    'status' => 'active',
                    'is_client' => true,
                    'is_supplier' => true,
                ],
                [
                    'type' => PartnerType::Pj,
                    'name' => 'Construtora Horizonte',
                    'email' => 'financeiro@horizonte.com',
                    'status' => 'inactive',
                    'is_client' => true,
                ],
                [
                    'type' => PartnerType::Pf,
                    'name' => 'João Transportes',
                    'email' => 'joao@transportes.com',
                    'phone' => '11988887777',
                    'status' => 'active',
                    'is_carrier' => true,
                ],
                [
                    'type' => PartnerType::Pf,
                    'name' => 'Carla Representações',
                    'email' => 'carla@representacoes.com',
                    'phone' => '11977776666',
                    'status' => 'active',
                    'is_representative' => true,
                ],
                [
                    'type' => PartnerType::Pj,
                    'name' => 'Agro Máquinas SA',
                    'status' => 'active',
                    'is_lead' => true,
                ],
            ];

            foreach ($partners as $data) {
                Partner::query()->create(array_merge($data, [
                    'uuid' => (string) Str::uuid(),
                ]));
            }
        }

        if (Partner::query()->where('is_representative', true)->doesntExist()) {
            Partner::query()->create([
                'uuid' => (string) Str::uuid(),
                'type' => PartnerType::Pf,
                'name' => 'Carla Representações',
                'email' => 'carla@representacoes.com',
                'phone' => '11977776666',
                'status' => 'active',
                'is_representative' => true,
            ]);
        }

        $category = ProductCategory::query()->firstOrCreate(
            ['name' => 'Equipamentos'],
            ['slug' => 'equipamentos', 'active' => true]
        );

        $equipmentTypeId = AssetType::query()->where('key', 'equipment')->value('id');

        $betoneira = Product::query()->firstOrCreate(
            ['sku' => 'BET-400'],
            [
                'name' => 'Betoneira 400L',
                'control_mode' => ControlMode::Serialized,
                'category_id' => $category->id,
                'sale_price' => 350.00,
                'status' => 'active',
                'rental_enabled' => true,
                'sale_enabled' => true,
            ]
        );

        foreach (['BET-400-001', 'BET-400-002', 'BET-400-003'] as $index => $serial) {
            Asset::query()->firstOrCreate(
                ['product_id' => $betoneira->id, 'serial_number' => $serial],
                [
                    'asset_type_id' => $equipmentTypeId,
                    'asset_tag' => 'PAT-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'status' => 'available',
                    'warehouse_id' => $warehouse->id,
                    'branch_id' => $mainBranch->id,
                    'manufacturer' => 'ObraFácil',
                    'model' => '400L',
                    'manufactured_year' => 2022,
                ]
            );
        }

        Product::query()->firstOrCreate(
            ['sku' => 'MP-001'],
            [
                'name' => 'Martelo pneumático',
                'control_mode' => ControlMode::QuantityTracked,
                'category_id' => $category->id,
                'sale_price' => 120.00,
                'status' => 'active',
            ]
        );

        Product::query()->firstOrCreate(
            ['sku' => 'SRV-MONT'],
            [
                'name' => 'Montagem e instalação',
                'control_mode' => ControlMode::Service,
                'is_service' => true,
                'sale_price' => 250.00,
                'status' => 'active',
            ]
        );

        // Onda 2 — Comercial
        ProductVariant::query()->firstOrCreate(
            ['product_id' => $betoneira->id, 'sku' => 'BET-400-220V'],
            ['name' => '220V', 'sale_price' => 360.00, 'active' => true]
        );

        $priceTable = PriceTable::query()->firstOrCreate(
            ['name' => 'Tabela Padrão 2026'],
            [
                'currency' => 'BRL',
                'active' => true,
                'purpose' => PriceTablePurpose::Sale,
                'is_default' => true,
                'valid_from' => now()->startOfYear(),
            ],
        );

        $rentalPriceTable = PriceTable::query()->firstOrCreate(
            ['name' => 'Tabela Locação Padrão 2026'],
            [
                'currency' => 'BRL',
                'active' => true,
                'purpose' => PriceTablePurpose::Rental,
                'is_default' => true,
                'period_brackets' => [7, 15, 30],
                'valid_from' => now()->startOfYear(),
            ],
        );

        PriceTableItem::query()->firstOrCreate(
            ['price_table_id' => $priceTable->id, 'product_id' => $betoneira->id],
            ['unit_price' => 350.00, 'min_quantity' => 1]
        );

        $rentalItem = PriceTableItem::query()->firstOrCreate(
            ['price_table_id' => $rentalPriceTable->id, 'product_id' => $betoneira->id],
            ['unit_price' => 120.00, 'min_quantity' => 1],
        );

        foreach ([7 => 42.00, 15 => 78.00, 30 => 120.00] as $days => $tierPrice) {
            PriceTableItemPeriod::query()->firstOrCreate(
                ['price_table_item_id' => $rentalItem->id, 'up_to_days' => $days],
                ['unit_price' => $tierPrice],
            );
        }

        foreach ([
            [CommercialDocumentType::Quotation, 'ORC-', 2],
            [CommercialDocumentType::Sale, 'VEN-', 1],
            [CommercialDocumentType::SaleReturn, 'DEV-', 1],
            [CommercialDocumentType::Rental, 'LOC-', 2],
            [CommercialDocumentType::Proposal, 'PRO-', 1],
            [CommercialDocumentType::Negotiation, 'NEG-', 1],
            [CommercialDocumentType::Ticket, 'CH-', 1],
            [CommercialDocumentType::ServiceOrder, 'OS-', 1],
            [CommercialDocumentType::PurchaseOrder, 'PC-', 1],
            [CommercialDocumentType::PurchaseQuote, 'COT-', 1],
        ] as [$type, $prefix, $nextNumber]) {
            DocumentSequence::query()->firstOrCreate(
                ['document_type' => $type->value, 'branch_id' => null],
                ['prefix' => $prefix, 'next_number' => $nextNumber],
            );
        }

        $client = Partner::query()->where('is_client', true)->first();

        $quotation = CommercialDocument::query()->firstOrCreate(
            ['number' => 'ORC-2026-001'],
            [
                'type' => CommercialDocumentType::Quotation,
                'status' => CommercialDocumentStatus::Pending,
                'branch_id' => $mainBranch->id,
                'price_table_id' => $priceTable->id,
                'issue_date' => now(),
                'valid_until' => now()->addDays(15),
                'subtotal' => 350.00,
                'total' => 350.00,
            ]
        );

        if ($quotation->items()->count() === 0) {
            $quotation->items()->create([
                'product_id' => $betoneira->id,
                'description' => 'Betoneira 400L',
                'quantity' => 1,
                'unit_price' => 350.00,
                'total' => 350.00,
            ]);
        }

        if ($client && $quotation->parties()->count() === 0) {
            $quotation->parties()->create(['partner_id' => $client->id, 'role' => 'client']);
        }

        $rental = CommercialDocument::query()->firstOrCreate(
            ['number' => 'LOC-2026-001'],
            [
                'type' => CommercialDocumentType::Rental,
                'status' => CommercialDocumentStatus::Active,
                'branch_id' => $mainBranch->id,
                'start_date' => now(),
                'end_date' => now()->addDays(30),
                'subtotal' => 1050.00,
                'total' => 1050.00,
            ]
        );

        if ($client && $rental->parties()->count() === 0) {
            $rental->parties()->create(['partner_id' => $client->id, 'role' => 'client']);
        }

        BillingCycle::query()->firstOrCreate(
            ['commercial_document_id' => $rental->id, 'cycle_number' => 1],
            [
                'period_start' => now(),
                'period_end' => now()->addDays(30),
                'due_date' => now()->addDays(30),
                'amount' => 1050.00,
                'status' => 'pending',
            ]
        );

        $rental->commitments()->firstOrCreate(
            ['reservation_product_id' => $betoneira->id, 'commitment_type' => CommitmentType::Rental],
            [
                'availability_type' => 'reserved',
                'start_date' => now(),
                'end_date' => now()->addDays(30),
                'operational_quantity' => 1,
                'status' => 'active',
            ]
        );

        // Onda 4 — Documentos/Fiscal
        ContractTemplate::query()->firstOrCreate(
            ['name' => 'Contrato Locação Padrão'],
            ['type' => 'rental', 'content' => 'Contrato stub {{cliente}} {{valor}}', 'active' => true]
        );

        EmailTemplate::query()->firstOrCreate(
            ['name' => 'Boas-vindas locação'],
            ['subject' => 'Bem-vindo à locação', 'body' => 'Olá {{nome}}, sua locação foi confirmada.', 'event' => 'rental.created', 'active' => true]
        );

        // Onda 5 — Financeiro
        ChartOfAccount::query()->firstOrCreate(
            ['code' => '3.1.01'],
            ['name' => 'Receita de locação', 'type' => 'revenue', 'active' => true]
        );

        $costCenter = CostCenter::query()->firstOrCreate(
            ['code' => 'CC01'],
            ['name' => 'Operacional', 'active' => true]
        );

        $financialAccount = FinancialAccount::query()->firstOrCreate(
            ['name' => 'Conta Corrente Principal'],
            ['type' => 'bank', 'balance' => 10000, 'active' => true]
        );

        FinancialAccount::query()->firstOrCreate(
            ['name' => 'Conta Poupança'],
            ['type' => 'bank', 'balance' => 5000, 'active' => true]
        );

        PaymentMethod::query()->firstOrCreate(
            ['name' => 'PIX'],
            ['type' => 'pix', 'active' => true]
        );

        if ($client) {
            FinancialTitle::query()->firstOrCreate(
                ['description' => 'Locação LOC-2026-001 - ciclo 1'],
                [
                    'type' => FinancialTitleType::Receivable,
                    'status' => 'open',
                    'partner_id' => $client->id,
                    'commercial_document_id' => $rental->id,
                    'cost_center_id' => $costCenter->id,
                    'amount' => 1050.00,
                    'due_date' => now()->addDays(30),
                    'issue_date' => now(),
                ]
            );
        }

        // Onda 6 — Plataforma
        Webhook::query()->firstOrCreate(
            ['event' => 'commercial_document.created'],
            ['url' => 'https://example.com/webhooks/gestaohub', 'active' => true]
        );

        // PDV — consumidor final, caixa e terminais demo
        $consumerPartner = Partner::query()->firstOrCreate(
            ['name' => 'AO CONSUMIDOR'],
            [
                'uuid' => (string) Str::uuid(),
                'type' => PartnerType::Pf,
                'status' => 'active',
                'is_client' => true,
                'ind_final' => true,
            ],
        );

        if (in_array($consumerPartner->document_digits, ['00000000000', '00000000000000'], true)) {
            $consumerPartner->update(['document' => null]);
        }

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '3.1.04'],
            ['name' => 'Vendas de produtos', 'type' => 'revenue', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '4.1.04'],
            ['name' => 'Devolução de vendas', 'type' => 'expense', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '1.9.01'],
            ['name' => 'Abertura de caixa', 'type' => 'asset', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '1.9.02'],
            ['name' => 'Suprimento de caixa', 'type' => 'asset', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '1.9.03'],
            ['name' => 'Sangria de caixa', 'type' => 'asset', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '1.9.04'],
            ['name' => 'Fechamento de caixa', 'type' => 'asset', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '3.9.01'],
            ['name' => 'Sobra de caixa', 'type' => 'revenue', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '4.9.02'],
            ['name' => 'Falta de caixa', 'type' => 'expense', 'active' => true],
        );

        ChartOfAccount::query()->firstOrCreate(
            ['code' => '4.9.01'],
            ['name' => 'Ajuste de caixa', 'type' => 'expense', 'active' => true],
        );

        $salesChannel = SalesChannel::query()->firstOrCreate(
            ['name' => 'Loja física'],
            ['active' => true],
        );

        app(PdvSettingService::class)->sync([
            'default_consumer_partner_id' => $consumerPartner->id,
            'sale_chart_of_account_id' => ChartOfAccount::query()->where('name', 'Vendas de produtos')->value('id'),
            'sale_return_chart_of_account_id' => ChartOfAccount::query()->where('name', 'Devolução de vendas')->value('id'),
            'opening_chart_of_account_id' => ChartOfAccount::query()->where('name', 'Abertura de caixa')->value('id'),
            'supply_chart_of_account_id' => ChartOfAccount::query()->where('name', 'Suprimento de caixa')->value('id'),
            'withdrawal_chart_of_account_id' => ChartOfAccount::query()->where('name', 'Sangria de caixa')->value('id'),
            'surplus_chart_of_account_id' => ChartOfAccount::query()->where('name', 'Sobra de caixa')->value('id'),
            'shortage_chart_of_account_id' => ChartOfAccount::query()->where('name', 'Falta de caixa')->value('id'),
            'closing_chart_of_account_id' => ChartOfAccount::query()->where('name', 'Fechamento de caixa')->value('id'),
            'cost_center_id' => CostCenter::query()->where('code', 'CC01')->value('id'),
            'default_sales_channel_id' => $salesChannel->id,
            'auto_post_opening_to_financial' => false,
            'require_salesperson' => false,
            'require_partner' => false,
            'receipt_footer_text' => 'Obrigado pela preferência!',
        ]);

        $pdvCashAccount = FinancialAccount::query()->firstOrCreate(
            ['name' => 'Caixa Filiais'],
            ['type' => 'cash', 'balance' => 0, 'active' => true],
        );

        PaymentMethod::query()->firstOrCreate(
            ['name' => 'Dinheiro'],
            [
                'type' => 'cash',
                'active' => true,
                'auto_confirm' => 'always',
                'available_pdv' => true,
                'financial_account_id' => $pdvCashAccount->id,
            ],
        );

        $mainBranchForPdv = Branch::query()->where('is_main', true)->first();
        $campinasBranch = Branch::query()->where('name', 'Filial Campinas')->first();

        if ($mainBranchForPdv) {
            PdvRegister::query()->firstOrCreate(
                ['name' => 'Caixa 01 — Matriz', 'branch_id' => $mainBranchForPdv->id],
                [
                    'code' => 'CX01',
                    'financial_account_id' => $pdvCashAccount->id,
                    'active' => true,
                ],
            );
        }

        if ($campinasBranch) {
            PdvRegister::query()->firstOrCreate(
                ['name' => 'Caixa 02 — Campinas', 'branch_id' => $campinasBranch->id],
                [
                    'code' => 'CX02',
                    'financial_account_id' => $pdvCashAccount->id,
                    'active' => true,
                ],
            );
        }

        if (! app()->environment('testing')) {
            $this->call(DemoConstructionRentalSeeder::class);
        }

        // FIS-001: garante NF-e/NFS-e/NFC-e autorizadas (fake/homolog) sem SEFAZ real.
        // Idempotente — pode rodar sem migrate:fresh no demo.
        $this->call(DemoAuthorizedFiscalSeeder::class);

        // Central de agentes — catálogo padrão (idempotente: só cria os que faltam).
        $this->call(AutomationAgentDefaultsSeeder::class);

        $this->call(DemoExploratoryMinimumSeeder::class);
        $this->call(DemoConstrutorPublishedPageSeeder::class);

        // Papéis/permissões e tenant_members (operador, admin) após volume ou migrate-fresh tenant.
        $this->call(TenantRolesSeeder::class);

        // Liga à situação os registros gravados direto no banco pelos seeders de volume.
        app(StatusRecordBackfiller::class)->backfill();

        tenancy()->end();

        $this->call(DemoOperatorSeeder::class, false, ['tenant' => $tenant]);
    }

    private static function demoHostName(): string
    {
        if (app()->environment(['local', 'testing'])) {
            return 'demo.localhost';
        }

        $suffix = (string) config('tenancy.tenant_domain_suffix', 'localhost');

        return 'demo.'.$suffix;
    }
}
