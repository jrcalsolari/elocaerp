<?php

test('sino lista só não lidas e abre a caixa completa', function () {
    $bell = file_get_contents(resource_path('js/Components/NotificationBell.jsx'));
    $page = file_get_contents(resource_path('js/Pages/Notifications/Index.jsx'));

    expect($bell)->toContain('useTenantChannel')
        ->and($bell)->toContain('notifications.${userId}')
        ->and($bell)->toContain('.notification.created')
        ->and($bell)->toContain('.notification.updated')
        ->and($bell)->toContain("route('notifications.feed')")
        ->and($bell)->toContain("route('notifications.read', id)")
        ->and($bell)->toContain('Ver todas')
        ->and($bell)->toContain("route: 'notifications.index'")
        ->and($bell)->not->toContain('axios')
        ->and($bell)->not->toContain('unread: false')
        ->and($page)->toContain('Marcar como lida')
        ->and($page)->toContain('Marcar como não lida')
        ->and($page)->toContain('Não lidas')
        ->and($page)->toContain('notifications.mark-unread');
});
