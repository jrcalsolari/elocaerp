<?php

use App\Construtor\Codegen\ApiPathValidator;
use App\Construtor\Schema\ConstrutorSchemaMigrationRunner;
use App\Construtor\Schema\SchemaApplyService;
use App\Construtor\Schema\SchemaArtifactsStorage;
use App\Enums\ConstrutorRenderMode;
use App\Models\ConstrutorPage;
use App\Models\ConstrutorSchemaTable;
use App\Models\Partner;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';
require_once __DIR__.'/../../Support/ConstrutorSchemaTestHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $this->admin = User::factory()->create();
    actingAsTenantUser($this->admin);
    cleanupConstrutorSchemaArtifacts();
    $this->apiToken = $this->admin->createSanctumToken('test', ['api'])->plainTextToken;
    $this->slugSuffix = substr(str_replace('-', '', (string) str()->uuid()), 0, 8);

    $this->page = ConstrutorPage::query()->create([
        'name' => 'Obras',
        'slug' => 'obras-page-test-'.$this->slugSuffix,
        'icon' => 'table',
        'schema' => ['name' => 'Obras', 'layout' => ['type' => 'page', 'id' => 'page-root', 'components' => []]],
        'render_mode' => ConstrutorRenderMode::Codegen,
        'status' => 'draft',
        'created_by' => $this->admin->id,
        'updated_by' => $this->admin->id,
    ]);
});

it('T49 applies create_table schema and exposes ext api crud', function () {
    $slug = 'obras_'.$this->slugSuffix;
    $operations = [
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Obras',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome da obra'],
                ['name' => 'started_at', 'type' => 'date', 'nullable' => true, 'comment' => 'Início'],
            ],
        ],
    ];

    $result = app(SchemaApplyService::class)->apply($operations, $this->page, $this->admin);

    expect($result['valid'])->toBeTrue('Schema apply failed: '.implode('; ', $result['errors']))
        ->and($result['created_slugs'])->toContain($slug);

    expect(Schema::hasTable('ext_'.$slug))->toBeTrue();
    expect(ConstrutorSchemaTable::query()->where('slug', $slug)->exists())->toBeTrue();
    expect(file_exists(app(SchemaArtifactsStorage::class)->schemaJsonPath()))->toBeTrue();

    $create = $this->withToken($this->apiToken)->postJson('/api/v1/ext/'.$slug, [
        'name' => 'Obra Centro',
        'started_at' => '2026-01-15',
    ]);

    $create->assertCreated()
        ->assertJsonPath('data.name', 'Obra Centro');

    $id = $create->json('data.id');

    $this->withToken($this->apiToken)->getJson('/api/v1/ext/'.$slug)
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->withToken($this->apiToken)->patchJson("/api/v1/ext/{$slug}/{$id}", ['name' => 'Obra Atualizada'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Obra Atualizada');

    $this->withToken($this->apiToken)->deleteJson("/api/v1/ext/{$slug}/{$id}")
        ->assertNoContent();
});

it('T50 validates ext api path for pending slug in codegen patch', function () {
    $slug = 'checklists_'.$this->slugSuffix;

    app(SchemaApplyService::class)->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Checklists',
            'columns' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título'],
            ],
        ],
    ], $this->page, $this->admin);

    $validator = app(ApiPathValidator::class);
    $apiPath = '/api/v1/ext/'.$slug;
    $errors = $validator->validate([
        'pages/x/Page.tsx' => <<<TSX
import { requestApi } from '@/utils/apiV1Client';
requestApi({ method: 'GET', path: '{$apiPath}' });
TSX,
    ]);

    expect($errors)->toBeEmpty();
});

it('runs construtor schema migrations after tenant migrate hook path', function () {
    $storage = app(SchemaArtifactsStorage::class);
    $storage->writeMigration('2099_01_01_000000_test_hook.php', <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ext_hook_test')) {
            Schema::create('ext_hook_test', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ext_hook_test');
    }
};
PHP);

    app(ConstrutorSchemaMigrationRunner::class)->runPending();

    expect(Schema::hasTable('ext_hook_test'))->toBeTrue();
});

it('T53 sync command regenerates schema json artifacts', function () {
    $slug = 'visitas_'.$this->slugSuffix;

    app(SchemaApplyService::class)->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Visitas',
            'columns' => [
                ['name' => 'notes', 'type' => 'text', 'nullable' => true, 'comment' => 'Observações'],
            ],
        ],
    ], $this->page, $this->admin);

    $storage = app(SchemaArtifactsStorage::class);
    @unlink($storage->schemaJsonPath());

    Artisan::call('construtor:schema-sync', ['--tenant' => 'demo']);
    actingAsTenantUser($this->admin);

    expect(file_exists($storage->schemaJsonPath()))->toBeTrue();
});

it('T84 purges ext tables registry and artifacts when construtor page is deleted', function () {
    $columnsSlug = 'kanban_cols_'.$this->slugSuffix;
    $cardsSlug = 'kanban_cards_'.$this->slugSuffix;

    app(SchemaApplyService::class)->apply([
        [
            'action' => 'create_table',
            'slug' => $columnsSlug,
            'label' => 'Colunas',
            'columns' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título'],
                ['name' => 'position', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
            ],
        ],
        [
            'action' => 'create_table',
            'slug' => $cardsSlug,
            'label' => 'Cards',
            'columns' => [
                ['name' => 'financial_title_id', 'type' => 'uuid', 'required' => true, 'fk' => 'financial_titles.id', 'comment' => 'Título'],
                ['name' => 'column_id', 'type' => 'uuid', 'required' => true, 'fk' => $columnsSlug.'.id', 'comment' => 'Coluna'],
                ['name' => 'position', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
            ],
        ],
    ], $this->page, $this->admin);

    expect(Schema::hasTable('ext_'.$columnsSlug))->toBeTrue()
        ->and(Schema::hasTable('ext_'.$cardsSlug))->toBeTrue()
        ->and(ConstrutorSchemaTable::query()->where('created_by_page_id', $this->page->id)->count())->toBe(2);

    $storage = app(SchemaArtifactsStorage::class);
    expect($storage->migrationFiles())->not->toBeEmpty()
        ->and(file_exists($storage->schemaJsonPath()))->toBeTrue();

    $this->delete(route('construtor.pages.destroy', $this->page))
        ->assertRedirect(route('construtor.index'));

    expect(Schema::hasTable('ext_'.$columnsSlug))->toBeFalse()
        ->and(Schema::hasTable('ext_'.$cardsSlug))->toBeFalse()
        ->and(ConstrutorSchemaTable::query()->where('created_by_page_id', $this->page->id)->count())->toBe(0);

    $schema = json_decode((string) file_get_contents($storage->schemaJsonPath()), true);
    $slugs = collect($schema['tables'] ?? [])->pluck('slug')->all();

    expect($slugs)->not->toContain($columnsSlug)
        ->and($slugs)->not->toContain($cardsSlug);
});

it('T54 rejects create_table with reserved core slug partners', function () {
    $result = app(SchemaApplyService::class)->apply([
        [
            'action' => 'create_table',
            'slug' => 'partners',
            'label' => 'Parceiros fake',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
            ],
        ],
    ], $this->page, $this->admin);

    expect($result['valid'])->toBeFalse()
        ->and(implode(' ', $result['errors'] ?? []))->toContain('reservado');
});

it('T54 does not drop ext tables owned by another page when deleting a page', function () {
    $slug = 'shared_ext_'.$this->slugSuffix;

    app(SchemaApplyService::class)->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Compartilhada',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
            ],
        ],
    ], $this->page, $this->admin);

    $otherPage = ConstrutorPage::query()->create([
        'name' => 'Outra',
        'slug' => 'outra-'.$this->slugSuffix,
        'icon' => 'table',
        'schema' => ['name' => 'Outra', 'layout' => ['type' => 'page', 'id' => 'page-root', 'components' => []]],
        'render_mode' => ConstrutorRenderMode::Codegen,
        'status' => 'draft',
        'created_by' => $this->admin->id,
        'updated_by' => $this->admin->id,
    ]);

    $this->delete(route('construtor.pages.destroy', $otherPage))
        ->assertRedirect(route('construtor.index'));

    expect(Schema::hasTable('ext_'.$slug))->toBeTrue()
        ->and(ConstrutorSchemaTable::query()->where('slug', $slug)->exists())->toBeTrue();
});

it('T52 accepts ext table fk on ext table store', function () {
    $columnsSlug = 'kanban_cols_'.$this->slugSuffix;
    $cardsSlug = 'kanban_cards_'.$this->slugSuffix;

    app(SchemaApplyService::class)->apply([
        [
            'action' => 'create_table',
            'slug' => $columnsSlug,
            'label' => 'Colunas',
            'columns' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título'],
            ],
        ],
        [
            'action' => 'create_table',
            'slug' => $cardsSlug,
            'label' => 'Cards',
            'columns' => [
                ['name' => 'column_id', 'type' => 'uuid', 'required' => true, 'fk' => $columnsSlug.'.id', 'comment' => 'Coluna'],
            ],
        ],
    ], $this->page, $this->admin);

    $column = $this->withToken($this->apiToken)->postJson('/api/v1/ext/'.$columnsSlug, [
        'title' => 'A cobrar',
    ])->assertCreated()->json('data');

    $this->withToken($this->apiToken)->postJson('/api/v1/ext/'.$cardsSlug, [
        'column_id' => $column['id'],
    ])->assertCreated();
});

it('T51 accepts partner fk on ext table store', function () {
    $slug = 'projetos_'.$this->slugSuffix;

    $partner = Partner::query()->create([
        'type' => 'pf',
        'name' => 'Cliente Obra',
        'is_client' => true,
    ]);

    app(SchemaApplyService::class)->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Projetos',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
                ['name' => 'partner_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'partners.id', 'comment' => 'Cliente'],
            ],
        ],
    ], $this->page, $this->admin);

    $this->withToken($this->apiToken)->postJson('/api/v1/ext/'.$slug, [
        'name' => 'Projeto A',
        'partner_id' => $partner->id,
    ])->assertCreated();
});
