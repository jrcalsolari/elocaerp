<?php

use App\Ai\Capabilities\Audit\AuditCheckRegistry;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\History\RecordTimelineBuilder;
use App\Ai\Capabilities\Probes\Field\OverdueFieldVisitsProbe;
use App\Ai\Capabilities\Probes\Fiscal\RejectedFiscalDocumentsProbe;
use App\Ai\Capabilities\Probes\Operation\UnbilledServiceOrdersProbe;
use App\Ai\Capabilities\Results\RecordReferenceResolver;
use App\Ai\Support\AiAssistantContext;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['ai_capabilities.probe_cache_seconds' => 0]);
});

test('ferramentas do copiloto não enxergam dados de outro tenant', function () {
    $master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();
    $otherId = 'iso-'.strtolower(substr(md5((string) microtime(true)), 0, 6));

    $this->actingAs($master)->post(route('platform.tenants.store'), [
        'id' => $otherId,
        'name' => 'Outra Locadora Ltda',
        'trade_name' => 'Outra',
        'person_type' => 'pj',
        'document' => '11222333000181',
        'phone' => '11988887777',
        'email' => 'contato@outra.test',
        'address' => ['street' => 'Rua B', 'number' => '1', 'neighborhood' => 'Centro', 'city' => 'São Paulo', 'state' => 'SP', 'zip_code' => '01001000', 'ibge_code' => '3550308'],
        'admin_name' => 'Admin Outra',
        'admin_email' => 'admin@outra.test',
        'admin_password' => 'Password123',
    ])->assertRedirect();

    tenancy()->initialize(Tenant::query()->findOrFail($otherId));
    $foreign = CommercialDocument::query()->create(['type' => 'service_order', 'status' => 'completed', 'number' => 'OS-OUTRA', 'total' => 999]);
    $foreignVisit = FieldVisit::query()->create(['commercial_document_id' => $foreign->id, 'sequence' => 1, 'status' => 'scheduled', 'scheduled_at' => now()->subDays(5)]);
    $foreignFiscal = (string) Str::uuid();
    DB::table('fiscal_documents')->insert(['id' => $foreignFiscal, 'uuid' => (string) Str::uuid(), 'type' => 'nfe', 'status' => 'rejected', 'number' => '777', 'total' => 999, 'created_at' => now(), 'updated_at' => now()]);
    tenancy()->end();

    actingAsTenantUser($master);

    $scope = CapabilityScope::fromContext(AiAssistantContext::fromArray(['route' => 'operation.service-orders.index']));
    $probe = app(UnbilledServiceOrdersProbe::class)->run($scope);
    $audit = app(AuditCheckRegistry::class)->run($master, $scope);
    $reference = ['entity_type' => 'commercial_document', 'id' => $foreign->id];

    expect(collect($probe->records)->pluck('id'))->not->toContain($foreign->id)
        ->and(json_encode($audit))->not->toContain($foreign->id)
        ->and(app(RecordReferenceResolver::class)->resolveMany([$reference], $master))->toBe([])
        ->and(app(RecordTimelineBuilder::class)->build('commercial_document', $foreign->id, $master))->toBeNull()
        ->and(collect(app(OverdueFieldVisitsProbe::class)->run(CapabilityScope::fromContext(AiAssistantContext::fromArray(['route' => 'field.visits.index'])))->records)->pluck('id'))->not->toContain($foreignVisit->id)
        ->and(collect(app(RejectedFiscalDocumentsProbe::class)->run(CapabilityScope::fromContext(AiAssistantContext::fromArray(['route' => 'fiscal.documents.index'])))->records)->pluck('id'))->not->toContain($foreignFiscal)
        ->and(app(RecordTimelineBuilder::class)->build('field_visit', $foreignVisit->id, $master))->toBeNull()
        ->and(app(RecordTimelineBuilder::class)->build('fiscal_document', $foreignFiscal, $master))->toBeNull();
});
