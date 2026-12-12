<?php

use App\Models\FieldPending;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('resolve pendência de campo altera situação', function () {
    actingAsTenantUser();

    $pendingId = withTenant(fn () => FieldPending::query()->create([
        'title' => 'Pendência teste',
        'status' => 'open',
    ])->id);

    $this->post(route('field.pendings.resolve', $pendingId))
        ->assertRedirect();

    withTenant(function () use ($pendingId) {
        $pending = FieldPending::query()->findOrFail($pendingId);
        expect($pending->resolved_at)->not->toBeNull();
    });
});
