<?php

/**
 * Estáticos do onboarding vão para o S3/CloudFront via `website.assets` (`/images/*`), não no pacote Lambda.
 *
 * @see serverless.yml constructs.website.assets
 */
it('includes onboarding images under public/images for serverless website.assets', function () {
    $relativePaths = [
        'images/onboarding-promo/construtor.jpg',
        'images/onboarding-promo/agents.jpg',
        'images/onboarding-promo/implanter.jpg',
        'images/onboarding-tours/construtor-flow.svg',
        'images/onboarding-tours/implanter-flow.svg',
        'images/onboarding-tours/agents-flow.svg',
        'images/onboarding-tours/agents-map.svg',
    ];

    foreach ($relativePaths as $path) {
        expect(public_path($path))->toBeFile("Missing public/{$path} — required for CloudFront /images/* deploy.");
    }
});

it('parses onboarding tour svgs as valid xml without encoding errors', function () {
    foreach (glob(public_path('images/onboarding-tours/*.svg')) as $absolutePath) {
        $contents = file_get_contents($absolutePath);
        expect($contents)->not->toBeFalse();

        $document = @simplexml_load_string($contents);
        expect($document)->not->toBeFalse('Invalid or non-UTF-8 SVG: '.basename($absolutePath));
    }
});
