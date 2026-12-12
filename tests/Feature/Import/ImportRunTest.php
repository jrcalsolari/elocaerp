<?php

use App\Enums\ImportRunPhase;
use App\Models\Branch;
use App\Models\ImportRun;
use App\Models\Partner;
use App\Models\PartnerOrigin;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Import\ImportableEntityRegistry;
use App\Support\Import\ImportFieldCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Usuário do tenant com o papel "operador", que não tem a permissão de importar cadastros.
 */
function actingAsImportOperator(): User
{
    $tenant = Tenant::query()->find('demo');
    tenancy()->initialize($tenant);
    setPermissionsTeamId($tenant->getKey());

    $user = User::factory()->create(['email_verified_at' => now()]);
    $tenant->users()->syncWithoutDetaching([$user->id]);
    $user->syncRoles([Role::findByName('operator', 'web')]);
    test()->actingAs($user);

    return $user;
}

/**
 * CPF válido e ainda não cadastrado (o seed demo já usa vários CPFs conhecidos).
 */
function freshCpf(): string
{
    do {
        $digits = array_map(fn () => random_int(0, 9), range(1, 9));

        foreach ([10, 11] as $weight) {
            $sum = 0;

            foreach ($digits as $index => $digit) {
                $sum += $digit * ($weight - $index);
            }

            $digits[] = ($sum * 10) % 11 % 10;
        }

        $cpf = implode('', $digits);
    } while (withTenant(fn () => Partner::withTrashed()->where('document_digits', $cpf)->exists()));

    return $cpf;
}

/**
 * Simula o upload pré-assinado: o arquivo já está no bucket temporário do tenant.
 */
function uploadImportFile(string $name, string $contents): string
{
    $key = 'demo/incoming/'.Str::uuid().'/'.$name;
    Storage::disk(config('filesystems.temporary_disk'))->put($key, $contents);

    return $key;
}

/**
 * @return array<string, mixed>
 */
function importRunFlash($response): array
{
    $run = $response->getSession()->get('import_run');
    expect($run)->toBeArray();

    return $run;
}

function startImport($test, string $entity, string $name, string $contents): array
{
    $response = $test->post(route('imports.store', $entity), [
        'key' => uploadImportFile($name, $contents),
        'name' => $name,
    ]);

    $response->assertRedirect()->assertSessionHasNoErrors();

    return importRunFlash($response);
}

function configureImport($test, array $run, array $map, array $options = []): array
{
    $response = $test->put(route('imports.update', $run['id']), [
        'sheet' => $run['sheet'],
        'header_row' => 1,
        'column_map' => $map,
        'options' => ['mode' => 'create_only', 'fk_policies' => [], ...$options],
    ]);

    $response->assertRedirect()->assertSessionHasNoErrors();

    return importRunFlash($response);
}

test('analisa o CSV e sugere o de/para pelos nomes das colunas', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $run = startImport($this, 'partners.clients', 'clientes.csv', "Nome;CPF/CNPJ;E-mail;Origem\nAna;52998224725;ana@x.com;Feira\n");

    expect($run['phase'])->toBe(ImportRunPhase::Mapping->value)
        ->and($run['headers'])->toBe(['Nome', 'CPF/CNPJ', 'E-mail', 'Origem'])
        ->and($run['total_rows'])->toBe(1)
        ->and((array) $run['column_map'])->toMatchArray(['Nome' => 'name', 'CPF/CNPJ' => 'document', 'E-mail' => 'email']);
});

test('importa clientes criando a origem que não existe, em uma transação', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    [$cpfA, $cpfB] = [freshCpf(), freshCpf()];
    $run = startImport($this, 'partners.clients', 'clientes.csv', "Nome;Documento;Origem\nCliente Importado A;{$cpfA};Feira Nova\nCliente Importado B;{$cpfB};Feira Nova\n");
    $run = configureImport($this, $run, ['Nome' => 'name', 'Documento' => 'document', 'Origem' => 'partner_origin_id'], [
        'fk_policies' => ['partner_origin_id' => 'create'],
    ]);

    expect($run['phase'])->toBe(ImportRunPhase::Review->value)
        ->and($run['error_count'])->toBe(0)
        ->and($run['summary']['created'])->toBe(2)
        ->and($run['can_commit'])->toBeTrue();

    withTenant(function () {
        expect(Partner::query()->where('name', 'like', 'Cliente Importado%')->count())->toBe(0)
            ->and(PartnerOrigin::query()->where('name', 'Feira Nova')->exists())->toBeFalse();
    });

    $this->post(route('imports.commit', $run['id']))->assertRedirect()->assertSessionHasNoErrors();

    withTenant(function () {
        $origin = PartnerOrigin::query()->where('name', 'Feira Nova')->sole();
        $partners = Partner::query()->where('name', 'like', 'Cliente Importado%')->get();

        expect($partners)->toHaveCount(2)
            ->and($partners->pluck('partner_origin_id')->unique()->all())->toBe([$origin->id])
            ->and($partners->every(fn (Partner $partner) => $partner->is_client))->toBeTrue()
            ->and(ImportRun::query()->latest()->first()->phase)->toBe(ImportRunPhase::Completed);
    });
});

test('qualquer erro desfaz a importação inteira e lista linha e coluna', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $run = startImport($this, 'partners.clients', 'clientes.csv', "Nome;Origem\nCliente Válido;Origem Inexistente X\nOutro Válido;\n");
    $run = configureImport($this, $run, ['Nome' => 'name', 'Origem' => 'partner_origin_id'], [
        'fk_policies' => ['partner_origin_id' => 'error'],
    ]);

    expect($run['error_count'])->toBe(1)
        ->and($run['errors'][0])->toMatchArray(['row' => 2, 'column' => 'Origem', 'value' => 'Origem Inexistente X'])
        ->and($run['summary']['unresolved'][0])->toMatchArray(['field' => 'partner_origin_id', 'values' => ['Origem Inexistente X']])
        ->and($run['can_commit'])->toBeFalse();

    $this->post(route('imports.commit', $run['id']))->assertSessionHasErrors('import');

    withTenant(fn () => expect(Partner::query()->whereIn('name', ['Cliente Válido', 'Outro Válido'])->exists())->toBeFalse());
});

test('resolve relacionamento por nome e por ID, e recusa nome ambíguo', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    [$branch, $duplicate] = withTenant(function () {
        $branch = Branch::query()->firstOrFail();
        $duplicate = Branch::query()->whereKeyNot($branch->id)->first();

        return [$branch, $duplicate];
    });

    $rows = "Codigo;Nome;Filial\nIMP1;Dep Por Nome;{$branch->name}\nIMP2;Dep Por Id;{$branch->id}\n";
    $run = startImport($this, 'warehouses', 'depositos.csv', $rows);
    $run = configureImport($this, $run, ['Codigo' => 'code', 'Nome' => 'name', 'Filial' => 'branch_id']);

    expect($run['error_count'])->toBe(0)->and($run['summary']['created'])->toBe(2);

    $this->post(route('imports.commit', $run['id']))->assertSessionHasNoErrors();

    withTenant(fn () => expect(Warehouse::query()->whereIn('code', ['IMP1', 'IMP2'])->pluck('branch_id')->unique()->all())->toBe([$branch->id]));

    if ($duplicate !== null) {
        withTenant(fn () => $duplicate->forceFill(['name' => $branch->name])->save());
        $run = startImport($this, 'warehouses', 'depositos.csv', "Codigo;Nome;Filial\nIMP3;Ambíguo;{$branch->name}\n");
        $run = configureImport($this, $run, ['Codigo' => 'code', 'Nome' => 'name', 'Filial' => 'branch_id']);

        expect($run['errors'][0]['message'])->toContain('mais de um registro');
    }
});

test('atualiza existentes pela chave escolhida e recusa chave repetida no arquivo', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $cpf = freshCpf();
    $masked = substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9);
    withTenant(fn () => Partner::query()->create([
        'name' => 'Antes', 'legal_name' => 'Antes', 'type' => 'pf', 'document' => $cpf, 'is_client' => true, 'status' => 'active',
    ]));

    $run = startImport($this, 'partners.clients', 'clientes.csv', "Documento;Nome\n{$masked};Depois\n");
    $run = configureImport($this, $run, ['Documento' => 'document', 'Nome' => 'name'], ['mode' => 'upsert', 'match_key' => 'document']);

    expect($run['summary'])->toMatchArray(['created' => 0, 'updated' => 1]);

    $this->post(route('imports.commit', $run['id']))->assertSessionHasNoErrors();
    withTenant(fn () => expect(Partner::query()->where('document_digits', $cpf)->value('name'))->toBe('Depois'));

    $other = freshCpf();
    $run = startImport($this, 'partners.clients', 'clientes.csv', "Documento;Nome\n{$other};Um\n{$other};Dois\n");
    $run = configureImport($this, $run, ['Documento' => 'document', 'Nome' => 'name']);

    expect($run['errors'][0])->toMatchArray(['row' => 3, 'message' => 'repetido no arquivo (linha 2)']);
});

test('lê JSON com objetos aninhados e grava colunas fora do formulário', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $json = json_encode(['data' => [['produto' => ['nome' => 'Origem JSON'], 'ativo' => 'sim']]]);
    $run = startImport($this, 'partner-origins', 'origens.json', $json);

    expect($run['headers'])->toBe(['produto.nome', 'ativo']);

    $run = configureImport($this, $run, ['produto.nome' => 'name', 'ativo' => 'active']);
    $this->post(route('imports.commit', $run['id']))->assertSessionHasNoErrors();

    withTenant(fn () => expect(PartnerOrigin::query()->where('name', 'Origem JSON')->value('active'))->toBeTrue());
});

test('recusa chave de arquivo de outro tenant', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();

    $this->post(route('imports.store', 'partners.clients'), [
        'key' => 'outro/incoming/'.Str::uuid().'/x.csv',
        'name' => 'x.csv',
    ])->assertStatus(422);
});

test('usuário sem permissão de importar não importa nem vê o botão', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsImportOperator();

    $this->post(route('imports.store', 'partners.clients'), [
        'key' => uploadImportFile('x.csv', "Nome\nA\n"),
        'name' => 'x.csv',
    ])->assertForbidden();

    withTenant(fn () => expect(CatalogListExportPresenter::config('partners.clients')['import'] ?? null)->toBeNull());
});

test('o exportConfig das listagens traz a importação para quem pode importar', function () {
    actingAsTenantUser();

    withTenant(function () {
        expect(CatalogListExportPresenter::config('warehouses')['import'])->toMatchArray(['entity' => 'warehouses', 'label' => 'Depósitos'])
            ->and(CatalogListExportPresenter::config('stock-movements')['import'])->toBeNull();
    });
});

test('importação de outro usuário não é acessível', function () {
    Storage::fake(config('filesystems.temporary_disk'));
    actingAsTenantUser();
    $run = startImport($this, 'partner-origins', 'o.csv', "Nome\nA\n");

    actingAsTenantUser(User::factory()->create());

    $this->post(route('imports.refresh', $run['id']))->assertNotFound();
});

test('todo cadastro registrado monta o de/para com rótulos e chave de correspondência', function () {
    actingAsTenantUser();

    withTenant(function () {
        $registry = app(ImportableEntityRegistry::class);
        $catalog = app(ImportFieldCatalog::class);

        foreach ($registry->all() as $entity) {
            $fields = $catalog->fields($entity);

            expect($fields)->not->toBeEmpty("{$entity->key()} sem campos")
                ->and(collect($fields)->every(fn (array $field) => filled($field['label'])))->toBeTrue("{$entity->key()} com campo sem rótulo")
                ->and($catalog->matchKeys($entity))->not->toBeEmpty();
        }
    });
});
