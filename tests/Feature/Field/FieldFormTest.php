<?php

use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldFormTemplate;
use App\Models\FieldVisit;
use App\Services\Field\FieldFormService;
use App\Services\Field\FieldVisitService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('FieldFormService valida respostas contra schema', function () {
    withTenant(function () {
        $template = FieldFormTemplate::query()->create([
            'name' => 'Checklist',
            'schema' => [
                ['key' => 'ok', 'type' => 'boolean', 'required' => true],
            ],
        ]);

        $branch = Branch::query()->where('active', true)->firstOrFail();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-FORM-001',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        $visit = app(FieldVisitService::class)->create($document, []);
        expect($visit)->toBeInstanceOf(FieldVisit::class);

        $service = app(FieldFormService::class);

        expect(fn () => $service->submit($visit, $template, 'complete', []))
            ->toThrow(ValidationException::class);

        $submission = $service->submit($visit, $template, 'complete', ['ok' => true]);
        expect($submission->answers)->toBe(['ok' => true]);
    });
});
