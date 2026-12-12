<?php

use App\Models\Partner;
use App\Support\Http\ListQuery;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::dropIfExists('partners');
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('status')->default('active');
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        ['name' => 'Charlie', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Alpha', 'status' => 'active', 'created_at' => now()->subDay(), 'updated_at' => now()],
        ['name' => 'Bravo', 'status' => 'inactive', 'created_at' => now()->subDays(2), 'updated_at' => now()],
    ]);
});

it('applies default sort when request has no sort params', function () {
    $query = Partner::query();
    ListQuery::applySort($query, Request::create('/', 'GET'), ['name', 'created_at'], 'name', 'asc');

    expect($query->pluck('name')->all())->toBe(['Alpha', 'Bravo', 'Charlie']);
});

it('sorts by requested column and direction', function () {
    $query = Partner::query();
    ListQuery::applySort(
        $query,
        Request::create('/', 'GET', ['sort' => 'name', 'direction' => 'desc']),
        ['name', 'created_at'],
        'name',
        'asc',
    );

    expect($query->pluck('name')->all())->toBe(['Charlie', 'Bravo', 'Alpha']);
});

it('ignores sort columns outside whitelist', function () {
    $query = Partner::query()->whereIn('name', ['Alpha', 'Bravo', 'Charlie']);
    ListQuery::applySort(
        $query,
        Request::create('/', 'GET', ['sort' => 'id', 'direction' => 'desc']),
        ['name', 'created_at'],
        'created_at',
        'desc',
    );

    expect($query->pluck('name')->all())->toBe(['Charlie', 'Alpha', 'Bravo']);
});

it('paginates with query string preserved', function () {
    $request = Request::create('/', 'GET', [
        'sort' => 'name',
        'direction' => 'asc',
        'page' => 2,
        'per_page' => 5,
    ]);
    app()->instance('request', $request);

    Partner::query()->insert([
        ['name' => 'Delta', 'status' => 'active', 'created_at' => now()->subDays(3), 'updated_at' => now()],
        ['name' => 'Echo', 'status' => 'active', 'created_at' => now()->subDays(4), 'updated_at' => now()],
        ['name' => 'Foxtrot', 'status' => 'active', 'created_at' => now()->subDays(5), 'updated_at' => now()],
    ]);

    $paginator = ListQuery::paginate(
        Partner::query()->whereIn('name', ['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot']),
        $request,
        ['name'],
        'name',
        'asc',
    );

    expect($paginator->items())->toHaveCount(1)
        ->and($paginator->currentPage())->toBe(2)
        ->and($paginator->perPage())->toBe(5)
        ->and($paginator->first()->name)->toBe('Foxtrot')
        ->and($paginator->url(2))->toContain('sort=name')
        ->and($paginator->url(2))->toContain('direction=asc')
        ->and($paginator->url(2))->toContain('per_page=5');
});

it('rejects per_page values outside the allowed options', function () {
    $request = Request::create('/', 'GET', ['per_page' => 15]);

    expect(ListQuery::resolvePerPage($request))->toBe(10);
});

it('builds filters with pagination and extra params', function () {
    $filters = ListQuery::filters(
        Request::create('/', 'GET', [
            'sort' => 'name',
            'direction' => 'desc',
            'page' => 3,
            'search' => 'Silva',
        ]),
        ['search' => 'Silva', 'tql' => ''],
    );

    expect($filters)->toMatchArray([
        'sort' => 'name',
        'direction' => 'desc',
        'page' => 3,
        'per_page' => 10,
        'search' => 'Silva',
        'tql' => '',
    ]);
});
