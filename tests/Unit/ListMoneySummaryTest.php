<?php

use App\Support\Http\ListMoneySummary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

if (! class_exists(ListMoneySummaryItem::class)) {
    class ListMoneySummaryItem extends Model
    {
        protected $table = 'list_money_summary_items';

        public $timestamps = false;

        protected $guarded = [];
    }
}

beforeEach(function () {
    Schema::dropIfExists('list_money_summary_items');
    Schema::create('list_money_summary_items', function (Blueprint $table) {
        $table->id();
        $table->decimal('subtotal', 12, 2);
        $table->decimal('discount', 12, 2)->default(0);
        $table->decimal('total', 12, 2);
        $table->string('status')->default('open');
    });

    ListMoneySummaryItem::query()->insert([
        ['subtotal' => 100, 'discount' => 10, 'total' => 90, 'status' => 'open'],
        ['subtotal' => 50, 'discount' => 0, 'total' => 50, 'status' => 'open'],
        ['subtotal' => 200, 'discount' => 20, 'total' => 180, 'status' => 'cancelled'],
    ]);
});

it('soma colunas monetárias do conjunto filtrado', function () {
    $summary = ListMoneySummary::make(
        ListMoneySummaryItem::query()->where('status', 'open'),
        [
            'subtotal' => 'Subtotal',
            'discount' => 'Desconto',
            'total' => 'Total',
        ],
        'orçamentos',
    );

    expect($summary['count'])->toBe(2)
        ->and($summary['count_label'])->toBe('orçamentos')
        ->and($summary['columns']['subtotal']['value'])->toBe(150.0)
        ->and($summary['columns']['discount']['value'])->toBe(10.0)
        ->and($summary['columns']['total']['value'])->toBe(140.0)
        ->and($summary['columns']['total']['label'])->toBe('Total');
});

it('devolve zero quando a listagem filtrada está vazia', function () {
    $summary = ListMoneySummary::make(
        ListMoneySummaryItem::query()->where('status', 'missing'),
        ['total' => 'Total'],
        'registros',
    );

    expect($summary['count'])->toBe(0)
        ->and($summary['columns']['total']['value'])->toBe(0.0);
});

it('rejeita identificador de coluna inválido', function () {
    ListMoneySummary::make(
        ListMoneySummaryItem::query(),
        ['total; drop table' => 'Total'],
    );
})->throws(InvalidArgumentException::class);
