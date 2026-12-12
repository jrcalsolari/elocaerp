<?php

use Symfony\Component\Process\Process;

function richContent(string $expression): mixed
{
    $process = new Process(
        ['node', '--input-type=module', '-e', <<<JS
import { detectContentFormat, plainPreview, renderRichContent } from './resources/js/utils/richContent.js';
const value = {$expression};
process.stdout.write(JSON.stringify(value));
JS],
        base_path(),
    );
    $process->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

it('renders markdown notifications with emphasis lists and links', function () {
    $html = richContent(<<<'JS'
renderRichContent("## Resumo\n\nO agente **concluiu** a etapa.\n\n- conferir estoque\n- [abrir locação](/rentals/1)\n\n> aguardando retorno")
JS);

    expect($html)
        ->toContain('<strong>concluiu</strong>')
        ->toContain('<li>conferir estoque</li>')
        ->toContain('href="/rentals/1"')
        ->toContain('<blockquote')
        ->not->toContain('## Resumo');
});

it('renders html notifications and strips scripts events and unsafe urls', function () {
    $html = richContent(<<<'JS'
renderRichContent('<p onclick="alert(1)">Pedido <strong>12</strong></p><script>alert(1)</script><a href="javascript:alert(1)">clique</a><a href="https://exemplo.test/nfe">NF-e</a><img src="data:text/html,1" onerror="alert(1)" alt="foto">')
JS);

    expect($html)
        ->toContain('<p>Pedido <strong>12</strong></p>')
        ->toContain('href="https://exemplo.test/nfe"')
        ->toContain('target="_blank"')
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('onerror')
        ->not->toContain('javascript:')
        ->not->toContain('data:text/html');
});

it('keeps plain comparison text escaped', function () {
    $html = richContent('renderRichContent("Quantidade < 10 e > 2")');

    expect(richContent('detectContentFormat("Quantidade < 10 e > 2")'))->toBe('plain')
        ->and($html)->toContain('Quantidade &lt; 10 e &gt; 2')
        ->and($html)->not->toContain('<10');
});

it('previews html and markdown without raw markup', function () {
    expect(richContent('plainPreview("<p>Tom &amp; Jerry</p><script>alert(1)</script>")'))
        ->toBe('Tom & Jerry')
        ->and(richContent('plainPreview("**Pronto** para envio")'))->toBe('Pronto para envio')
        ->and(richContent('detectContentFormat("<div><p>oi</p></div>")'))->toBe('html')
        ->and(richContent('detectContentFormat("linha com `código`")'))->toBe('markdown');
});
