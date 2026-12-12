<?php

use Illuminate\Support\Facades\File;

test('workspace modal redirect só lista rotas create com overlay seguro', function () {
    $source = file_get_contents(app_path('Support/Http/WorkspaceModalRedirect.php'));

    expect($source)->toContain("'commercial.quotations.create'")
        ->and($source)->toContain("'commercial.rentals.create'")
        ->and($source)->toContain("'operation.sales.create'")
        ->and($source)->toContain("'operation.shipments.create'")
        ->and($source)->toContain('SAFE_CREATE_TARGETS')
        ->and(File::exists(resource_path('js/utils/pendingWorkspaceModal.js')))->toBeTrue()
        ->and(file_get_contents(resource_path('js/utils/pendingWorkspaceModal.js')))->toContain('export function queueWorkspaceModal');
});

test('create comercial redireciona via WorkspaceModalRedirect com flash', function () {
    $controller = file_get_contents(app_path('Http/Controllers/Commercial/CommercialDocumentController.php'));
    $redirect = file_get_contents(app_path('Support/Http/WorkspaceModalRedirect.php'));

    expect($controller)->toContain('WorkspaceModalRedirect::forCreate')
        ->and($controller)->toContain("'commercial.quotations.create'")
        ->and($controller)->toContain("'commercial.rentals.create'")
        ->and($redirect)->toContain("->with('workspace_modal'")
        ->and($redirect)->not->toContain("'_modal' =>");
});
