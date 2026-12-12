<?php

use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobilePolicy;
use App\Support\Field\FieldMobileSettings;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('painel Field módulos persiste mobile settings', function () {
    $user = actingAsTenantUser();

    $response = $this->put(route('field.settings.modules.update'), [
        'modules' => [
            'routing' => false,
            'sla' => true,
        ],
        'check_in_radius_m' => 275,
        'enforce_completion_checklist' => false,
        'allow_reorder_agenda' => true,
        'allow_out_of_order_start' => false,
        'allow_photo_gallery' => false,
    ]);

    $response->assertRedirect();

    withTenant(function () {
        $settings = app(TenantSettingService::class);
        expect((int) $settings->get(FieldMobileSettings::KEY_CHECK_IN_RADIUS_M))->toBe(275);
        expect((bool) $settings->get(FieldMobileSettings::KEY_ENFORCE_COMPLETION))->toBeFalse();
        expect((bool) $settings->get(FieldMobileSettings::KEY_ALLOW_REORDER_AGENDA))->toBeTrue();
        expect((bool) $settings->get(FieldMobileSettings::KEY_ALLOW_OUT_OF_ORDER_START))->toBeFalse();
        expect((bool) $settings->get(FieldMobileSettings::KEY_ALLOW_PHOTO_GALLERY))->toBeFalse();
    });

    $this->get(route('field.settings.modules'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Field/Settings/Modules')
            ->where('mobileSettings.check_in_radius_m', 275)
            ->where('mobileSettings.allow_photo_gallery', false));
});

test('painel Field celular persiste política do tenant e devolve no GET', function () {
    actingAsTenantUser();

    $policy = array_replace_recursive(FieldMobilePolicy::defaults(), [
        'allow_create_service_order' => true,
        'require_location_on_visit' => true,
        'agenda_browse_days' => 14,
        'auto_geofence_checkin' => true,
        'photo_watermark' => [
            'address' => false,
            'coordinates' => true,
            'order_identifier' => true,
        ],
        'check_in_radius_meters' => 999,
    ]);

    $this->put(route('field.settings.cellphone.tenant'), [
        'tenant_policy' => $policy,
    ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');

    withTenant(function () {
        $stored = app(TenantSettingService::class)->get(FieldMobilePolicy::SETTING_KEY);
        expect($stored['allow_create_service_order'])->toBeTrue();
        expect($stored['require_location_on_visit'])->toBeTrue();
        expect($stored['agenda_browse_days'])->toBe(14);
        expect($stored['auto_geofence_checkin'])->toBeTrue();
        expect($stored['photo_watermark']['address'])->toBeFalse();
        expect($stored)->not->toHaveKey('check_in_radius_meters');
    });

    $this->get(route('field.settings.cellphone'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Field/Settings/Cellphone')
            ->where('tenant_policy.allow_create_service_order', true)
            ->where('tenant_policy.require_location_on_visit', true)
            ->where('tenant_policy.agenda_browse_days', 14)
            ->where('tenant_policy.auto_geofence_checkin', true)
            ->where('tenant_policy.photo_watermark.address', false)
            ->missing('tenant_policy.check_in_radius_meters'));
});

test('painel Field satisfação persiste e devolve no GET', function () {
    actingAsTenantUser();

    $this->put(route('field.settings.satisfaction.update'), [
        'enabled' => false,
        'auto_email_on_visit_completed' => false,
        'auto_email_visit_report' => true,
    ])->assertRedirect();

    $this->get(route('field.settings.satisfaction'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Field/Settings/Satisfaction')
            ->where('settings.enabled', false)
            ->where('settings.auto_email_on_visit_completed', false)
            ->where('settings.auto_email_visit_report', true));
});
