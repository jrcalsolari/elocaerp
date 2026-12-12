<?php

use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldExpense;
use App\Models\FieldTechnician;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Services\Field\FieldExpenseAllocationResolver;
use App\Services\Field\FieldExpenseService;
use App\Services\Field\FieldVisitService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('rateio igual divide valor entre O.S. do mesmo dia e endereço', function () {
    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Técnico Despesa',
            'name' => 'Técnico Despesa',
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
            'street' => 'Rua Rateio',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);

        $osA = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-EXP-A',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $osB = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-EXP-B',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        $visitService = app(FieldVisitService::class);
        $scheduled = now()->startOfHour();

        $visitA = $visitService->create($osA, [
            'responsible_technician_id' => $technician->id,
            'partner_address_id' => $address->id,
            'scheduled_at' => $scheduled,
        ]);
        $visitB = $visitService->create($osB, [
            'responsible_technician_id' => $technician->id,
            'partner_address_id' => $address->id,
            'scheduled_at' => $scheduled->copy()->addHour(),
        ]);

        $resolver = app(FieldExpenseAllocationResolver::class);
        $candidates = $resolver->candidatesForVisit($visitA, $technician->id);

        expect($candidates)->toHaveCount(2);
        $split = $resolver->equalSplit(100.0, $candidates);
        expect(collect($split)->sum('amount'))->toBe(100.0);

        $expense = app(FieldExpenseService::class)->create([
            'field_technician_id' => $technician->id,
            'field_visit_id' => $visitA->id,
            'amount' => 100,
            'description' => 'Pedágio',
            'status' => 'draft',
        ], $split);

        expect($expense->allocations)->toHaveCount(2);
        expect(FieldExpense::query()->find($expense->id)?->allocations)->toHaveCount(2);
    });
});

test('FieldExpenseService rejeita rateio que não fecha com o valor', function () {
    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Técnico Despesa 2',
            'name' => 'Técnico Despesa 2',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);
        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => true,
        ]);
        $branch = Branch::query()->where('active', true)->firstOrFail();
        $os = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-EXP-C',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $visit = app(FieldVisitService::class)->create($os, [
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ]);

        $resolver = app(FieldExpenseAllocationResolver::class);
        $candidates = $resolver->candidatesForVisit($visit, $technician->id);
        $split = $resolver->equalSplit(50.0, $candidates);
        $split[0]['amount'] = 10;

        expect(fn () => app(FieldExpenseService::class)->create([
            'field_technician_id' => $technician->id,
            'field_visit_id' => $visit->id,
            'amount' => 50,
            'status' => 'draft',
        ], $split))->toThrow(ValidationException::class);
    });
});
