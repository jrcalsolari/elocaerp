<?php

use App\Enums\PartnerType;
use App\Models\Partner;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    e2eCaptureCentralPdo();
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

afterEach(function () {
    e2eRestoreCentralPdo();
});

test('cadastro de parceiro exige tipo e nome', function () {
    $this->from(route('partners.index'))
        ->post(route('partners.store'), [])
        ->assertRedirect(route('partners.index'))
        ->assertSessionHasErrors([
            'type' => 'O tipo de parceiro é obrigatório.',
            'name' => 'Informe o nome ou a razão social.',
        ]);
});

test('cadastro de parceiro rejeita campo inválido', function (array $payload, string $field, string $message) {
    $this->from(route('partners.index'))
        ->post(route('partners.store'), $payload)
        ->assertRedirect(route('partners.index'))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'e-mail' => [
        ['type' => PartnerType::Pj->value, 'name' => 'E-mail inválido', 'email' => 'nao-e-email'],
        'email',
        'Informe um e-mail válido.',
    ],
    'limite de crédito negativo' => [
        ['type' => PartnerType::Pj->value, 'name' => 'Crédito negativo', 'credit_limit' => -1],
        'credit_limit',
        'O limite de crédito não pode ser negativo.',
    ],
    'cnpj' => [
        ['type' => PartnerType::Pj->value, 'name' => 'Documento inválido', 'document' => '11.111.111/1111-11'],
        'document',
        'CPF/CNPJ inválido.',
    ],
    'uf' => [
        [
            'type' => PartnerType::Pj->value,
            'name' => 'UF inválida',
            'addresses' => [[
                'street' => 'Rua A',
                'city' => 'São Paulo',
                'state' => 'SPA',
                'is_primary' => true,
            ]],
        ],
        'addresses.0.state',
        'Informe a UF com 2 caracteres.',
    ],
]);

test('cadastro de parceiro rejeita dois endereços principais', function () {
    $this->from(route('partners.index'))
        ->post(route('partners.store'), [
            'type' => PartnerType::Pj->value,
            'name' => 'Dois principais',
            'addresses' => [
                ['street' => 'Rua A', 'city' => 'São Paulo', 'state' => 'SP', 'is_primary' => true],
                ['street' => 'Rua B', 'city' => 'Santos', 'state' => 'SP', 'is_primary' => true],
            ],
        ])
        ->assertRedirect(route('partners.index'))
        ->assertSessionHasErrors([
            'addresses' => 'Só é permitido um endereço principal.',
        ]);
});

test('cadastro de parceiro persiste cada campo e a edição altera os informados', function () {
    [$originId, $classificationId] = withTenant(function () {
        $origin = PartnerOrigin::query()->first();
        $classification = PartnerClassification::query()->first();

        expect($origin)->not->toBeNull()
            ->and($classification)->not->toBeNull();

        return [$origin->id, $classification->id];
    });

    $this->from(route('partners.index'))
        ->post(route('partners.store'), [
            'type' => PartnerType::Pj->value,
            'name' => 'E2E Campo Ltda',
            'legal_name' => 'E2E Campo Ltda',
            'trade_name' => 'E2E Campo',
            'document' => '91827364000103',
            'state_registration' => '123456789012',
            'municipal_registration' => '987654321',
            'icms_taxpayer_type' => 'contribuinte',
            'ind_ie_dest' => 1,
            'ind_final' => true,
            'withholds_iss' => false,
            'is_simples_nacional' => true,
            'is_ibscbs_taxpayer' => false,
            'suframa' => '123456789',
            'legal_nature_code' => '2062',
            'legal_nature_label' => 'Sociedade Empresária Limitada',
            'tp_ente_gov' => 2,
            'is_public_law' => false,
            'is_public_company' => false,
            'website' => 'https://e2e.gestaohub.test',
            'email' => 'e2e.parceiro@gestaohub.test',
            'phone' => '11988887777',
            'phone_2' => '1133334444',
            'whatsapp' => '11988887777',
            'whatsapp_country_code' => '55',
            'credit_limit' => 1500.50,
            'allow_credit_exceed' => true,
            'status' => 'active',
            'is_client' => true,
            'is_supplier' => false,
            'is_lead' => false,
            'is_carrier' => false,
            'is_representative' => false,
            'is_employee' => false,
            'partner_origin_id' => $originId,
            'partner_classification_id' => $classificationId,
            'internal_notes' => 'Nota interna E2E',
            'public_notes' => 'Nota pública E2E',
            'contacts' => [[
                'name' => 'Ana Contato',
                'role' => 'Compras',
                'email' => 'ana.contato@gestaohub.test',
                'phone' => '11977776666',
                'whatsapp' => '11977776666',
                'whatsapp_country_code' => '55',
                'is_primary' => true,
            ]],
            'addresses' => [[
                'type' => 'Principal',
                'zip_code' => '01310100',
                'street' => 'Avenida Paulista',
                'number' => '1000',
                'complement' => 'Sala 12',
                'neighborhood' => 'Bela Vista',
                'city' => 'São Paulo',
                'state' => 'SP',
                'ibge_code' => '3550308',
                'country' => 'BR',
                'is_primary' => true,
            ]],
            'bank_accounts' => [[
                'bank_code' => '001',
                'bank_name' => 'Banco do Brasil',
                'agency' => '1234',
                'account_number' => '56789-0',
                'account_type' => 'checking',
                'pix_key' => 'e2e.parceiro@gestaohub.test',
                'is_primary' => true,
            ]],
        ])
        ->assertRedirect(route('partners.index'))
        ->assertSessionHasNoErrors();

    $partnerId = withTenant(function () use ($originId, $classificationId) {
        $partner = Partner::query()->where('email', 'e2e.parceiro@gestaohub.test')->first();

        expect($partner)->not->toBeNull()
            ->and($partner->type)->toBe(PartnerType::Pj)
            ->and($partner->name)->toBe('E2E Campo Ltda')
            ->and($partner->legal_name)->toBe('E2E Campo Ltda')
            ->and($partner->trade_name)->toBe('E2E Campo')
            ->and($partner->document)->toBe('91.827.364/0001-03')
            ->and($partner->state_registration)->toBe('123456789012')
            ->and($partner->municipal_registration)->toBe('987654321')
            ->and($partner->icms_taxpayer_type)->toBe('contribuinte')
            ->and((int) $partner->ind_ie_dest)->toBe(1)
            ->and($partner->ind_final)->toBeTrue()
            ->and($partner->withholds_iss)->toBeFalse()
            ->and($partner->is_simples_nacional)->toBeTrue()
            ->and($partner->is_ibscbs_taxpayer)->toBeFalse()
            ->and($partner->suframa)->toBe('123456789')
            ->and($partner->legal_nature_code)->toBe('2062')
            ->and($partner->legal_nature_label)->toBe('Sociedade Empresária Limitada')
            ->and((int) $partner->tp_ente_gov)->toBe(2)
            ->and($partner->is_public_law)->toBeFalse()
            ->and($partner->is_public_company)->toBeFalse()
            ->and($partner->website)->toBe('https://e2e.gestaohub.test')
            ->and($partner->phone)->toBe('(11) 98888-7777')
            ->and($partner->phone_2)->toBe('(11) 3333-4444')
            ->and($partner->whatsapp)->toBe('(11) 98888-7777')
            ->and($partner->whatsapp_country_code)->toBe('55')
            ->and((float) $partner->credit_limit)->toBe(1500.50)
            ->and($partner->allow_credit_exceed)->toBeTrue()
            ->and($partner->status)->toBe('active')
            ->and($partner->is_client)->toBeTrue()
            ->and($partner->is_supplier)->toBeFalse()
            ->and($partner->partner_origin_id)->toBe($originId)
            ->and($partner->partner_classification_id)->toBe($classificationId)
            ->and($partner->internal_notes)->toBe('Nota interna E2E')
            ->and($partner->public_notes)->toBe('Nota pública E2E')
            ->and($partner->birth_date)->toBeNull();

        $contact = $partner->contacts()->first();
        $address = $partner->addresses()->first();
        $bank = $partner->bankAccounts()->first();

        expect($contact)->not->toBeNull()
            ->and($contact->name)->toBe('Ana Contato')
            ->and($contact->role)->toBe('Compras')
            ->and($contact->email)->toBe('ana.contato@gestaohub.test')
            ->and($contact->phone)->toBe('(11) 97777-6666')
            ->and($contact->whatsapp)->toBe('(11) 97777-6666')
            ->and($contact->whatsapp_country_code)->toBe('55')
            ->and($contact->is_primary)->toBeTrue()
            ->and($address)->not->toBeNull()
            ->and($address->type)->toBe('Principal')
            ->and($address->zip_code)->toBe('01310-100')
            ->and($address->street)->toBe('Avenida Paulista')
            ->and($address->number)->toBe('1000')
            ->and($address->complement)->toBe('Sala 12')
            ->and($address->neighborhood)->toBe('Bela Vista')
            ->and($address->city)->toBe('São Paulo')
            ->and($address->state)->toBe('SP')
            ->and($address->ibge_code)->toBe('3550308')
            ->and($address->country)->toBe('BR')
            ->and($address->is_primary)->toBeTrue()
            ->and($bank)->not->toBeNull()
            ->and($bank->bank_code)->toBe('001')
            ->and($bank->bank_name)->toBe('Banco do Brasil')
            ->and($bank->agency)->toBe('1234')
            ->and($bank->account_number)->toBe('56789-0')
            ->and($bank->account_type)->toBe('checking')
            ->and($bank->pix_key)->toBe('e2e.parceiro@gestaohub.test')
            ->and($bank->is_primary)->toBeTrue();

        return $partner->id;
    });

    $this->get(route('partners.show', $partnerId))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Partners/Show')
            ->where('partner.name', 'E2E Campo Ltda')
            ->where('partner.trade_name', 'E2E Campo')
            ->where('partner.email', 'e2e.parceiro@gestaohub.test')
            ->where('partner.document', '91.827.364/0001-03')
        );

    $this->from(route('partners.index'))
        ->put(route('partners.update', $partnerId), [
            'type' => PartnerType::Pj->value,
            'name' => 'E2E Campo Alterado Ltda',
            'trade_name' => 'E2E Alterado',
            'credit_limit' => 2000,
            'public_notes' => 'Nota revisada',
            'is_client' => true,
        ])
        ->assertRedirect(route('partners.index'))
        ->assertSessionHasNoErrors();

    withTenant(function () use ($partnerId) {
        $partner = Partner::query()->findOrFail($partnerId);

        expect($partner->name)->toBe('E2E Campo Alterado Ltda')
            ->and($partner->trade_name)->toBe('E2E Alterado')
            ->and((float) $partner->credit_limit)->toBe(2000.0)
            ->and($partner->public_notes)->toBe('Nota revisada')
            ->and($partner->email)->toBe('e2e.parceiro@gestaohub.test');
    });
});

test('cadastro de pessoa física persiste nascimento e documento de identidade', function () {
    $this->post(route('partners.store'), [
        'type' => PartnerType::Pf->value,
        'name' => 'Maria E2E Pessoa',
        'document' => '52998224725',
        'identity_document' => '123456789',
        'birth_date' => '1990-05-20',
        'email' => 'maria.e2e@gestaohub.test',
        'is_client' => true,
    ])->assertRedirect(route('partners.index'))->assertSessionHasNoErrors();

    withTenant(function () {
        $partner = Partner::query()->where('email', 'maria.e2e@gestaohub.test')->first();

        expect($partner)->not->toBeNull()
            ->and($partner->type)->toBe(PartnerType::Pf)
            ->and($partner->document)->toBe('529.982.247-25')
            ->and($partner->identity_document)->toBe('123456789')
            ->and($partner->birth_date?->toDateString())->toBe('1990-05-20');
    });
});
