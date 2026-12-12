<?php

use App\Models\Branch;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\TemporaryPasswordNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    config(['tenancy.database.prefix' => 'plt011w']);
    $this->seed(DatabaseSeeder::class);
    Notification::fake();
});

test('criar usuario envia senha provisoria sem campo password', function () {
    actingAsTenantUser();

    $branch = Branch::query()->where('active', true)->first();
    $warehouse = Warehouse::query()->where('branch_id', $branch->id)->first();

    $response = $this->post(route('settings.users.store'), [
        'name' => 'Novo Operador',
        'email' => 'novo.operador@test.com',
        'role' => 'operator',
        'location_access' => 'restricted',
        'branch_ids' => [(string) $branch->id],
        'warehouse_ids' => [(string) $warehouse->id],
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'novo.operador@test.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->must_change_password)->toBeTrue();

    Notification::assertSentTo($user, TemporaryPasswordNotification::class);

    $member = TenantMember::query()->find($user->id);
    expect($member->location_access)->toBe('restricted')
        ->and($member->branches()->count())->toBe(1)
        ->and($member->warehouses()->count())->toBe(1);
});

test('operador exige filial e deposito na criacao', function () {
    actingAsTenantUser();

    $response = $this->post(route('settings.users.store'), [
        'name' => 'Sem Acesso',
        'email' => 'sem.acesso@test.com',
        'role' => 'operator',
        'location_access' => 'restricted',
        'branch_ids' => [],
        'warehouse_ids' => [],
    ]);

    $response->assertSessionHasErrors('branch_ids');
});
