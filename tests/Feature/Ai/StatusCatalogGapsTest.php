<?php

use App\Ai\Catalog\Entities\EntitySpecCatalog;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Entity\ProposeListFilterTool;
use App\Enums\EntityType;
use App\Http\Requests\Field\UpdateFieldExpenseRequest;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\StatusDefinition;
use App\Reports\ReportCatalog;
use App\Reports\Support\ReportDisplayFormatter;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Fiscal\BillingDashboard;
use App\Services\Operation\ServiceOrderDashboard;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Tools\Request;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('relatórios de boletos e de despesas mostram a situação com o nome cadastrado em Status', function (string $reportId, EntityType $entity, string $key) {
    StatusDefinition::query()->updateOrCreate(['entity_type' => $entity->value, 'key' => $key], ['label' => 'Rótulo do tenant']);

    $rows = app(ReportDisplayFormatter::class)->localizeRows(ReportCatalog::findOrFail($reportId), [['status' => $key]]);

    expect($rows[0]['status'])->toBe('Rótulo do tenant');
})->with([
    ['financeiro.boletos', EntityType::BankSlip, 'remitted'],
    ['campo.despesas', EntityType::FieldExpense, 'submitted'],
]);

test('filtro proposto no faturamento aceita os campos calculados da tela', function () {
    $spec = app(EntitySpecCatalog::class)->get('billing-cycles');
    $tool = new ProposeListFilterTool($spec, AiAssistantContext::fromArray(['route' => $spec->route]));

    $accepted = json_decode((string) $tool->handle(new Request(['tql' => 'has_title = false AND amount > 100'])), true);
    $rejected = json_decode((string) $tool->handle(new Request(['tql' => 'campo_inexistente = 1'])), true);

    expect($accepted['ui_actions'][0]['tql'] ?? null)->toBe('has_title = false AND amount > 100')
        ->and($rejected)->toHaveKey('error');
});

test('bootstrap do app de campo envia os nomes de situação de despesa do catálogo', function () {
    StatusDefinition::query()->updateOrCreate(['entity_type' => EntityType::FieldExpense->value, 'key' => 'approved'], ['label' => 'Reembolsável']);

    $this->getJson(route('api.field.mobile.bootstrap'))
        ->assertOk()
        ->assertJsonPath('status_catalogs.field_expense.approved', 'Reembolsável');
});

test('despesa de campo só aceita situação existente no catálogo de Status', function () {
    $statusRules = (new UpdateFieldExpenseRequest)->rules()['status'];

    expect(Validator::make(['status' => 'approved'], ['status' => $statusRules])->passes())->toBeTrue()
        ->and(Validator::make(['status' => 'aprovadissima'], ['status' => $statusRules])->passes())->toBeFalse();
});

test('painéis de O.S. e de faturamento mostram a situação com o nome cadastrado em Status', function () {
    $order = CommercialDocument::query()->create(['type' => 'service_order', 'status' => 'open', 'number' => 'OS-CAT-1', 'subtotal' => 10, 'total' => 10]);
    BillingCycle::query()->create(['commercial_document_id' => $order->id, 'cycle_number' => 1, 'period_start' => now()->toDateString(), 'period_end' => now()->addMonth()->toDateString(), 'due_date' => now()->toDateString(), 'amount' => 10, 'status' => 'pending']);
    StatusDefinition::query()->updateOrCreate(['entity_type' => EntityType::ServiceOrder->value, 'key' => 'open'], ['label' => 'Na fila da oficina']);
    StatusDefinition::query()->updateOrCreate(['entity_type' => EntityType::BillingCycle->value, 'key' => 'pending'], ['label' => 'A faturar']);

    expect(app(ServiceOrderDashboard::class)->overview()['charts'][0]['categories'])->toContain('Na fila da oficina')
        ->and(app(BillingDashboard::class)->overview()['charts'][0]['categories'])->toContain('A faturar');
});

test('nome da situação da locação vem do catálogo de Status', function () {
    StatusDefinition::query()->updateOrCreate(['entity_type' => EntityType::Rental->value, 'key' => 'active'], ['label' => 'Em campo']);

    expect(RentalStateMachine::statusLabel('active'))->toBe('Em campo')
        ->and(RentalStateMachine::statusLabel('chave_sem_cadastro'))->toBe('chave sem cadastro');
});
