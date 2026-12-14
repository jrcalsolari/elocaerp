<?php

use Symfony\Component\Finder\Finder;

/**
 * Convenção: todo ponto do app que chama um provedor de IA declara a origem do uso (AiUsageContext::scope)
 * para o log de consumo. Os arquivos da lista herdam a origem de quem os chama e por isso ficam de fora.
 */
test('todo ponto de entrada de IA declara a origem do uso', function () {
    $inheritOrigin = [
        'app/Ai/Runtime/AgentKernel.php',
        'app/Ai/Runtime/UnfulfilledAnnouncementGuard.php',
        'app/Construtor/Tools/Agent/InvestigateDataTool.php',
    ];

    $missing = collect(Finder::create()->files()->in(base_path('app'))->name('*.php'))
        ->map(fn ($file) => ['path' => 'app/'.str_replace('\\', '/', $file->getRelativePathname()), 'code' => $file->getContents()])
        ->reject(fn (array $file) => str_starts_with($file['path'], 'app/Ai/Agents/') || in_array($file['path'], $inheritOrigin, true))
        ->filter(fn (array $file) => preg_match('/->(prompt|stream|broadcastNow|broadcastOnQueue)\(|Transcription::|Embeddings::|Reranking::|api\.openai\.com|text-to-speech/', $file['code']) === 1)
        ->reject(fn (array $file) => str_contains($file['code'], 'AiUsageContext::'))
        ->pluck('path')
        ->values()
        ->all();

    expect($missing)->toBe([]);
});
