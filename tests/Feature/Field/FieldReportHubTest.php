<?php

use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldActivityType;
use App\Models\FieldFormSubmission;
use App\Models\FieldFormTemplate;
use App\Models\FieldPending;
use App\Models\FieldTechnician;
use App\Models\FieldVisitStatusEvent;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Reports\ReportCatalog;
use App\Reports\ReportRunner;
use App\Reports\Support\ReportFilters;
use App\Services\Field\FieldExpenseService;
use App\Services\Field\FieldVisitService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('hub campo executa relatórios com colunas default', function () {
    withTenant(function () {
        seedFieldReportFixtures();

        $runner = app(ReportRunner::class);
        $filters = [
            'date_from' => '2020-01-01',
            'date_to' => '2030-12-31',
            'per_page' => 100,
        ];

        foreach (['campo.visitas', 'campo.pendencias', 'campo.despesas', 'campo.formularios', 'campo.situacao_tempo'] as $reportId) {
            ReportFilters::applyDefaults(ReportCatalog::findOrFail($reportId), $filters);
            $result = $runner->run($reportId, $filters);

            expect($result->columns)->not->toBeEmpty()
                ->and($result->totals)->toHaveKey('count');
        }
    });
});

test('alias os.visitas_campo resolve para campo.visitas', function () {
    $definition = ReportCatalog::find('os.visitas_campo');

    expect($definition)->not->toBeNull()
        ->and($definition->id)->toBe('campo.visitas');
});

function seedFieldReportFixtures(): void
{
    $partner = Partner::query()->create([
        'legal_name' => 'Técnico Relatório',
        'name' => 'Técnico Relatório',
        'type' => 'pf',
        'is_employee' => true,
        'status' => 'active',
    ]);
    $technician = FieldTechnician::query()->create([
        'partner_id' => $partner->id,
        'license_active' => true,
    ]);
    $branch = Branch::query()->where('active', true)->firstOrFail();
    $client = Partner::query()->where('is_client', true)->firstOrFail();
    $address = PartnerAddress::query()->create([
        'partner_id' => $client->id,
        'type' => 'primary',
        'street' => 'Rua Relatório',
        'city' => 'Campinas',
        'state' => 'SP',
    ]);
    $activity = FieldActivityType::query()->first()
        ?? FieldActivityType::query()->create(['name' => 'Manutenção', 'color' => '#336699']);

    $os = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::ServiceOrder,
        'status' => 'open',
        'number' => 'OS-REL-1',
        'branch_id' => $branch->id,
        'issue_date' => now()->toDateString(),
        'field_activity_type_id' => $activity->id,
        'partner_address_id' => $address->id,
    ]);

    $visit = app(FieldVisitService::class)->create($os, [
        'responsible_technician_id' => $technician->id,
        'partner_address_id' => $address->id,
        'field_activity_type_id' => $activity->id,
        'scheduled_at' => now()->addDay(),
    ]);

    FieldPending::query()->create([
        'commercial_document_id' => $os->id,
        'field_visit_id' => $visit->id,
        'title' => 'Peça pendente',
        'status' => 'open',
        'due_at' => now()->addDays(3),
    ]);

    app(FieldExpenseService::class)->create([
        'field_visit_id' => $visit->id,
        'field_technician_id' => $technician->id,
        'amount' => 45.50,
        'description' => 'Estacionamento',
        'status' => 'approved',
    ], [
        [
            'commercial_document_id' => $os->id,
            'field_visit_id' => $visit->id,
            'amount' => 45.50,
            'share_percent' => 100,
        ],
    ]);

    $template = FieldFormTemplate::query()->create([
        'name' => 'Checklist teste',
        'schema' => ['questions' => []],
    ]);

    FieldFormSubmission::query()->create([
        'field_form_template_id' => $template->id,
        'field_visit_id' => $visit->id,
        'context' => 'complete',
        'answers' => ['ok' => 'sim'],
    ]);

    FieldVisitStatusEvent::query()->create([
        'field_visit_id' => $visit->id,
        'from_status' => 'scheduled',
        'to_status' => 'en_route',
    ]);
}
