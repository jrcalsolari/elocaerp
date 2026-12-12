<?php

use App\Models\Partner;
use App\Support\Http\KanbanListBuilder;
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
        $table->decimal('amount', 12, 2)->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        ['name' => 'Aberto 1', 'status' => 'open', 'amount' => 10, 'created_at' => now(), 'updated_at' => now()],
        ['name' => 'Aberto 2', 'status' => 'open', 'amount' => 20, 'created_at' => now()->subMinute(), 'updated_at' => now()],
        ['name' => 'Aberto 3', 'status' => 'open', 'amount' => 5, 'created_at' => now()->subMinutes(2), 'updated_at' => now()],
        ['name' => 'Andamento', 'status' => 'in_progress', 'amount' => 40, 'created_at' => now()->subMinutes(3), 'updated_at' => now()],
        ['name' => 'Cancelado', 'status' => 'cancelled', 'amount' => 7, 'created_at' => now()->subMinutes(4), 'updated_at' => now()],
    ]);
});

function kanbanStatuses(): array
{
    return [
        ['key' => 'open', 'label' => 'Aberto', 'color' => 'blue'],
        ['key' => 'in_progress', 'label' => 'Em andamento', 'color' => 'indigo'],
        ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'red', 'terminal' => true],
    ];
}

it('agrupa registros por situação com contagem e totais do conjunto filtrado', function () {
    $board = KanbanListBuilder::make(
        Partner::query(),
        Request::create('/', 'GET'),
        kanbanStatuses(),
        moneyColumns: ['amount' => 'Valor'],
    );

    expect($board['columns'])->toHaveCount(3)
        ->and($board['columns'][0]['key'])->toBe('open')
        ->and($board['columns'][0]['count'])->toBe(3)
        ->and($board['columns'][0]['sums']['amount'])->toBe(35.0)
        ->and($board['columns'][0]['items'])->toHaveCount(3)
        ->and($board['columns'][0]['has_more'])->toBeFalse()
        ->and($board['columns'][1]['count'])->toBe(1)
        ->and($board['columns'][2]['terminal'])->toBeTrue()
        ->and($board['columns'][2]['count'])->toBe(1);
});

it('respeita o filtro da query ao agrupar', function () {
    $board = KanbanListBuilder::make(
        Partner::query()->where('name', 'like', 'Aberto%'),
        Request::create('/', 'GET'),
        kanbanStatuses(),
        moneyColumns: ['amount' => 'Valor'],
    );

    expect($board['columns'][0]['count'])->toBe(3)
        ->and($board['columns'][1]['count'])->toBe(0)
        ->and($board['columns'][1]['items'])->toHaveCount(0)
        ->and($board['columns'][2]['count'])->toBe(0);
});

it('sinaliza has_more e respeita kanban_more por coluna', function () {
    $limited = KanbanListBuilder::make(
        Partner::query(),
        Request::create('/', 'GET'),
        kanbanStatuses(),
        defaultLimit: 2,
    );

    expect($limited['columns'][0]['items'])->toHaveCount(2)
        ->and($limited['columns'][0]['count'])->toBe(3)
        ->and($limited['columns'][0]['has_more'])->toBeTrue();

    $expanded = KanbanListBuilder::make(
        Partner::query(),
        Request::create('/', 'GET', ['kanban_more' => ['open' => 40]]),
        kanbanStatuses(),
        defaultLimit: 2,
    );

    expect($expanded['columns'][0]['items'])->toHaveCount(3)
        ->and($expanded['columns'][0]['has_more'])->toBeFalse()
        ->and($expanded['columns'][1]['items'])->toHaveCount(1);
});

it('split devolve kanban só no modo kanban e tabela no modo padrão', function () {
    $kanban = KanbanListBuilder::split(
        Request::create('/', 'GET', ['view' => 'kanban']),
        Partner::query(),
        kanbanStatuses(),
        ['name', 'created_at'],
        moneyColumns: ['amount' => 'Valor'],
    );

    expect($kanban['view'])->toBe('kanban')
        ->and($kanban['kanban']['columns'])->toHaveCount(3)
        ->and($kanban['items']->total())->toBe(5)
        ->and($kanban['items']->items())->toHaveCount(0);

    $table = KanbanListBuilder::split(
        Request::create('/', 'GET'),
        Partner::query(),
        kanbanStatuses(),
        ['name', 'created_at'],
        'name',
        'asc',
    );

    expect($table['view'])->toBe('table')
        ->and($table['kanban'])->toBeNull()
        ->and($table['items']->count())->toBe(5);
});

it('resolve view e inclui view nos filters da listagem', function () {
    expect(KanbanListBuilder::view(Request::create('/', 'GET')))->toBe('table')
        ->and(KanbanListBuilder::isKanban(Request::create('/', 'GET', ['view' => 'kanban'])))->toBeTrue();

    $filters = ListQuery::filters(Request::create('/', 'GET', ['view' => 'kanban']));

    expect($filters['view'])->toBe('kanban');
});
