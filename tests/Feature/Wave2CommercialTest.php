<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\PartnerType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentParty;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SalesChannel;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('onda 2: usuário autenticado pode listar orçamentos', function () {
    actingAsTenantUser();

    $response = $this->get(route('commercial.quotations.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Commercial/Quotations/Index'));
});

test('onda 2: usuário autenticado pode listar locações', function () {
    actingAsTenantUser();

    $response = $this->get(route('commercial.rentals.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Commercial/Rentals/Index'));
});

test('onda 2: rota legada de documentos redireciona para locações', function () {
    actingAsTenantUser();

    $this->get(route('commercial.documents.index'))
        ->assertRedirect(route('commercial.rentals.index'));
});

test('onda 2: usuário autenticado pode acessar disponibilidade', function () {
    actingAsTenantUser();

    $response = $this->get(route('availability.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Commercial/Availability/Index')
        ->where('view', 'list')
        ->has('matrix.dates')
        ->has('matrix.rows')
        ->has('matrix.summary')
    );
});

test('onda 2: usuário autenticado pode listar tabelas de preço', function () {
    actingAsTenantUser();

    $response = $this->get(route('commercial.price-tables.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Commercial/PriceTables/Index'));
});

test('onda 2: usuário autenticado pode abrir wizard de locação', function () {
    actingAsTenantUser();

    $response = $this->get(route('commercial.rentals.create'));

    $response->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'rental',
            'recordId' => null,
            'data' => [],
        ]);
});

test('onda 2: usuário autenticado pode criar orçamento', function () {
    actingAsTenantUser();

    $response = $this->get(route('commercial.quotations.create'));

    $response->assertRedirect(route('commercial.quotations.index'))
        ->assertSessionHas('workspace_modal', [
            'type' => 'quotation',
            'recordId' => null,
            'data' => [],
        ]);

    $this->get(route('commercial.quotations.index', ['_modal' => 'quotation']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Quotations/Index')
            ->has('documentFormProps.representatives')
            ->has('documentFormProps.salesChannels')
        );
});

test('onda 2: orçamento persiste vendedor como parceiro representante', function () {
    actingAsTenantUser();

    [$client, $representative, $product, $other] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();
        $other = Partner::query()
            ->where('is_representative', false)
            ->first() ?? Partner::query()->create([
                'type' => PartnerType::Pf,
                'name' => 'Cliente sem papel de representante',
                'status' => 'active',
                'is_client' => true,
            ]);

        $representative = Partner::query()->create([
            'type' => PartnerType::Pf,
            'name' => 'Vendedor Teste',
            'status' => 'active',
            'is_representative' => true,
        ]);

        return [$client, $representative, $product, $other];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'salesperson_id' => $other->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100],
        ],
    ])->assertSessionHasErrors('salesperson_id');

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'salesperson_id' => $representative->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    withTenant(function () use ($representative) {
        expect(
            CommercialDocumentParty::query()
                ->where('role', 'salesperson')
                ->where('partner_id', $representative->id)
                ->exists()
        )->toBeTrue();

        expect(
            CommercialDocument::query()->whereNotNull('number')->exists()
        )->toBeTrue();
    });
});

test('onda 2: usuário autenticado pode editar locação em rascunho', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();

        return [$client, $product];
    });

    $this->post(route('commercial.rentals.store'), [
        'partner_id' => $client->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(7)->toDateString(),
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 250],
        ],
    ])->assertRedirect(route('commercial.rentals.index'));

    $rental = withTenant(fn () => CommercialDocument::query()
        ->where('type', 'rental')
        ->where('status', CommercialDocumentStatus::Draft->value)
        ->latest('id')
        ->first());

    expect($rental)->not->toBeNull();

    $this->put(route('commercial.rentals.update', $rental), [
        'partner_id' => $client->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(14)->toDateString(),
        'notes' => 'Locação revisada',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 250],
        ],
    ])->assertRedirect(route('commercial.rentals.index'));

    withTenant(function () use ($rental) {
        $fresh = $rental->fresh(['items']);
        expect($fresh->notes)->toBe('Locação revisada');
        expect((float) $fresh->items->first()->quantity)->toBe(2.0);
    });
});

test('onda 2: usuário autenticado pode aprovar locação pendente', function () {
    actingAsTenantUser();

    [$client, $product] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();

        return [$client, $product];
    });

    $this->post(route('commercial.rentals.store'), [
        'partner_id' => $client->id,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addDays(7)->toDateString(),
        'requires_approval' => true,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 250],
        ],
    ])->assertRedirect(route('commercial.rentals.index'));

    $rental = withTenant(fn () => CommercialDocument::query()
        ->where('type', 'rental')
        ->where('status', CommercialDocumentStatus::Pending->value)
        ->latest('id')
        ->first());

    expect($rental)->not->toBeNull();

    $this->from(route('commercial.rentals.index'))
        ->post(route('commercial.rentals.transition', $rental), [
            'status' => 'approved',
        ])
        ->assertRedirect(route('commercial.rentals.index'))
        ->assertSessionHas('success');

    withTenant(function () use ($rental) {
        expect($rental->fresh()->status)->toBe(CommercialDocumentStatus::Approved->value);
    });
});

test('onda 2: orçamento persiste canal de venda cadastrado', function () {
    actingAsTenantUser();

    [$client, $product, $channel] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();
        $channel = SalesChannel::query()->first()
            ?? SalesChannel::query()->create(['name' => 'WhatsApp Teste', 'active' => true]);

        return [$client, $product, $channel];
    });

    $this->post(route('commercial.quotations.store'), [
        'partner_id' => $client->id,
        'sales_channel_id' => $channel->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100],
        ],
    ])->assertRedirect(route('commercial.quotations.index'));

    withTenant(function () use ($channel) {
        expect(
            CommercialDocument::query()
                ->where('sales_channel_id', $channel->id)
                ->exists()
        )->toBeTrue();
    });
});

test('onda 2: locação rápida persiste faturamento e gera ciclo de cobrança', function () {
    actingAsTenantUser();

    [$client, $product, $paymentMethod] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();
        $paymentMethod = PaymentMethod::query()->where('active', true)->first();

        return [$client, $product, $paymentMethod];
    });

    $nextDue = now()->addDays(30)->toDateString();

    $this->post(route('commercial.rentals.store'), [
        'partner_id' => $client->id,
        'issue_date' => now()->toDateString(),
        'start_date' => now()->toDateString(),
        'initial_status' => 'draft',
        'operation_type' => 'rental',
        'billing_next_due_date' => $nextDue,
        'invoice_generate_days_before' => 5,
        'billing_frequency' => '1 month',
        'billing_repeat_mode' => 'forever',
        'payment_method_id' => $paymentMethod->id,
        'billing_email_mode' => 'none',
        'generate_first_invoice' => false,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 500, 'description' => 'Betoneira'],
        ],
    ])->assertRedirect(route('commercial.rentals.index'));

    withTenant(function () use ($nextDue) {
        $rental = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental->value)
            ->latest('id')
            ->first();

        expect($rental)->not->toBeNull();
        expect($rental->metadata['billing_next_due_date'])->toBe($nextDue);
        expect($rental->metadata['billing_frequency'])->toBe('1 month');
        expect($rental->billingCycles)->toHaveCount(1);
        expect($rental->billingCycles->first()->due_date->toDateString())->toBe($nextDue);
        expect((float) $rental->billingCycles->first()->amount)->toBe(500.0);
    });
});

test('onda 2: locação rápida nasce em rascunho mesmo pedindo status ativo', function () {
    actingAsTenantUser();

    [$client, $product, $existingRentalIds] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->first();
        $product = Product::query()->first();
        $existingRentalIds = CommercialDocument::query()->where('type', CommercialDocumentType::Rental->value)->pluck('id')->all();

        return [$client, $product, $existingRentalIds];
    });

    $this->post(route('commercial.rentals.store'), [
        'partner_id' => $client->id,
        'start_date' => now()->toDateString(),
        'initial_status' => 'active',
        'operation_type' => 'rental',
        'billing_next_due_date' => now()->addMonth()->toDateString(),
        'generate_first_invoice' => false,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100],
        ],
    ])->assertRedirect(route('commercial.rentals.index'));

    withTenant(function () use ($existingRentalIds) {
        $rental = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental->value)
            ->whereNotIn('id', $existingRentalIds)
            ->first();

        expect($rental->status)->toBe(CommercialDocumentStatus::Draft->value);
    });
});
