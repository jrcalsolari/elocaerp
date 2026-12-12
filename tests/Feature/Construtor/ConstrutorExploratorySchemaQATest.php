<?php

/**
 * Catálogo E01–E12 (schema ext_*) — âncoras de risco do plano exploratório.
 */

use App\Construtor\Schema\SchemaApplyService;
use App\Construtor\Schema\SchemaArtifactsStorage;
use App\Enums\ConstrutorRenderMode;
use App\Enums\ControlMode;
use App\Models\ConstrutorPage;
use App\Models\ConstrutorSchemaTable;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../../Support/ConstrutorExploratoryQaCatalog.php';

beforeEach(function () {
    $this->admin = User::factory()->create();
    actingAsTenantUser($this->admin);

    $storage = app(SchemaArtifactsStorage::class);
    foreach ($storage->migrationFiles() as $file) {
        @unlink($file);
    }
    foreach (glob($storage->modelsPath().'/*.php') ?: [] as $modelFile) {
        @unlink($modelFile);
    }
    @unlink($storage->schemaJsonPath());

    if (Schema::hasTable('migrations')) {
        DB::connection('tenant')->table('migrations')
            ->where('migration', 'like', '%_construtor_%')
            ->delete();
    }

    if (Schema::hasTable('construtor_schema_tables')) {
        ConstrutorSchemaTable::query()->delete();
    }

    $tables = DB::connection('tenant')
        ->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'ext_%'");
    foreach ($tables as $table) {
        Schema::dropIfExists($table->name);
    }

    $this->suffix = substr(str_replace('-', '', (string) str()->uuid()), 0, 8);
    $this->apiToken = $this->admin->createSanctumToken('xqa-ext', ['api'])->plainTextToken;
    $this->page = ConstrutorPage::query()->create([
        'name' => 'QA ext',
        'slug' => 'xqa-ext-'.$this->suffix,
        'icon' => 'table',
        'schema' => ['name' => 'QA', 'layout' => ['type' => 'page', 'id' => 'page-root', 'components' => []]],
        'render_mode' => ConstrutorRenderMode::Codegen,
        'status' => 'draft',
        'created_by' => $this->admin->id,
        'updated_by' => $this->admin->id,
    ]);
    $this->schema = app(SchemaApplyService::class);
});

function xqaLogSchema(string $id, string $status, ?string $note = null): void
{
    $logPath = storage_path('app/construtor-exploratory-qa-results.json');
    $log = is_readable($logPath) ? json_decode((string) file_get_contents($logPath), true) : ['schema' => []];
    if (! is_array($log)) {
        $log = ['schema' => []];
    }
    $log['schema'][$id] = [
        'status' => $status,
        'note' => $note,
        'checked_at' => now()->toIso8601String(),
    ];
    file_put_contents($logPath, json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

it('E01 ext crud with mixed column types', function () {
    $slug = 'qa_obras_'.$this->suffix;
    $result = $this->schema->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Obras QA',
            'columns' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título'],
                ['name' => 'notes', 'type' => 'text', 'nullable' => true, 'comment' => 'Notas'],
                ['name' => 'budget', 'type' => 'decimal', 'nullable' => true, 'comment' => 'Orçamento'],
                ['name' => 'active', 'type' => 'boolean', 'required' => true, 'comment' => 'Ativa'],
                ['name' => 'started_at', 'type' => 'date', 'nullable' => true, 'comment' => 'Início'],
            ],
        ],
    ], $this->page, $this->admin);

    expect($result['valid'])->toBeTrue();

    $this->withToken($this->apiToken)->postJson('/api/v1/ext/'.$slug, [
        'title' => 'Obra A',
        'active' => true,
        'budget' => '1500.50',
        'started_at' => '2026-01-01',
    ])->assertCreated();

    xqaLogSchema('E01', 'pass');
});

it('E02 ext partner fk', function () {
    $slug = 'qa_projetos_'.$this->suffix;
    $partner = Partner::query()->create(['type' => 'pf', 'name' => 'Cliente QA', 'is_client' => true]);

    $result = $this->schema->apply([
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

    expect($result['valid'])->toBeTrue();

    $this->withToken($this->apiToken)->postJson('/api/v1/ext/'.$slug, [
        'name' => 'Projeto 1',
        'partner_id' => $partner->id,
    ])->assertCreated();

    xqaLogSchema('E02', 'pass');
});

it('E03 E05 ext fks products and warehouses', function () {
    $slug = 'qa_refs_'.$this->suffix;
    $product = Product::query()->create([
        'name' => 'Produto QA '.$this->suffix,
        'sku' => 'QA-'.$this->suffix,
        'control_mode' => ControlMode::QuantityUntracked,
        'tracks_stock' => false,
        'status' => 'active',
    ]);
    $warehouse = Warehouse::query()->first() ?? Warehouse::query()->create([
        'name' => 'Depósito QA '.$this->suffix,
        'code' => 'DQA'.$this->suffix,
        'is_active' => true,
    ]);

    $result = $this->schema->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Refs',
            'columns' => [
                ['name' => 'label', 'type' => 'string', 'required' => true, 'comment' => 'Rótulo'],
                ['name' => 'product_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'products.id', 'comment' => 'Produto'],
                ['name' => 'warehouse_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'warehouses.id', 'comment' => 'Depósito'],
            ],
        ],
    ], $this->page, $this->admin);

    expect($result['valid'])->toBeTrue();

    $this->withToken($this->apiToken)->postJson('/api/v1/ext/'.$slug, [
        'label' => 'Ref QA',
        'product_id' => $product->id,
        'warehouse_id' => $warehouse->id,
    ])->assertCreated();

    xqaLogSchema('E03', 'pass');
    xqaLogSchema('E05', 'pass');
});

it('E04 ext schema accepts users fk column', function () {
    $slug = 'qa_users_'.$this->suffix;

    $result = $this->schema->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Users FK',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
                ['name' => 'owner_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'users.id', 'comment' => 'Usuário'],
            ],
        ],
    ], $this->page, $this->admin);

    expect($result['valid'])->toBeTrue()
        ->and(Schema::hasColumn('ext_'.$slug, 'owner_id'))->toBeTrue();

    xqaLogSchema('E04', 'pass');
});

it('E06 E08 E10 ext kanban tables with financial_title fk', function () {
    $cols = 'qa_cols_'.$this->suffix;
    $cards = 'qa_cards_'.$this->suffix;

    $result = $this->schema->apply([
        [
            'action' => 'create_table',
            'slug' => $cols,
            'label' => 'Colunas',
            'columns' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título'],
                ['name' => 'position', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
            ],
        ],
        [
            'action' => 'create_table',
            'slug' => $cards,
            'label' => 'Cards',
            'columns' => [
                ['name' => 'financial_title_id', 'type' => 'uuid', 'required' => true, 'fk' => 'financial_titles.id', 'comment' => 'Título'],
                ['name' => 'column_id', 'type' => 'uuid', 'required' => true, 'fk' => $cols.'.id', 'comment' => 'Coluna'],
                ['name' => 'position', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
            ],
        ],
    ], $this->page, $this->admin);

    expect($result['valid'])->toBeTrue()
        ->and(Schema::hasTable('ext_'.$cols))->toBeTrue()
        ->and(Schema::hasTable('ext_'.$cards))->toBeTrue();

    xqaLogSchema('E06', 'pass');
    xqaLogSchema('E08', 'pass');
    xqaLogSchema('E10', 'pass');
});

it('E07 alter_table add_columns', function () {
    $slug = 'qa_alter_'.$this->suffix;

    $this->schema->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Alter QA',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
            ],
        ],
    ], $this->page, $this->admin);

    $alter = $this->schema->apply([
        [
            'action' => 'alter_table',
            'slug' => $slug,
            'add_columns' => [
                ['name' => 'score', 'type' => 'integer', 'nullable' => true, 'comment' => 'Pontuação'],
            ],
        ],
    ], $this->page, $this->admin);

    expect($alter['valid'])->toBeTrue()
        ->and(Schema::hasColumn('ext_'.$slug, 'score'))->toBeTrue();

    xqaLogSchema('E07', 'pass');
});

it('E11 ext json uuid datetime columns accepted', function () {
    $slug = 'qa_types_'.$this->suffix;

    $result = $this->schema->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Tipos',
            'columns' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título'],
                ['name' => 'payload', 'type' => 'json', 'nullable' => true, 'comment' => 'JSON'],
                ['name' => 'ref_id', 'type' => 'uuid', 'nullable' => true, 'comment' => 'UUID ref'],
                ['name' => 'happened_at', 'type' => 'datetime', 'nullable' => true, 'comment' => 'Quando'],
            ],
        ],
    ], $this->page, $this->admin);

    expect($result['valid'])->toBeTrue()
        ->and(Schema::hasColumn('ext_'.$slug, 'payload'))->toBeTrue()
        ->and(Schema::hasColumn('ext_'.$slug, 'ref_id'))->toBeTrue()
        ->and(Schema::hasColumn('ext_'.$slug, 'happened_at'))->toBeTrue();

    $this->withToken($this->apiToken)->postJson('/api/v1/ext/'.$slug, [
        'title' => 'Registro tipos',
    ])->assertCreated();

    xqaLogSchema('E11', 'pass');
});

it('E12 deleting page drops owned ext tables', function () {
    $slug = 'qa_cleanup_'.$this->suffix;

    $this->schema->apply([
        [
            'action' => 'create_table',
            'slug' => $slug,
            'label' => 'Cleanup',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
            ],
        ],
    ], $this->page, $this->admin);

    expect(Schema::hasTable('ext_'.$slug))->toBeTrue();

    $this->delete(route('construtor.pages.destroy', $this->page))
        ->assertRedirect(route('construtor.index'));

    expect(Schema::hasTable('ext_'.$slug))->toBeFalse()
        ->and(ConstrutorSchemaTable::query()->where('slug', $slug)->exists())->toBeFalse();

    xqaLogSchema('E12', 'pass');
});
