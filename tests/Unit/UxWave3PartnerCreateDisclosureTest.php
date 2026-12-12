<?php

test('create de parceiro filtra abas avançadas e reaproveita requiredFieldMeta', function () {
    $fields = file_get_contents(resource_path('js/config/partnerRoleFields.js'));
    $form = file_get_contents(resource_path('js/Pages/Partners/Partials/PartnerForm.jsx'));
    $create = file_get_contents(resource_path('js/Pages/Partners/Partials/PartnerCreateForm.jsx'));

    expect($fields)->toContain('deferredPartnerCreateTabs')
        ->and($fields)->toContain('schema?.createTabs')
        ->and($fields)->toContain('requiredPartnerTabIds')
        ->and($form)->toContain('mergePartnerTabs(moduleTabs, fieldSchema, relatedTabs, partnerId, requiredFieldMeta)')
        ->and($form)->toContain('label="Contribuinte"')
        ->and($form)->not->toContain('label="Contribuinte ICMS"')
        ->and($create)->toContain('requiredFieldMeta={requiredFieldMeta}');
});

test('lead no frontend permanece enxuto sem createTabs extra', function () {
    $roles = file_get_contents(resource_path('js/config/partnerRoles.js'));

    expect($roles)->toContain("kind: 'leads'")
        ->and($roles)->toContain("tabs: ['dados', 'contatos', 'enderecos', 'observacoes', 'extras']")
        ->and($roles)->not->toContain('fiscal')
        ->and($roles)->not->toContain("'foto'")
        ->and($roles)->not->toContain("'anexos'");
});

test('parceiro usa catalogo locerp de ufs', function () {
    $pages = file_get_contents(app_path('Http/Controllers/Partner/Concerns/InteractsWithPartnerPages.php'));

    expect($pages)->toContain("config('locerp.brazilian_states'")
        ->and(config('locerp.brazilian_states.SP'))->toBe('São Paulo')
        ->and(config('locerp.brazilian_states'))->toHaveCount(27);
});

test('create de parceiro mostra documento e endereco principal na primeira aba', function () {
    $form = file_get_contents(resource_path('js/Pages/Partners/Partials/PartnerForm.jsx'));
    $addressFields = file_get_contents(resource_path('js/Components/Form/AddressFields.jsx'));

    expect($form)->toContain('Endereço principal')
        ->and($form)->toContain('Nenhum endereço alternativo')
        ->and($form)->toContain('const essentialTypeSpan = 2')
        ->and($form)->toContain('const essentialDocumentSpan = isForeign ? 3 : 2')
        ->and($form)->toContain('essentialNameSpan')
        ->and($form)->toContain('hideType')
        ->and($form)->toContain('htmlFor="email" required={req(\'email\')} span={6}')
        ->and($form)->toContain('htmlFor="phone" required={req(\'phone\')} span={showEssentialCreate ? 4 : 2}')
        ->and($form)->toContain('htmlFor="whatsapp" span={2}')
        ->and($form)->toContain('htmlFor="phone_2" span={2}')
        ->and(strpos($form, 'htmlFor="whatsapp"'))->toBeLessThan(strpos($form, 'title="Endereço principal"'))
        ->and($form)->toContain('packFormFieldSpans')
        ->and($form)->toContain('advancedSpans')
        ->and($form)->toContain('formatCep')
        ->and($form)->toContain('defaultOpen={!showEssentialCreate}')
        ->and($form)->not->toContain('Documento, nome e classificação do parceiro.')
        ->and($form)->not->toContain('title="Contato principal"')
        ->and(strpos($form, 'title="Endereço principal"'))->toBeLessThan(strpos($form, "'Classificação, papéis, RG e demais campos.'"))
        ->and($addressFields)->toContain('hideType = false')
        ->and($addressFields)->toContain("from '@/config/brazilianStates'")
        ->and($addressFields)->toContain("from '@/utils/flagAssets'")
        ->and($addressFields)->toContain('DropdownSelect')
        ->and($addressFields)->toContain('FlagIcon')
        ->and($addressFields)->toContain('ufFlagUrl')
        ->and(strpos($addressFields, 'label="UF"'))->toBeLessThan(strpos($addressFields, 'label="Cidade"'));
});

test('whatsapp ddi e uf exibem bandeira nas opcoes', function () {
    $ddi = file_get_contents(resource_path('js/Components/Form/WhatsAppDdiSelect.jsx'));
    $whatsapp = file_get_contents(resource_path('js/Components/Form/WhatsAppInput.jsx'));
    $dropdown = file_get_contents(resource_path('js/Components/Form/DropdownSelect.jsx'));
    $flags = file_get_contents(resource_path('js/utils/flagAssets.js'));

    expect($ddi)->toContain('FlagIcon')
        ->and($ddi)->toContain('countryFlagUrl')
        ->and($whatsapp)->toContain('grid-cols-[6.25rem_minmax(0,1fr)]')
        ->and($ddi)->toContain('inputClasses')
        ->and($ddi)->not->toContain('text-xs')
        ->and($ddi)->not->toContain('!py-2')
        ->and($dropdown)->toContain('renderOption')
        ->and($dropdown)->toContain('renderValue')
        ->and($flags)->toContain('/flags/countries/')
        ->and($flags)->toContain('/flags/uf/')
        ->and(glob(public_path('flags/countries/*.png')))->toHaveCount(19)
        ->and(glob(public_path('flags/uf/*.png')))->toHaveCount(27);
});
