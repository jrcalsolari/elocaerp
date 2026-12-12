<?php

use App\Enums\CommercialDocumentType;
use App\Enums\PartnerType;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\SalesChannel;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('listagem de orçamentos serializa vendedor e canal quando existem', function () {
    actingAsTenantUser();

    [$number, $sellerName, $channelName] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->firstOrFail();
        $seller = Partner::query()->create([
            'type' => PartnerType::Pf,
            'name' => 'Vendedor Lista QA',
            'status' => 'active',
            'is_representative' => true,
        ]);
        $channel = SalesChannel::query()->create([
            'name' => 'Canal Lista QA',
            'active' => true,
        ]);

        $quotation = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Quotation,
            'status' => 'draft',
            'number' => 'ORC-COM013-'.uniqid(),
            'issue_date' => now()->toDateString(),
            'sales_channel_id' => $channel->id,
            'subtotal' => 10,
            'total' => 10,
        ]);

        $quotation->attachParty($client->id, 'customer');
        $quotation->attachParty($seller->id, 'salesperson');

        return [$quotation->number, $seller->name, $channel->name];
    });

    $response = $this->get(route('commercial.quotations.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Commercial/Quotations/Index')->has('items.data'));

    $row = collect($response->original->getData()['page']['props']['items']['data'])
        ->first(fn (array $item) => ($item['number'] ?? null) === $number);

    expect($row)->not->toBeNull()
        ->and($row['salesperson']['name'] ?? null)->toBe($sellerName)
        ->and($row['sales_channel']['name'] ?? null)->toBe($channelName);

    $salesperson = collect($row['parties'] ?? [])->first(
        fn (array $party) => ($party['role'] ?? null) === 'salesperson',
    );

    expect($salesperson['partner']['name'] ?? null)->toBe($sellerName);
});

test('listagem de locações serializa vendedor e canal quando existem', function () {
    actingAsTenantUser();

    [$number, $sellerName, $channelName] = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->firstOrFail();
        $seller = Partner::query()->create([
            'type' => PartnerType::Pf,
            'name' => 'Vendedor Locação QA',
            'status' => 'active',
            'is_representative' => true,
        ]);
        $channel = SalesChannel::query()->create([
            'name' => 'Canal Locação QA',
            'active' => true,
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'draft',
            'number' => 'LOC-COM013-'.uniqid(),
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'sales_channel_id' => $channel->id,
            'subtotal' => 20,
            'total' => 20,
        ]);

        $rental->attachParty($client->id, 'customer');
        $rental->attachParty($seller->id, 'salesperson');

        return [$rental->number, $seller->name, $channel->name];
    });

    $response = $this->get(route('commercial.rentals.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Commercial/Rentals/Index')->has('items.data'));

    $row = collect($response->original->getData()['page']['props']['items']['data'])
        ->first(fn (array $item) => ($item['number'] ?? null) === $number);

    expect($row)->not->toBeNull()
        ->and($row['salesperson']['name'] ?? null)->toBe($sellerName)
        ->and($row['sales_channel']['name'] ?? null)->toBe($channelName)
        ->and($row)->toHaveKey('cancel_assessment');
});

test('listagem comercial não inventa vendedor nem canal quando o documento não tem', function () {
    actingAsTenantUser();

    $number = withTenant(function () {
        $client = Partner::query()->where('is_client', true)->firstOrFail();

        $quotation = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Quotation,
            'status' => 'draft',
            'number' => 'ORC-COM013-VAZIO-'.uniqid(),
            'issue_date' => now()->toDateString(),
            'subtotal' => 5,
            'total' => 5,
        ]);

        $quotation->attachParty($client->id, 'customer');

        return $quotation->number;
    });

    $row = collect($this->get(route('commercial.quotations.index'))
        ->original
        ->getData()['page']['props']['items']['data'])
        ->first(fn (array $item) => ($item['number'] ?? null) === $number);

    expect($row)->not->toBeNull()
        ->and($row['salesperson'] ?? null)->toBeNull()
        ->and($row['sales_channel'] ?? null)->toBeNull();

    $salesperson = collect($row['parties'] ?? [])->first(
        fn (array $party) => ($party['role'] ?? null) === 'salesperson',
    );

    expect($salesperson)->toBeNull();
});
