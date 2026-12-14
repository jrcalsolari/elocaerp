<?php

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Support\Status\BaseState;
use App\Support\Status\Modules\CommercialDocumentBackedStatusModule;
use App\Support\Status\StatusModuleRegistry;

test('todo módulo de situação do sistema tem definição no registry', function () {
    $registry = app(StatusModuleRegistry::class);

    foreach (EntityType::cases() as $entityType) {
        expect($registry->has($entityType))->toBeTrue("Sem módulo para {$entityType->value}");
    }
});

test('cada módulo tem estados base únicos, um inicial e transições para bases existentes', function () {
    foreach (app(StatusModuleRegistry::class)->all() as $type => $module) {
        $keys = array_map(fn (BaseState $base) => $base->key, $module->baseStates());

        expect($keys)->not->toBeEmpty()
            ->and(array_unique($keys))->toHaveCount(count($keys), "Base duplicada em {$type}");

        $initials = array_filter($module->baseStates(), fn (BaseState $base) => $base->isInitial);
        expect($initials)->toHaveCount(1, "{$type} precisa de exatamente um estado inicial");

        foreach ($module->baseStates() as $base) {
            foreach ($base->transitionsTo ?? [] as $target) {
                expect(in_array($target, $keys, true))->toBeTrue("{$type}.{$base->key} aponta para base inexistente {$target}");
            }
        }
    }
});

test('todo tipo de documento comercial cai em exatamente um módulo baseado em commercial_documents', function () {
    $modules = collect(app(StatusModuleRegistry::class)->all())
        ->filter(fn ($module) => $module instanceof CommercialDocumentBackedStatusModule);

    foreach (CommercialDocumentType::cases() as $type) {
        $owners = $modules->filter(fn (CommercialDocumentBackedStatusModule $module) => in_array($type->value, $module->documentTypes(), true));

        expect($owners)->toHaveCount(1, "Tipo {$type->value} sem dono único");
    }
});

test('comportamento travado pela base não pode ser desligado pela situação', function () {
    $sale = app(StatusModuleRegistry::class)->for(EntityType::Sale);
    $blocksEditing = $sale->behavior('blocks_editing');

    expect($blocksEditing->resolve($sale->baseState('cancelled'), false))->toBeTrue()
        ->and($blocksEditing->resolve($sale->baseState('draft'), true))->toBeTrue()
        ->and($blocksEditing->resolve($sale->baseState('draft'), null))->toBeFalse();
});

test('transições do motor respeitam as regras antigas da locação', function () {
    $rental = app(StatusModuleRegistry::class)->for(EntityType::Rental);

    expect($rental->allowsBaseTransition('draft', 'approved'))->toBeTrue()
        ->and($rental->allowsBaseTransition('draft', 'active'))->toBeFalse()
        ->and($rental->allowsBaseTransition('completed', 'draft'))->toBeFalse()
        ->and($rental->baseState('active')->isSystemOnly())->toBeTrue();
});
