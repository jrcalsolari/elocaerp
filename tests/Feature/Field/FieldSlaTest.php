<?php

use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use App\Models\SlaPolicy;
use App\Services\Field\FieldSlaService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('FieldSlaService calcula prazos a partir da política', function () {
    withTenant(function () {
        $policy = SlaPolicy::query()->create([
            'name' => 'Field test',
            'targets' => SlaPolicy::defaultTargets(),
            'field_targets' => SlaPolicy::defaultFieldTargets(),
        ]);

        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-SLA-1',
            'branch_id' => $branch->id,
            'priority' => 'medium',
            'issue_date' => now()->toDateString(),
            'sla_policy_id' => $policy->id,
        ]);

        $visit = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => 'scheduled',
            'scheduled_at' => now(),
        ]);

        app(FieldSlaService::class)->applyToVisit($visit, $document);
        $visit->refresh();

        expect($visit->sla_dispatch_due_at)->not->toBeNull();
        expect($visit->sla_on_site_due_at)->not->toBeNull();
    });
});

test('FieldSlaService respeita hora útil da filial quando configurado', function () {
    withTenant(function () {
        Carbon::setTestNow(Carbon::parse('2026-10-24 10:00:00', 'America/Sao_Paulo'));

        $policy = SlaPolicy::query()->create([
            'name' => 'Field business hours',
            'targets' => SlaPolicy::defaultTargets(),
            'field_targets' => SlaPolicy::defaultFieldTargets(),
            'use_business_hours' => true,
        ]);

        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-SLA-BH',
            'branch_id' => $branch->id,
            'priority' => 'medium',
            'issue_date' => now()->toDateString(),
            'sla_policy_id' => $policy->id,
        ]);

        $visit = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => 'scheduled',
            'scheduled_at' => now(),
        ]);

        app(FieldSlaService::class)->applyToVisit($visit, $document);
        $visit->refresh();

        $calendarEnd = now()->copy()->addMinutes(60);
        expect($visit->sla_dispatch_due_at->greaterThan($calendarEnd))->toBeTrue();

        Carbon::setTestNow();
    });
});
