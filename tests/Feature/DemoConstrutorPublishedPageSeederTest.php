<?php

use App\Enums\ConstrutorPageStatus;
use App\Models\ConstrutorPage;
use Database\Seeders\Demo\DemoConstrutorPublishedPageSeeder;

beforeEach(function () {
    actingAsTenantUser();
});

it('seeds idempotent published OS and field dashboard for demo', function () {
    $this->seed(DemoConstrutorPublishedPageSeeder::class);
    $this->seed(DemoConstrutorPublishedPageSeeder::class);

    $page = ConstrutorPage::query()->where('slug', DemoConstrutorPublishedPageSeeder::SLUG)->first();

    expect($page)->not->toBeNull()
        ->and($page->status)->toBe(ConstrutorPageStatus::Published)
        ->and($page->menu_label)->toBe('O.S. e Campo')
        ->and($page->files()->exists())->toBeTrue();
});

it('exposes seeded page on construtorMenu after publish', function () {
    $this->seed(DemoConstrutorPublishedPageSeeder::class);

    $this->get(route('cockpit.index'))
        ->assertOk()
        ->assertInertia(fn ($inertia) => $inertia
            ->where('construtorMenu', fn ($menu) => collect($menu)->contains(
                fn ($entry) => ($entry['slug'] ?? null) === DemoConstrutorPublishedPageSeeder::SLUG
                    && ($entry['label'] ?? '') === 'O.S. e Campo',
            )));

    $this->get(route('construtor.pages.show', DemoConstrutorPublishedPageSeeder::SLUG))->assertOk();
});
