<?php

use App\Support\PrintLayouts\PrintLayoutHtmlSanitizer;

test('sanitizer remove script e handlers de customHtml', function () {
    $html = '<div class="ok" onclick="evil()"><script>alert(1)</script><strong>Safe</strong><iframe src="x"></iframe></div>';
    $clean = PrintLayoutHtmlSanitizer::sanitize($html);

    expect($clean)->toContain('<strong>Safe</strong>')
        ->and($clean)->toContain('class="ok"')
        ->and($clean)->not->toContain('script')
        ->and($clean)->not->toContain('onclick')
        ->and($clean)->not->toContain('iframe');
});

test('sanitizer filtra propriedades css perigosas', function () {
    $css = 'color: #111; background-image: url(javascript:alert(1)); expression(alert(1)); font-size: 12pt;';
    $clean = PrintLayoutHtmlSanitizer::sanitizeStyle($css);

    expect($clean)->toContain('color:')
        ->and($clean)->toContain('font-size:')
        ->and($clean)->not->toContain('javascript')
        ->and($clean)->not->toContain('expression');
});
