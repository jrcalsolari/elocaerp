<?php

declare(strict_types=1);

namespace App\Construtor\Tools\Agent;

use App\Construtor\Catalog\ComponentCatalog;
use App\Construtor\Tools\Agent\Concerns\RunsInAgentTurn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Documentação viva do kit: assinatura de props e JSDoc lidos do próprio arquivo do componente,
 * mais as notas de contrato do catálogo quando existirem. Nunca fica desatualizada em relação ao código.
 */
class GetComponentDocsTool implements Tool
{
    use RunsInAgentTurn;

    /** @var array<string, string> */
    public const UTILITIES = [
        'apiV1Client' => '@/utils/apiV1Client — requestApi, loadAllPages, normalizeListResponse, paginatorFromListResponse, unwrapApiRecord, filtersToQuery',
        'construtorDataQuality' => '@/utils/construtorDataQuality — safeLabel, topNWithOthers, groupByPeriod',
        'money' => '@/utils/money — formatação de moeda',
        'datetime' => '@/utils/datetime — formatação de datas',
        'construtorOpenUrl' => '@/utils/construtorOpenUrl — abrir telas/URLs permitidas',
    ];

    public function description(): Stringable|string
    {
        return 'Mostra a documentação real de componentes do kit ou utilitários: import, props (lidas do código-fonte), comentários e notas de uso. '
            .'Ex.: names=["CompactFormModal","TextInput","SearchSelect"] ou ["apiV1Client"].';
    }

    public function handle(Request $request): Stringable|string
    {
        $names = array_slice(array_values(array_filter(array_map('trim', (array) ($request['names'] ?? [])))), 0, 8);

        if ($names === []) {
            return $this->json(['error' => 'Informe names (até 8).']);
        }

        $this->run->step('GetComponentDocsTool', 'Lendo a documentação de '.implode(', ', $names));
        $index = $this->index();
        $contracts = $this->contractNotes();
        $docs = [];

        foreach ($names as $name) {
            $key = strtolower(basename(str_replace('@/', '', $name)));
            $file = $index[$key] ?? null;

            if ($file === null) {
                $docs[$name] = ['error' => 'Não encontrado. Use ListComponentsTool para ver os nomes.'];

                continue;
            }

            $source = (string) file_get_contents($file['file']);
            $docs[$name] = array_filter([
                'import' => $file['import'],
                'notes' => $contracts[strtolower($name)] ?? null,
                'doc' => $this->leadingDoc($source),
                'signatures' => $this->signatures($source),
            ]);
        }

        return $this->json(['docs' => $docs]);
    }

    /**
     * @return array<string, array{file: string, import: string}>
     */
    private function index(): array
    {
        $index = [];

        foreach (ComponentCatalog::scan() as $item) {
            if ($item['tier'] === 'shell') {
                continue;
            }

            $index[strtolower(basename($item['import']))] ??= [
                'file' => base_path('resources/js/Components/'.$item['path']),
                'import' => $item['import'],
            ];
        }

        foreach (array_keys(self::UTILITIES) as $utility) {
            $index[strtolower($utility)] = [
                'file' => base_path("resources/js/utils/{$utility}.js"),
                'import' => "@/utils/{$utility}",
            ];
        }

        return array_filter($index, fn (array $entry) => is_file($entry['file']));
    }

    /**
     * Parágrafos "**Nome** — …" do catálogo (contratos e armadilhas conhecidas).
     *
     * @return array<string, string>
     */
    private function contractNotes(): array
    {
        preg_match_all('/^\*\*([A-Za-z]+)\*\*\s+—\s+(.+?)(?=^\*\*[A-Za-z]+\*\*\s+—|^#|\z)/msu', ComponentCatalog::toPrompt(), $matches, PREG_SET_ORDER);
        $notes = [];

        foreach ($matches as $match) {
            $notes[strtolower($match[1])] = trim($match[2]);
        }

        return $notes;
    }

    private function leadingDoc(string $source): ?string
    {
        // Prefere os docblocks que documentam exports (o componente em si), não helpers internos.
        preg_match_all('#/\*\*((?:(?!\*/).)*)\*/\s*export\b#s', $source, $exported);
        $blocks = $exported[1] ?? [];

        if ($blocks === [] && preg_match_all('#/\*\*(.*?)\*/#s', $source, $any) > 0) {
            $blocks = $any[1];
        }

        if ($blocks === []) {
            return null;
        }

        $text = implode("\n", array_map(
            fn (string $block) => trim(preg_replace('/^\s*\*\s?/m', '', $block) ?? $block),
            array_slice($blocks, 0, 3),
        ));

        return mb_strimwidth($text, 0, 1500, '…');
    }

    /**
     * Assinaturas exportadas (function/forwardRef/const) com a desestruturação de props.
     *
     * @return list<string>
     */
    private function signatures(string $source): array
    {
        $patterns = [
            '/export\s+(?:default\s+)?(?:async\s+)?function\s+\w*\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/s',
            '/export\s+default\s+forwardRef\(\s*function\s+\w*\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/s',
            '/export\s+const\s+\w+\s*=\s*(?:forwardRef\()?\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)\s*=>/s',
        ];
        $signatures = [];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $source, $found) > 0) {
                foreach ($found[0] as $signature) {
                    $signatures[] = mb_strimwidth(preg_replace('/\s+/', ' ', $signature) ?? $signature, 0, 900, '…');
                }
            }
        }

        return array_slice(array_values(array_unique($signatures)), 0, 12);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'names' => $schema->array()->items($schema->string())->description('Nomes de componentes ou utilitários (até 8).')->required(),
        ];
    }
}
