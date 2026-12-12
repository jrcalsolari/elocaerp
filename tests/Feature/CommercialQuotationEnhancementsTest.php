<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\PartnerType;
use App\Enums\PriceTablePurpose;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\DocumentSequence;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Stock\StockPositionService;
use Database\Seeders\DatabaseSeeder;
use Inertia\Support\Header as InertiaHeader;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    // Ids são UUID: "o mais recente" sai dos documentos criados pelo próprio teste, nunca da ordem do id.
    $this->existingDocumentIds = withTenant(fn () => CommercialDocument::query()->pluck('id')->all());
});

test('document sequence allocates incremental quotation numbers', function () {
    actingAsTenantUser();

    DocumentSequence::query()->updateOrCreate(
        ['document_type' => CommercialDocumentType::Quotation->value, 'branch_id' => null],
        ['prefix' => 'ORC-', 'next_number' => 10],
    );

    $service = app(DocumentSequenceService::class);

    expect($service->allocate(CommercialDocumentType::Quotation->value))->toBe('ORC-10')
        ->and($service->allocate(CommercialDocumentType::Quotation->value))->toBe('ORC-11');
});

test('quotation create persists sequential number branch and warehouse', function () {
    actingAsTenantUser();

    [$client, $product, $branch, $warehouse] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
            Branch::query()->where('active', true)->first(),
            Warehouse::query()->where('active', true)->first(),
        ];
    });

    withTenant(fn () => DocumentSequence::query()->updateOrCreate(
        ['document_type' => CommercialDocumentType::Quotation->value, 'branch_id' => null],
        ['prefix' => 'ORC-', 'next_number' => 99],
    ));

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    withTenant(function () use ($branch, $warehouse) {
        $doc = CommercialDocument::query()->where('number', 'ORC-99')->first();

        expect($doc)->not->toBeNull()
            ->and($doc->branch_id)->toBe($branch->id)
            ->and($doc->warehouse_id)->toBe($warehouse->id);
    });
});

test('stock positions ignore products without physical stock control', function () {
    actingAsTenantUser();

    withTenant(function () {
        $warehouse = Warehouse::query()->where('active', true)->first();
        $tracked = Product::query()->where('control_mode', ControlMode::QuantityTracked)->first();
        $untracked = Product::query()->firstOrCreate(
            ['sku' => 'UNTRACKED-TEST'],
            [
                'name' => 'Item sem controle',
                'control_mode' => ControlMode::QuantityUntracked,
                'tracks_stock' => false,
                'sale_price' => 10,
                'status' => 'active',
            ],
        );

        StockBalance::query()->firstOrCreate(
            ['product_id' => $tracked->id, 'warehouse_id' => $warehouse->id],
            ['quantity' => 5, 'reserved_quantity' => 0],
        );

        $service = app(StockPositionService::class);
        $positions = $service->positionsForProducts([$tracked->id, $untracked->id], $warehouse->id);

        expect($positions)->toHaveKey($tracked->id)
            ->and($positions[$tracked->id]['available'])->toBe(5.0)
            ->and($positions)->not->toHaveKey($untracked->id);
    });
});

test('price table items sync on update', function () {
    actingAsTenantUser();

    [$table, $product] = withTenant(function () {
        return [
            PriceTable::query()->where('purpose', PriceTablePurpose::Sale->value)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->put(route('commercial.price-tables.update', $table), [
        'name' => $table->name,
        'purpose' => PriceTablePurpose::Sale->value,
        'currency' => 'BRL',
        'active' => true,
        'items' => [
            [
                'product_id' => $product->id,
                'unit_price' => 123.45,
                'min_quantity' => 2,
            ],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(function () use ($table, $product) {
        $item = PriceTableItem::query()
            ->where('price_table_id', $table->id)
            ->where('product_id', $product->id)
            ->first();

        expect($item)->not->toBeNull()
            ->and((float) $item->unit_price)->toBe(123.45)
            ->and((float) $item->min_quantity)->toBe(2.0);
    });
});

test('quotation show overlay returns quotation details', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 150],
        ],
        'notes' => 'Proposta demo',
    ])->assertRedirect(route('commercial.quotations.index'));

    $doc = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->whereNotIn('id', $this->existingDocumentIds)->latest('created_at')
        ->first());

    expect($doc)->not->toBeNull();

    $this->get(route('commercial.quotations.index', [
        '_modal' => 'show-quotation',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Commercial/Quotations/Index')
        ->where('modalProps.quotation.id', $doc->id)
        ->where('modalProps.quotation.number', $doc->number)
        ->where('modalProps.canEdit', true)
        ->has('modalProps.conversion')
    );

    $this->get(route('commercial.documents.show-panel', $doc))
        ->assertOk()
        ->assertJsonPath('panel', 'quotation')
        ->assertJsonPath('props.quotation.id', $doc->id);

    $this->withHeaders([
        InertiaHeader::INERTIA => 'true',
        InertiaHeader::VERSION => (string) app(HandleInertiaRequests::class)->version(request()),
        InertiaHeader::PARTIAL_COMPONENT => 'Commercial/Quotations/Index',
        InertiaHeader::PARTIAL_ONLY => 'modalProps',
    ])->get(route('commercial.quotations.index', [
        '_modal' => 'show-quotation',
        '_record' => $doc->id,
    ]))->assertOk()
        ->assertJsonPath('component', 'Commercial/Quotations/Index')
        ->assertJsonPath('props.modalProps.quotation.id', $doc->id)
        ->assertJsonPath('props.modalProps.quotation.number', $doc->number)
        ->assertJsonStructure(['props' => ['modalProps' => ['quotation' => ['items'], 'canEdit', 'conversion']]]);
});

test('quotation convert overlay returns quotation and form options', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 90, 'commercial_intent' => 'sale'],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    $doc = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->whereNotIn('id', $this->existingDocumentIds)->latest('created_at')
        ->first());

    $this->get(route('commercial.quotations.index', [
        '_modal' => 'convert-quotation',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Commercial/Quotations/Index')
        ->where('modalProps.quotation.id', $doc->id)
        ->has('modalProps.conversion')
        ->has('modalProps.warehouses')
        ->has('modalProps.paymentMethods')
    );

    $this->withHeaders([
        InertiaHeader::INERTIA => 'true',
        InertiaHeader::VERSION => (string) app(HandleInertiaRequests::class)->version(request()),
        InertiaHeader::PARTIAL_COMPONENT => 'Commercial/Quotations/Index',
        InertiaHeader::PARTIAL_ONLY => 'modalProps',
    ])->get(route('commercial.quotations.index', [
        '_modal' => 'convert-quotation',
        '_record' => $doc->id,
    ]))->assertOk()
        ->assertJsonPath('props.modalProps.quotation.id', $doc->id)
        ->assertJsonStructure(['props' => ['modalProps' => ['conversion' => ['has_sale'], 'warehouses', 'paymentMethods']]]);
});

test('quotation store redirects to index after create', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'notes' => 'Ciclo overlay fecha após salvar',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 40],
        ],
    ])
        ->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHas('success');

    $doc = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->where('notes', 'Ciclo overlay fecha após salvar')
        ->first());

    expect($doc)->not->toBeNull();
});

test('quotation search finds document by customer name', function () {
    actingAsTenantUser();

    [$product, $client] = withTenant(function () {
        $client = Partner::query()->create([
            'type' => PartnerType::Pj,
            'name' => 'Cliente Busca Overlay QA',
            'legal_name' => 'Cliente Busca Overlay QA LTDA',
            'is_client' => true,
        ]);

        return [
            Product::query()->where('is_service', false)->first(),
            $client,
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 55],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    $doc = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->whereHas('parties', fn ($q) => $q->where('partner_id', $client->id))
        ->whereNotIn('id', $this->existingDocumentIds)->latest('created_at')
        ->first());

    expect($doc)->not->toBeNull();

    $this->get(route('commercial.quotations.index', ['search' => 'Busca Overlay QA']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Quotations/Index')
            ->where('filters.search', 'Busca Overlay QA')
            ->has('items.data')
            ->where('items.data', fn ($items) => collect($items)->contains(
                fn ($row) => ($row['id'] ?? null) === $doc->id,
            ))
        );

    $this->get(route('commercial.quotations.index', ['search' => $doc->number]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('items.data')
            ->where('items.data', fn ($items) => collect($items)->contains(
                fn ($row) => ($row['id'] ?? null) === $doc->id,
            ))
        );
});

test('quotation edit overlay returns draft record', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 80],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    $doc = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->whereNotIn('id', $this->existingDocumentIds)->latest('created_at')
        ->first());

    $this->get(route('commercial.quotations.index', [
        '_modal' => 'edit-quotation',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Commercial/Quotations/Index')
        ->where('modalProps.record.id', $doc->id)
        ->has('modalProps.partners')
        ->has('modalProps.products')
    );
});

test('quotation update persists draft changes', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    $doc = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->where('status', CommercialDocumentStatus::Draft->value)
        ->whereNotIn('id', $this->existingDocumentIds)->latest('created_at')
        ->first());

    expect($doc)->not->toBeNull();

    $this->put(route('commercial.quotations.update', $doc), [
        'partner_id' => $client->id,
        'notes' => 'Orçamento revisado',
        'discount' => 10,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    withTenant(function () use ($doc) {
        $fresh = $doc->fresh(['items']);

        expect($fresh->notes)->toBe('Orçamento revisado')
            ->and((float) $fresh->discount)->toBe(10.0)
            ->and((float) $fresh->items->first()->quantity)->toBe(2.0)
            ->and((float) $fresh->total)->toBe(190.0);
    });
});

test('quotation edit is blocked for documents that are not draft', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    $doc = withTenant(function () {
        $document = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Quotation)
            ->whereNotIn('id', $this->existingDocumentIds)->latest('created_at')
            ->first();

        $document->update(['status' => CommercialDocumentStatus::Completed->value]);

        return $document->fresh();
    });

    $this->get(route('commercial.quotations.index', [
        '_modal' => 'edit-quotation',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Commercial/Quotations/Index')
        ->where('modalProps', null)
    );

    $this->from(route('commercial.quotations.index'))
        ->put(route('commercial.quotations.update', $doc), [
            'partner_id' => $client->id,
            'notes' => 'Não deve persistir',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3, 'unit_price' => 100],
            ],
        ])
        ->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHasErrors('status');

    withTenant(function () use ($doc) {
        expect($doc->fresh()->notes)->not->toBe('Não deve persistir');
    });
});

test('quotation stores commercial intent and converts into sale and rental', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        $product = Product::query()->where('is_service', false)->first();
        $product->update(['sale_enabled' => true, 'rental_enabled' => true]);

        return [
            Partner::query()->where('is_client', true)->first(),
            $product->fresh(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'notes' => 'Misto venda e locação',
        'items' => [
            [
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 100,
                'commercial_intent' => 'sale',
            ],
            [
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => 350,
                'commercial_intent' => 'rental',
            ],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    $quotation = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->where('notes', 'Misto venda e locação')
        ->whereNotIn('id', $this->existingDocumentIds)->latest('created_at')
        ->first());

    expect($quotation)->not->toBeNull();

    withTenant(function () use ($quotation) {
        $intents = $quotation->items()->pluck('commercial_intent')->map(
            fn ($intent) => $intent instanceof BackedEnum ? $intent->value : (string) $intent,
        )->all();

        expect($intents)->toContain('sale')->toContain('rental');
    });

    $this->get(route('commercial.quotations.index', [
        '_modal' => 'show-quotation',
        '_record' => $quotation->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('modalProps.conversion.can_convert', true)
        ->where('modalProps.conversion.has_sale', true)
        ->where('modalProps.conversion.has_rental', true)
        ->where('modalProps.conversion.ready', false)
    );

    $this->from(route('commercial.quotations.index'))
        ->post(route('commercial.documents.convert', $quotation))
        ->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHasErrors(['start_date', 'billing_next_due_date', 'payment_method_id']);

    [$warehouse, $payment] = withTenant(fn () => [
        Warehouse::query()->where('active', true)->first(),
        PaymentMethod::query()->where('active', true)->first() ?? PaymentMethod::query()->first(),
    ]);

    $this->post(route('commercial.documents.convert', $quotation), [
        'warehouse_id' => $warehouse->id,
        'payment_method_id' => $payment->id,
        'payment_terms' => 'cash',
        'start_date' => now()->toDateString(),
        'billing_next_due_date' => now()->addDays(30)->toDateString(),
        'billing_frequency' => '1 month',
        'billing_repeat_mode' => 'forever',
        'invoice_generate_days_before' => 5,
        'generate_first_invoice' => false,
    ])
        ->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHas('success');

    withTenant(function () use ($quotation, $warehouse) {
        $fresh = $quotation->fresh(['children.items']);

        expect($fresh->status->value ?? $fresh->status)->toBe(CommercialDocumentStatus::Completed->value)
            ->and($fresh->children)->toHaveCount(2);

        $sale = $fresh->children->firstWhere('type', CommercialDocumentType::Sale);
        $rental = $fresh->children->firstWhere('type', CommercialDocumentType::Rental);

        expect($sale)->not->toBeNull()
            ->and($rental)->not->toBeNull()
            ->and($sale->items)->toHaveCount(1)
            ->and($rental->items)->toHaveCount(1)
            ->and((float) $sale->items->first()->quantity)->toBe(2.0)
            ->and((float) $rental->items->first()->quantity)->toBe(1.0)
            ->and($rental->metadata['billing_next_due_date'] ?? null)->not->toBeNull()
            ->and($sale->warehouse_id)->toBe($warehouse->id);
    });
});

test('quotation convert is blocked after completion', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50, 'commercial_intent' => 'sale'],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    $quotation = withTenant(fn () => CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->whereNotIn('id', $this->existingDocumentIds)->latest('created_at')
        ->first());

    [$warehouse, $payment] = withTenant(fn () => [
        Warehouse::query()->where('active', true)->first(),
        PaymentMethod::query()->where('active', true)->first() ?? PaymentMethod::query()->first(),
    ]);

    $this->post(route('commercial.documents.convert', $quotation), [
        'warehouse_id' => $warehouse->id,
        'payment_method_id' => $payment->id,
        'payment_terms' => 'cash',
    ])->assertRedirect();

    $this->from(route('commercial.quotations.index'))
        ->post(route('commercial.documents.convert', $quotation))
        ->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHasErrors('convert');
});

test('quotation index returns money totals for the filtered list', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        return [
            Partner::query()->where('is_client', true)->first(),
            Product::query()->where('is_service', false)->first(),
        ];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    $this->get(route('commercial.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Quotations/Index')
            ->where('valueSummary.count', fn ($count) => $count >= 1)
            ->where('valueSummary.count_label', 'orçamentos')
            ->where('valueSummary.columns.total.value', fn ($total) => $total >= 200)
            ->has('valueSummary.columns.subtotal')
            ->has('valueSummary.columns.discount')
        );

    $this->get(route('commercial.quotations.index', ['search' => 'zzz-inexistente-xyz']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('valueSummary.count', 0));
});
