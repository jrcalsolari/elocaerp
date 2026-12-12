<?php

namespace App\Ai\Support\Knowledge;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Base de conhecimento funcional do ERP para a GIA.
 *
 * Fontes: o menu lateral real (resources/js/config/routeTabs.js) para "onde fica" e os documentos
 * funcionais de docs/ (glossário, regras, estados, fluxos, telas) para "como funciona / como faço".
 * Busca lexical BM25 sobre seções, sem acento e com radical simples; o índice é cacheado pela data dos arquivos.
 */
final class ErpKnowledgeBase
{
    private const STOPWORDS = [
        'a', 'o', 'as', 'os', 'um', 'uma', 'de', 'da', 'do', 'das', 'dos', 'e', 'em', 'no', 'na', 'nos', 'nas', 'para', 'por', 'com',
        'como', 'que', 'qual', 'quais', 'onde', 'quando', 'eu', 'meu', 'minha', 'se', 'ao', 'aos', 'ou', 'ser', 'faco', 'fazer', 'posso',
        'tem', 'ter', 'sistema', 'erp', 'gia', 'me', 'isso', 'esse', 'essa', 'este', 'esta', 'sobre', 'mais', 'muito', 'sao', 'e',
    ];

    /**
     * Sinônimos do domínio: palavra do usuário (sem acento) → termos usados no ERP.
     */
    private const SYNONYMS = [
        'devolver' => 'retorno devolucao', 'devolucao' => 'retorno', 'devolvido' => 'retorno', 'retornar' => 'retorno',
        'alugar' => 'locacao', 'aluguel' => 'locacao', 'alugado' => 'locacao', 'locado' => 'locacao', 'locar' => 'locacao', 'contrato' => 'locacao contrato',
        'status' => 'estado status transicao', 'situacao' => 'estado status', 'situacoes' => 'estado status',
        'cadastrar' => 'cadastro criar', 'cadastro' => 'cadastro criar', 'criar' => 'cadastro criar', 'incluir' => 'cadastro criar',
        'nota' => 'fiscal nfe nfse', 'nf' => 'fiscal nfe', 'nfe' => 'fiscal nfe', 'emitir' => 'emissao fiscal',
        'boleto' => 'cobranca boleto cnab', 'cobrar' => 'cobranca faturamento', 'faturar' => 'faturamento cobranca',
        'chamado' => 'chamado ticket atendimento', 'ticket' => 'chamado atendimento', 'sla' => 'sla prazo chamado',
        'cliente' => 'parceiro cliente', 'fornecedor' => 'parceiro fornecedor', 'vendedor' => 'representante vendedor',
        'enviar' => 'envio expedicao', 'entregar' => 'envio entrega', 'reservar' => 'reserva disponibilidade',
        'pagar' => 'pagar titulo baixa', 'receber' => 'receber titulo baixa', 'baixar' => 'baixa liquidacao',
        'tecnico' => 'tecnico campo visita', 'visita' => 'visita campo', 'equipamento' => 'equipamento bem ativo serial',
        'estoque' => 'estoque saldo movimentacao', 'orcamento' => 'orcamento proposta cotacao',
        'etapa' => 'etapa estado status fluxo', 'etapas' => 'etapa estado status fluxo', 'fase' => 'estado status etapa',
    ];

    /**
     * @return array{menu: list<string>, sections: list<array{source: string, title: string, excerpt: string, score: float}>}
     */
    public function search(string $query, int $limit = 4): array
    {
        $index = $this->index();
        $terms = array_values(array_unique($this->terms($this->expand($query))));

        if ($terms === []) {
            return ['menu' => [], 'sections' => []];
        }

        $menu = [];

        foreach ($index['menu'] as $entry) {
            $entryTerms = $this->terms($entry);
            $hits = count(array_intersect($terms, $entryTerms));

            if ($hits > 0) {
                $menu[$entry] = $hits;
            }
        }

        arsort($menu);

        $scored = [];
        $documentCount = max(count($index['sections']), 1);
        $averageLength = max(array_sum(array_column($index['sections'], 'length')) / $documentCount, 1);

        foreach ($index['sections'] as $position => $section) {
            $score = 0.0;

            foreach ($terms as $term) {
                $frequency = ($section['tf'][$term] ?? 0) + 3 * ($section['title_tf'][$term] ?? 0);

                if ($frequency === 0) {
                    continue;
                }

                $documentFrequency = $index['df'][$term] ?? 1;
                $idf = log(1 + ($documentCount - $documentFrequency + 0.5) / ($documentFrequency + 0.5));
                $score += $idf * ($frequency * 2.2) / ($frequency + 1.2 * (0.25 + 0.75 * $section['length'] / $averageLength));
            }

            if ($score > 0) {
                $scored[$position] = $score;
            }
        }

        arsort($scored);

        $sections = [];

        foreach (array_slice($scored, 0, $limit, true) as $position => $score) {
            $section = $index['sections'][$position];
            $sections[] = [
                'source' => $section['source'],
                'title' => $section['title'],
                'excerpt' => Str::limit($section['text'], 1800),
                'score' => round($score, 2),
            ];
        }

        return ['menu' => array_slice(array_keys($menu), 0, 8), 'sections' => $sections];
    }

    private function expand(string $query): string
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($query))) ?: [];
        $extra = array_filter(array_map(fn (string $word) => self::SYNONYMS[$word] ?? null, $words));

        return trim($query.' '.implode(' ', $extra));
    }

    /**
     * @return array{menu: list<string>, sections: list<array<string, mixed>>, df: array<string, int>}
     */
    private function index(): array
    {
        $files = array_filter([
            config('ai_assistant.knowledge.menu_file'),
            config('ai_assistant.knowledge.partner_roles_file'),
            ...(array) config('ai_assistant.knowledge.docs', []),
        ]);
        $signature = md5(implode('|', array_map(fn (string $file) => $file.':'.(@filemtime(base_path($file)) ?: 0), $files)));

        return Cache::rememberForever("ai:erp-knowledge:{$signature}", function () {
            $sections = [];

            foreach ((array) config('ai_assistant.knowledge.docs', []) as $file) {
                array_push($sections, ...$this->sectionsFrom($file));
            }

            $documentFrequency = [];

            foreach ($sections as $section) {
                foreach (array_keys($section['tf'] + $section['title_tf']) as $term) {
                    $documentFrequency[$term] = ($documentFrequency[$term] ?? 0) + 1;
                }
            }

            return ['menu' => $this->menuEntries(), 'sections' => $sections, 'df' => $documentFrequency];
        });
    }

    /**
     * Caminhos do menu lateral, ex.: "Cadastros › Produtos › Equipamentos".
     *
     * @return list<string>
     */
    public function menuEntries(): array
    {
        return array_values(array_unique(array_column($this->menuItems(), 'path')));
    }

    /**
     * Itens do menu lateral com a rota de cada tela.
     *
     * @return list<array{path: string, label: string, route: string, icon: string|null}>
     */
    public function menuItems(): array
    {
        $path = base_path((string) config('ai_assistant.knowledge.menu_file'));

        if (! is_file($path)) {
            return [];
        }

        $source = (string) file_get_contents($path);
        $start = strpos($source, 'export const sidebarMenu');

        if ($start === false) {
            return [];
        }

        $entries = [];
        $section = null;
        $group = null;
        $groupIndent = null;

        foreach (explode("\n", substr($source, $start)) as $line) {
            if ($section !== null && preg_match('/^\];/', $line)) {
                break;
            }

            $indent = strlen($line) - strlen(ltrim($line));

            if ($groupIndent !== null && $indent < $groupIndent && preg_match('/^\s*\]/', $line)) {
                $group = null;
                $groupIndent = null;
            }

            if (preg_match("/^\s*section:\s*'([^']+)'/", $line, $match)) {
                $section = $match[1];
                $group = null;
                $groupIndent = null;

                continue;
            }

            if (preg_match("/^\s*label:\s*'([^']+)',\s*$/", $line, $match)) {
                $group = $match[1];
                $groupIndent = $indent;

                continue;
            }

            if (preg_match("/route:\s*'([^']+)',\s*label:\s*'([^']+)'(?:,\s*icon:\s*'([^']+)')?/", $line, $match)) {
                $entries[] = [
                    'path' => implode(' › ', array_filter([$section, $group, $match[2]])),
                    'label' => $match[2],
                    'route' => $match[1],
                    'icon' => $match[3] ?? null,
                ];

                continue;
            }

            if (str_contains($line, '...partnerRoleMenuItems')) {
                foreach ($this->partnerRoleItems() as $item) {
                    $entries[] = [...$item, 'path' => implode(' › ', array_filter([$section, $group, $item['label']]))];
                }
            }
        }

        return $entries;
    }

    /**
     * @return list<array{label: string, route: string, icon: string|null}>
     */
    private function partnerRoleItems(): array
    {
        $path = base_path((string) config('ai_assistant.knowledge.partner_roles_file'));

        if (! is_file($path)) {
            return [];
        }

        preg_match_all("/^\s*label:\s*'([^']+)',.*?^\s*icon:\s*'([^']+)',.*?^\s*indexRoute:\s*'([^']+)'/ms", (string) file_get_contents($path), $matches, PREG_SET_ORDER);

        return array_map(fn (array $match) => ['label' => $match[1], 'route' => $match[3], 'icon' => $match[2]], $matches);
    }

    /**
     * @return list<array{source: string, title: string, text: string, tf: array<string, int>, title_tf: array<string, int>, length: int}>
     */
    private function sectionsFrom(string $file): array
    {
        $path = base_path($file);

        if (! is_file($path)) {
            return [];
        }

        $sections = [];
        $headings = [];
        $buffer = [];
        $flush = function () use (&$sections, &$headings, &$buffer, $file) {
            $text = trim(implode("\n", $buffer));
            $buffer = [];

            if ($text === '' || $headings === []) {
                return;
            }

            $title = implode(' › ', array_filter($headings));
            $tokens = $this->terms($text);
            $sections[] = [
                'source' => basename($file),
                'title' => $title,
                'text' => $text,
                'tf' => array_count_values($tokens),
                'title_tf' => array_count_values($this->terms($title)),
                'length' => max(count($tokens), 1),
            ];
        };

        $inCode = false;

        foreach (explode("\n", (string) file_get_contents($path)) as $line) {
            if (str_starts_with(trim($line), '```')) {
                $inCode = ! $inCode;
            }

            if (! $inCode && preg_match('/^(#{1,4})\s+(.+)$/', $line, $match)) {
                $flush();
                $level = strlen($match[1]);
                $headings = array_slice($headings, 0, $level - 1);
                $headings[$level - 1] = trim($match[2]);

                continue;
            }

            $buffer[] = $line;
        }

        $flush();

        return $sections;
    }

    /**
     * Termos normalizados: sem acento, minúsculos, sem stopwords, radical pelos 6 primeiros caracteres.
     *
     * @return list<string>
     */
    private function terms(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($text))) ?: [];
        $terms = [];

        foreach ($words as $word) {
            if (strlen($word) < 3 || in_array($word, self::STOPWORDS, true)) {
                continue;
            }

            $word = preg_replace('/(coes|cao|oes|ais|eis|es|s)$/', '', $word) ?: $word;
            $terms[] = substr($word, 0, 6);
        }

        return $terms;
    }
}
