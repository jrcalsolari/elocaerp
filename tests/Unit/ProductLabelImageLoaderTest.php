<?php

use App\Services\ProductLabels\ProductLabelImageLoader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('image loader lê arquivo do disco public', function () {
    Storage::fake('public');

    $path = 'labels/test.png';
    $uploaded = UploadedFile::fake()->image('test.png', 40, 40);
    Storage::disk('public')->put($path, file_get_contents($uploaded->getPathname()));

    $url = Storage::disk('public')->url($path);
    $bytes = (new ProductLabelImageLoader)->load($url);

    expect($bytes)->not->toBe('');
    expect(str_starts_with($bytes, "\x89PNG"))->toBeTrue();
});

test('image loader retorna vazio para url inválida', function () {
    $bytes = (new ProductLabelImageLoader)->load('https://example.invalid/no-image.png');

    expect($bytes)->toBe('');
});
