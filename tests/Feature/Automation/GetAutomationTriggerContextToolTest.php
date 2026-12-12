<?php

declare(strict_types=1);

use App\Ai\Tools\Automation\GetAutomationTriggerContextTool;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

it('serializa tipo do documento comercial como string para o modelo', function () {
    $sale = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Sale,
        'status' => 'approved',
        'number' => 'VEN-CTX-'.uniqid(),
        'issue_date' => now()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $tool = new GetAutomationTriggerContextTool($sale, null, null);
    $json = (string) $tool->handle(new Request([]));
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

    expect($data['commercial_document']['type'])->toBe('sale')
        ->and($data['commercial_document']['number'])->toBe($sale->number);
});
