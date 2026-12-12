<?php

test('partial reload usa POST inertia.workspace sem scrub global na barra', function () {
    $partial = file_get_contents(resource_path('js/utils/workspacePartialVisit.js'));
    $modal = file_get_contents(resource_path('js/hooks/useWorkspaceModal.js'));
    $urlUtil = file_get_contents(resource_path('js/utils/workspaceTabUrl.js'));
    $host = file_get_contents(resource_path('js/Components/WorkspaceTabPageHost.jsx'));
    $tabs = file_get_contents(resource_path('js/contexts/WorkspaceTabsContext.jsx'));
    $link = file_get_contents(resource_path('js/utils/commercialDocumentLink.js'));
    $redirect = file_get_contents(app_path('Support/Http/WorkspaceModalRedirect.php'));
    $css = file_get_contents(resource_path('css/app.css'));

    $tabUrl = file_get_contents(resource_path('js/utils/workspaceTabUrl.js'));

    expect($tabUrl)->toContain('construtorPublishedPageTabKey')
        ->and($tabUrl)->toContain('construtor.page.');

    expect($partial)->toContain('inertia.workspace')
        ->and($partial)->toContain('X-Workspace-Visible-Url')
        ->and($partial)->toContain('preserveUrl: true')
        ->and($partial)->not->toContain('scrubWorkspaceUrl')
        ->and($modal)->toContain('consumeLegacyWorkspaceQuery')
        ->and($modal)->not->toContain('scrubWorkspaceUrl')
        ->and($urlUtil)->toContain('workspacePathname')
        ->and($urlUtil)->toContain('compactListQuery')
        ->and($urlUtil)->not->toContain('scrubWorkspaceUrl')
        ->and($host)->toContain('window.location.pathname')
        ->and($host)->not->toContain('window.location.search')
        ->and($host)->toContain('tabKey: `construtor.page.${pageProps.page.slug}`')
        ->and($host)->toContain('pageProps.page.menu_label')
        ->and($tabs)->toContain('workspacePathname')
        ->and($tabs)->not->toContain('scrubWorkspaceUrl')
        ->and($link)->toContain('openCommercialDocument')
        ->and($link)->toContain('queueWorkspaceModal')
        ->and($link)->toContain('commercialDocumentTarget')
        ->and($redirect)->toContain('workspace_modal')
        ->and($redirect)->toContain('->route($indexRoute)')
        ->and($css)->toContain('[data-workspace-tab]:not(.hidden) [data-kanban-board]')
        ->and($css)->toContain('[data-workspace-tab]:not(.hidden) [data-construtor-studio]');
});

test('nenhum partial reload expõe _modal via router.reload data', function () {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(resource_path('js')),
    );

    $violations = [];

    foreach ($files as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.jsx')) {
            continue;
        }

        $path = $file->getPathname();
        $contents = file_get_contents($path);

        if ($contents === false) {
            continue;
        }

        if (preg_match('/router\.reload\s*\(\s*\{[^}]*data:\s*\{[^}]*_modal/s', $contents)) {
            $violations[] = str_replace(resource_path('js/'), '', $path);
        }
    }

    expect($violations)->toBeEmpty('Use reloadModalProps/reloadListData (POST inertia.workspace). Violations: '.implode(', ', $violations));
});
