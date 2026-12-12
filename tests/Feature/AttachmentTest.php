<?php

use App\Models\Attachment;
use App\Models\Partner;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('public');
});

test('usuário autenticado pode enviar fotos de produto arrastando arquivos', function () {
    actingAsTenantUser();

    $product = withTenant(fn () => Product::query()->first());

    $this->post(route('products.attachments.store', $product), [
        'collection' => 'photos',
        'files' => [
            UploadedFile::fake()->image('catalogo-frente.jpg', 200, 200),
            UploadedFile::fake()->image('catalogo-lado.png', 200, 200),
        ],
    ])->assertRedirect();

    withTenant(function () use ($product) {
        $attachments = $product->attachments()->get();
        expect($attachments)->toHaveCount(2);
        expect($attachments->first()->collection)->toBe('photos');
        expect($attachments->first()->filename)->toBe('catalogo-frente.jpg');
        expect($attachments->first()->url)->not->toBeEmpty();
        Storage::disk($attachments->first()->disk)->assertExists($attachments->first()->path);
    });
});

test('usuário autenticado pode renomear anexo pelo nome', function () {
    actingAsTenantUser();

    $attachment = withTenant(function () {
        $product = Product::query()->first();

        return $product->attachments()->create([
            'disk' => 'public',
            'path' => 'products/demo.jpg',
            'filename' => 'demo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1200,
            'collection' => 'photos',
        ]);
    });

    $this->patch(route('attachments.update', $attachment), [
        'filename' => 'fachada-principal.jpg',
    ])->assertRedirect();

    withTenant(fn () => expect($attachment->fresh()->filename)->toBe('fachada-principal.jpg'));
});

test('renomear sem extensão preserva a extensão original', function () {
    actingAsTenantUser();

    $attachment = withTenant(function () {
        $product = Product::query()->first();

        return $product->attachments()->create([
            'disk' => 'public',
            'path' => 'products/demo.jpg',
            'filename' => 'demo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1200,
            'collection' => 'photos',
        ]);
    });

    $this->patch(route('attachments.update', $attachment), [
        'filename' => 'fachada-principal',
    ])->assertRedirect();

    withTenant(fn () => expect($attachment->fresh()->filename)->toBe('fachada-principal.jpg'));
});

test('usuário autenticado pode remover anexo', function () {
    actingAsTenantUser();

    $attachment = withTenant(function () {
        $product = Product::query()->first();
        Storage::disk('public')->put('products/remover.jpg', 'fake');

        return $product->attachments()->create([
            'disk' => 'public',
            'path' => 'products/remover.jpg',
            'filename' => 'remover.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 10,
            'collection' => 'photos',
        ]);
    });

    $this->delete(route('attachments.destroy', $attachment))->assertRedirect();

    withTenant(function () use ($attachment) {
        expect(Attachment::query()->find($attachment->id))->toBeNull();
        Storage::disk('public')->assertMissing('products/remover.jpg');
    });
});

test('usuário autenticado pode enviar documentos de parceiro', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $this->post(route('partners.attachments.store', $partner), [
        'collection' => 'documents',
        'files' => [UploadedFile::fake()->create('contrato.pdf', 120, 'application/pdf')],
    ])->assertRedirect();

    withTenant(function () use ($partner) {
        $attachment = $partner->attachments()->first();
        expect($attachment)->not->toBeNull();
        expect($attachment->collection)->toBe('documents');
        expect($attachment->filename)->toBe('contrato.pdf');
        expect($attachment->is_pdf)->toBeTrue();
    });
});
