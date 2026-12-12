<?php

use App\Ai\Tools\Field\QueryFieldVisitsTool;
use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('QueryFieldVisitsTool lista visitas do tenant', function () {
    $payload = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-AI-1',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ]);

        $tool = new QueryFieldVisitsTool;

        return json_decode((string) $tool->handle(new Request([])), true);
    });

    expect($payload['total'])->toBeGreaterThan(0)
        ->and($payload['visits'])->not->toBeEmpty()
        ->and($payload['visits'][0])->toHaveKeys(['id', 'status', 'service_order_number']);
});
