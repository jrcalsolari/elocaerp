<?php

use App\Enums\FinancialTitleType;
use App\Models\FinancialTitle;
use App\Models\User;
use App\Support\Authorization\FinancialTitlePermissions;
use App\Support\Authorization\PermissionChecker;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Gate;

uses()->group('authorization');

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

/**
 * @param  list<string>  $permissions
 */
function actingAsFinancialUser(array $permissions): User
{
    $user = User::query()->where('email', 'operador@gestaohub.test')->firstOrFail();

    actingAsTenantUser($user);

    $user->syncRoles([]);
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions($permissions);

    return $user;
}

it('perfil só de contas a pagar não acessa contas a receber', function () {
    actingAsFinancialUser(['financial.payables.view']);

    $this->get(route('financial.titles.payable'))->assertOk();
    $this->get(route('financial.titles.receivable'))->assertForbidden();
});

it('policy recorta título pela direção', function () {
    $user = actingAsFinancialUser(['financial.receivables.view', 'financial.receivables.update']);

    $receivable = new FinancialTitle(['type' => FinancialTitleType::Receivable->value]);
    $payable = new FinancialTitle(['type' => FinancialTitleType::Payable->value]);

    $gate = Gate::forUser($user);

    expect($gate->allows('view', $receivable))->toBeTrue()
        ->and($gate->allows('update', $receivable))->toBeTrue()
        ->and($gate->allows('view', $payable))->toBeFalse()
        ->and($gate->allows('update', $payable))->toBeFalse()
        ->and(FinancialTitlePermissions::allowedTypes($user))->toBe([FinancialTitleType::Receivable]);
});

it('permissão antiga de títulos continua valendo para pagar e receber', function () {
    $user = actingAsFinancialUser(['financial.titles.view']);

    expect(FinancialTitlePermissions::allowedTypes($user))->toHaveCount(2)
        ->and(PermissionChecker::permissionsForUser($user))
        ->toContain('financial.receivables.view', 'financial.payables.view');

    $this->get(route('financial.titles.receivable'))->assertOk();
    $this->get(route('financial.titles.payable'))->assertOk();
});

it('permissão por direção libera checagens genéricas de títulos', function () {
    $user = actingAsFinancialUser(['financial.payables.view']);

    expect(PermissionChecker::userCan($user, 'financial.titles.view'))->toBeTrue()
        ->and(PermissionChecker::permissionsForUser($user))->toContain('financial.titles.view');
});

it('bloqueia criar título na direção sem permissão', function () {
    actingAsFinancialUser(['financial.payables.view', 'financial.payables.create']);

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'description' => 'Não pode',
        'amount' => 10,
        'due_date' => now()->toDateString(),
    ])->assertForbidden();
});
