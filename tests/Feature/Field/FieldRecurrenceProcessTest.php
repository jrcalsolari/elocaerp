<?php

use App\Models\FieldRecurrence;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('field:process-recurrences gera visita quando recorrência vence', function () {
    withTenant(function () {
        app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'activity_plans', true);

        $partner = Partner::query()->create([
            'legal_name' => 'Rec Partner',
            'name' => 'Rec Partner',
            'type' => 'pj',
            'is_client' => true,
            'status' => 'active',
        ]);

        FieldRecurrence::query()->create([
            'name' => 'Manutenção mensal',
            'partner_id' => $partner->id,
            'rule' => ['interval' => 'monthly'],
            'next_run_on' => now()->toDateString(),
        ]);
    });

    $before = withTenant(fn () => FieldVisit::query()->count());

    $this->artisan('field:process-recurrences', ['--tenants' => ['demo']])->assertSuccessful();

    $after = withTenant(fn () => FieldVisit::query()->count());
    expect($after)->toBeGreaterThan($before);
});

test('importação de PMOC informa uma recorrência no singular', function () {
    actingAsTenantUser();

    app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'activity_plans', true);

    $file = UploadedFile::fake()->createWithContent(
        'pmoc.csv',
        "nome,cliente,tipo,intervalo,proxima\nPlano mensal,,,30,2026-12-01\n",
    );

    $this->post(route('field.pmoc.import.store'), ['file' => $file])
        ->assertRedirect()
        ->assertSessionHas('success', '1 recorrência importada.');

    $recurrence = FieldRecurrence::query()->where('name', 'Plano mensal')->first();

    expect($recurrence)->not->toBeNull()
        ->and($recurrence->rule['interval_days'])->toBe(30)
        ->and($recurrence->next_run_on->toDateString())->toBe('2026-12-01');
});
