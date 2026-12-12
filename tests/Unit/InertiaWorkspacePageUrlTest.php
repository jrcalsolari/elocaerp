<?php

use App\Http\Controllers\InertiaWorkspaceController;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

test('inertia workspace remove query string da url na resposta parcial', function () {
    $controller = new InertiaWorkspaceController;
    $normalize = new ReflectionMethod($controller, 'normalizeInertiaPageUrl');
    $normalize->setAccessible(true);

    $browser = Request::create('http://demo.localhost/inertia/workspace', 'POST');
    $browser->headers->set('X-Inertia', 'true');
    $browser->headers->set('Referer', 'http://demo.localhost/platform/report-hub');
    $browser->headers->set('X-Workspace-Visible-Url', '/platform/report-hub');

    $payload = json_encode([
        'component' => 'Platform/ReportHub/Index',
        'props' => [],
        'url' => '/platform/report-hub?_modal=report&_record=cadastros.clientes&search=foo',
        'version' => 'test',
    ], JSON_THROW_ON_ERROR);

    $response = new Response($payload, 200, ['X-Inertia' => 'true']);

    /** @var Response $normalized */
    $normalized = $normalize->invoke($controller, $response, $browser);

    $decoded = json_decode($normalized->getContent(), true, 512, JSON_THROW_ON_ERROR);

    expect($decoded['url'])->toBe('http://demo.localhost/platform/report-hub');
});
