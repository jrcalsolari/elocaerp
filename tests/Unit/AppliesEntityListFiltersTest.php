<?php

use App\Models\Partner;
use App\Support\Http\AppliesEntityListFilters;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::dropIfExists('partners');
    Schema::create('partners', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('document')->nullable();
        $table->string('document_digits')->nullable();
        $table->string('phone')->nullable();
        $table->string('phone_digits')->nullable();
        $table->string('email')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Partner::query()->insert([
        [
            'name' => 'Cliente Máscara',
            'document' => '309.290.368-40',
            'document_digits' => '30929036840',
            'phone' => '(14) 99800-1207',
            'phone_digits' => '14998001207',
            'email' => 'a@test.com',
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);
});

test('busca por documento encontra parceiro sem máscara via document_digits', function () {
    $query = Partner::query();
    AppliesEntityListFilters::applySimpleSearch(
        $query,
        Request::create('/', 'GET', ['search' => '30929036840']),
        ['name', 'email', 'document'],
        ['document_digits'],
    );

    expect($query->count())->toBe(1)
        ->and($query->value('name'))->toBe('Cliente Máscara');
});

test('busca por telefone encontra parceiro sem máscara via phone_digits', function () {
    $query = Partner::query();
    AppliesEntityListFilters::applySimpleSearch(
        $query,
        Request::create('/', 'GET', ['search' => '14998001207']),
        ['name', 'email', 'document', 'phone', 'whatsapp'],
        ['document_digits', 'phone_digits', 'whatsapp_digits'],
    );

    expect($query->count())->toBe(1)
        ->and($query->value('name'))->toBe('Cliente Máscara');
});
