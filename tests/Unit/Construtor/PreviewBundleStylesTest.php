<?php

use Illuminate\Support\Facades\Process;

it('scopes generated page utilities so they cannot restyle the app shell', function () {
    $css = <<<'CSS'
.flex { display: flex }
.space-y-6 > :not([hidden]) ~ :not([hidden]) { margin-top: 1.5rem }
@media (min-width: 1024px) {
  .lg\:grid-cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)) }
}
@keyframes spin { from { transform: rotate(0deg) } to { transform: rotate(360deg) } }
CSS;

    $payload = json_encode($css, JSON_THROW_ON_ERROR);
    $script = <<<JS
import { scopePageCss, styleInjectorSource } from './scripts/construtor-preview-bundle.mjs';
const css = {$payload};
const scoped = scopePageCss(css);
const source = styleInjectorSource(css);
const failures = [];
if (!scoped.includes('[data-construtor-page-root] .flex')) failures.push('flex');
if (!scoped.includes('[data-construtor-page-root] .space-y-6')) failures.push('space');
if (!scoped.includes('[data-construtor-page-root] .lg\\\\:grid-cols-2')) failures.push('media');
if (scoped.includes('[data-construtor-page-root] from') || scoped.includes('[data-construtor-page-root] to')) failures.push('keyframes');
if (!source.includes('__releaseConstrutorPageStyles')) failures.push('release');
if (!source.includes('[data-construtor-page-root] .flex')) failures.push('injector');
if (failures.length) {
  console.error(failures.join(','));
  process.exit(1);
}
JS;

    $result = Process::path(base_path())->run([
        'node',
        '--input-type=module',
        '-e',
        $script,
    ]);

    expect($result->successful())->toBeTrue($result->errorOutput().$result->output());
});
