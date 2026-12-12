<?php

use App\Enums\CommercialDocumentType;
use App\Models\Partner;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Services\Tql\TqlLexer;
use App\Services\Tql\TqlParser;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\PartnerTqlFields;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Os testes de filtro criam tabelas temporárias no SQLite de teste; cada um começa e termina sem elas.
 */
function dropTqlFixtureTables(): void
{
    foreach (['partner_contacts', 'partner_addresses', 'partners'] as $table) {
        Schema::dropIfExists($table);
    }
}

beforeEach(fn () => dropTqlFixtureTables());
afterEach(fn () => dropTqlFixtureTables());

it('tokenizes a simple TQL condition', function () {
    $lexer = new TqlLexer;
    $tokens = $lexer->tokenize('name ~ "Silva"');

    expect($tokens[0]['type'])->toBe('ident')
        ->and($tokens[0]['value'])->toBe('name')
        ->and($tokens[1]['type'])->toBe('op')
        ->and($tokens[1]['value'])->toBe('~');
});

it('parses AND conditions', function () {
    $lexer = new TqlLexer;
    $parser = new TqlParser;
    $ast = $parser->parse($lexer->tokenize('status = "active" AND name ~ "Silva"'));

    expect($ast['where']['type'])->toBe('and');
});

it('applies partner TQL filter on query builder', function () {
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->nullable();
        $table->string('status')->default('active');
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        ['name' => 'Silva Locações', 'email' => 'a@test.com', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Outra Empresa', 'email' => 'b@test.com', 'status' => 'inactive', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = new SimpleFieldQlService;
    $fields = PartnerTqlFields::definitions();

    $results = $service->applySafely(
        Partner::query(),
        'name ~ "Silva"',
        SimpleFieldQlSchema::compilerFields($fields),
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Silva Locações');
});

it('tokenizes not-contains operator', function () {
    $lexer = new TqlLexer;
    $tokens = $lexer->tokenize('name !~ "Silva"');

    expect($tokens[1]['value'])->toBe('!~');
});

it('applies exact text equality with = operator', function () {
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->nullable();
        $table->string('status')->default('active');
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        ['name' => 'Silva', 'email' => null, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Silva Locações', 'email' => null, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = new SimpleFieldQlService;
    $fields = ['name' => ['column' => 'name', 'kind' => 'text']];

    $results = $service->applySafely(
        Partner::query(),
        'name = "Silva"',
        SimpleFieldQlSchema::compilerFields($fields),
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Silva');
});

it('applies select not-equal operator', function () {
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('status')->default('active');
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        ['name' => 'Ativo', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Inativo', 'status' => 'inactive', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = new SimpleFieldQlService;
    $fields = [
        'status' => [
            'column' => 'status',
            'kind' => 'select',
            'values' => [
                ['id' => 'active', 'name' => 'Ativo'],
                ['id' => 'inactive', 'name' => 'Inativo'],
            ],
        ],
    ];

    $results = $service->applySafely(
        Partner::query(),
        'status != "active"',
        SimpleFieldQlSchema::compilerFields($fields),
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Inativo');
});

it('applies text is empty for null and blank values', function () {
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('email')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        ['email' => null, 'created_at' => now(), 'updated_at' => now()],
        ['email' => '', 'created_at' => now(), 'updated_at' => now()],
        ['email' => 'a@test.com', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = new SimpleFieldQlService;
    $fields = ['email' => ['column' => 'email', 'kind' => 'text']];

    $results = $service->applySafely(
        Partner::query(),
        'email IS EMPTY',
        SimpleFieldQlSchema::compilerFields($fields),
    )->get();

    expect($results)->toHaveCount(2);
});

it('applies date between filter inclusively', function () {
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        ['name' => 'Antes', 'created_at' => '2024-01-01 10:00:00', 'updated_at' => now()],
        ['name' => 'Dentro', 'created_at' => '2024-01-15 12:00:00', 'updated_at' => now()],
        ['name' => 'Depois', 'created_at' => '2024-02-01 10:00:00', 'updated_at' => now()],
    ]);

    $service = new SimpleFieldQlService;
    $fields = ['created_at' => ['column' => 'created_at', 'kind' => 'date']];

    $results = $service->applySafely(
        Partner::query(),
        'created_at BETWEEN ("2024-01-10", "2024-01-20")',
        SimpleFieldQlSchema::compilerFields($fields),
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Dentro');
});

it('applies has_one_text filter on nested partner relation', function () {
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('partner_addresses', function (Blueprint $table) {
        $table->id();
        $table->foreignId('partner_id');
        $table->string('city')->nullable();
        $table->boolean('is_primary')->default(false);
        $table->timestamps();
    });

    Partner::query()->insert([
        ['name' => 'Com endereço SP', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Com endereço RJ', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Sem endereço', 'created_at' => now(), 'updated_at' => now()],
    ]);

    DB::table('partner_addresses')->insert([
        ['partner_id' => 1, 'city' => 'São Paulo', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()],
        ['partner_id' => 2, 'city' => 'Rio de Janeiro', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = new SimpleFieldQlService;
    $fields = [
        'endereco_city' => [
            'kind' => 'has_one_text',
            'relation' => 'endereco',
            'column' => 'city',
        ],
    ];

    $results = $service->applySafely(
        Partner::query(),
        'endereco_city ~ "São Paulo"',
        SimpleFieldQlSchema::compilerFields($fields),
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Com endereço SP');
});

it('applies relation is empty for hasOne child', function () {
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('partner_contacts', function (Blueprint $table) {
        $table->id();
        $table->foreignId('partner_id');
        $table->string('name')->nullable();
        $table->boolean('is_primary')->default(false);
        $table->timestamps();
    });

    Partner::query()->insert([
        ['name' => 'Com contato', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Sem contato', 'created_at' => now(), 'updated_at' => now()],
    ]);

    DB::table('partner_contacts')->insert([
        ['partner_id' => 1, 'name' => 'João', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = new SimpleFieldQlService;
    $fields = [
        'contato' => ['column' => 'id', 'kind' => 'relation'],
    ];

    $results = $service->applySafely(
        Partner::query(),
        'contato IS EMPTY',
        SimpleFieldQlSchema::compilerFields($fields),
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Sem contato');
});

it('parses between operator', function () {
    $lexer = new TqlLexer;
    $parser = new TqlParser;
    $ast = $parser->parse($lexer->tokenize('sale_price BETWEEN (10, 100)'));

    expect($ast['where']['op'])->toBe('BETWEEN')
        ->and($ast['where']['value']['items'])->toHaveCount(2);
});

it('parses in month operator for date fields', function () {
    $lexer = new TqlLexer;
    $parser = new TqlParser;
    $ast = $parser->parse($lexer->tokenize('birth_date IN MONTH (1)'));

    expect($ast['where']['op'])->toBe('IN MONTH')
        ->and($ast['where']['field'])->toBe('birth_date')
        ->and($ast['where']['value']['items'][0]['value'])->toBe('1');
});

it('applies in month filter on date column', function () {
    Schema::dropIfExists('partners');
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->date('birth_date')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        ['name' => 'Jan', 'birth_date' => '1990-01-15', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Mar', 'birth_date' => '1985-03-20', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = new SimpleFieldQlService;
    $fields = ['birth_date' => ['column' => 'birth_date', 'kind' => 'date']];

    $results = $service->applySafely(
        Partner::query(),
        'birth_date IN MONTH ("janeiro")',
        SimpleFieldQlSchema::compilerFields($fields),
    )->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Jan');
});

it('builds party filter schema for commercial document customer field', function () {
    $fields = CommercialDocumentTqlFields::forListContext(CommercialDocumentType::Sale);
    $schema = SimpleFieldQlSchema::build($fields);

    expect($schema['operators']['customer'] ?? [])
        ->toContain('=', 'IN', 'IS EMPTY', 'IS NOT EMPTY');

    $customerField = collect($schema['conditionFields'])->firstWhere('key', 'customer');

    expect($customerField['lookupEntity'] ?? null)->toBe('clients');
});
