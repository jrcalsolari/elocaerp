<?php

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Support\Form\FormRequiredFieldCatalog;
use App\Support\Partner\PartnerRoleFieldSchema;

test('cliente e fornecedor restringem create às abas essenciais', function () {
    expect(PartnerRoleFieldSchema::createTabs(PartnerRoleKind::Client))
        ->toBe(['dados', 'contatos', 'enderecos'])
        ->and(PartnerRoleFieldSchema::createTabs(PartnerRoleKind::Supplier))
        ->toBe(['dados', 'contatos', 'enderecos']);
});

test('lead não ganha createTabs e permanece sem fiscal foto anexos e financeiro', function () {
    $schema = PartnerRoleFieldSchema::for(PartnerRoleKind::Lead);

    expect($schema['createTabs'])->toBeNull()
        ->and($schema['tabs'])->toBe(['dados', 'contatos', 'enderecos', 'observacoes', 'extras'])
        ->and($schema['tabs'])->not->toContain('fiscal')
        ->and($schema['tabs'])->not->toContain('foto')
        ->and($schema['tabs'])->not->toContain('anexos')
        ->and($schema['tabs'])->not->toContain('financeiro')
        ->and($schema['required'])->toBe(['legal_name']);
});

test('edit de cliente preserva abas avançadas e relacionadas', function () {
    $tabs = PartnerRoleFieldSchema::for(PartnerRoleKind::Client)['tabs'];

    expect($tabs)->toContain('financeiro')
        ->and($tabs)->toContain('fiscal')
        ->and($tabs)->toContain('foto')
        ->and($tabs)->toContain('anexos')
        ->and($tabs)->toContain('observacoes')
        ->and($tabs)->toContain('locacoes');
});

test('catálogo de obrigatórios usa rótulo humano para ICMS', function () {
    $field = collect((new FormRequiredFieldCatalog)->fieldsFor(
        EntityType::Partner,
        FormRequiredScope::Clients,
    ))->firstWhere('key', 'icms_taxpayer_type');

    expect($field)->not->toBeNull()
        ->and($field['label'])->toBe('Contribuinte de ICMS')
        ->and($field['group'])->toBe('dados');
});
