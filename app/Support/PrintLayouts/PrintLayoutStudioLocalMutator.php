<?php

namespace App\Support\PrintLayouts;

use App\Enums\PrintDocumentType;
use Illuminate\Support\Str;

/**
 * Mutações determinísticas no Print Layout Studio — sem depender da IA.
 */
final class PrintLayoutStudioLocalMutator
{
    public static function isRemoveWatermarkRequest(string $message): bool
    {
        $normalized = Str::lower(Str::ascii(trim($message)));

        if (! preg_match('/\b(rascunho|watermark|marca d.?agua|marca d agua)\b/', $normalized)) {
            return false;
        }

        return (bool) preg_match(
            '/\b(tira|tirar|remov|remove|apag|apaga|exclu|exclui|elimina|sem|retir|retire|ocult)\b/',
            $normalized,
        );
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>|null
     */
    public static function tryMutate(string $message, array $design, PrintDocumentType $documentType): ?array
    {
        if (self::isRemoveWatermarkRequest($message)) {
            return self::removeWatermark($design);
        }

        if (self::isDeduplicateClausesRequest($message)) {
            return $documentType === PrintDocumentType::Contract
                ? self::deduplicateContractClauses($design)
                : self::deduplicateBodyBlocks($design);
        }

        if ($documentType === PrintDocumentType::Contract && self::isGenerateContractClausesRequest($message)) {
            return self::generateContractClauses($design);
        }

        if (self::isAddPlaceAndDateRequest($message)) {
            return self::addPlaceAndDateBeforeSignatures($design);
        }

        return null;
    }

    public static function isAddPlaceAndDateRequest(string $message): bool
    {
        $normalized = Str::lower(Str::ascii(trim($message)));

        $hasDate = (bool) preg_match('/\b(data\s+por\s+extenso|por\s+extenso|data\s+extenso)\b/', $normalized)
            || str_contains($normalized, 'extenso');

        $hasPlace = (bool) preg_match('/\b(municipio|municipal|local|cidade|comarca)\b/', $normalized);

        if (! $hasDate || ! $hasPlace) {
            return false;
        }

        return (bool) preg_match(
            '/\b(adicion|inclu|insere|insira|coloc|ponh|poe|acrescent|inserir|colocar|antes\s+das?\s+assinatur\w*)\b/',
            $normalized,
        ) || str_contains($normalized, 'local e data');
    }

    public static function isDeduplicateClausesRequest(string $message): bool
    {
        $normalized = Str::lower(Str::ascii(trim($message)));

        return (bool) preg_match(
            '/\b(repetid\w*|duplicad\w*|duplicat\w*|copias?\s+iguais|clausulas?\s+iguais|mesmas?\s+clausulas?)\b/',
            $normalized,
        );
    }

    public static function isGenerateContractClausesRequest(string $message): bool
    {
        $normalized = Str::lower(Str::ascii(trim($message)));

        if (self::isDeduplicateClausesRequest($message)) {
            return false;
        }

        $hasClause = (bool) preg_match('/\bclausul/', $normalized);
        $hasLawyer = (bool) preg_match('/\b(advogad|juridic|legal|robust|senior|especialista)\b/', $normalized);
        $hasCount = (bool) preg_match('/\b(15|quinze|minimo|pelo menos|dezesseis|16)\b/', $normalized);
        $hasImprove = (bool) preg_match('/\b(simples demais|melhor|gerar|criar|preciso|refaz|reescrev|caprich)\b/', $normalized);

        if (preg_match('/\b(15|16|quinze|dezesseis)\s*clausul/', $normalized)) {
            return true;
        }

        return ($hasClause && ($hasLawyer || $hasCount || $hasImprove))
            || ($hasLawyer && $hasCount);
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    public static function addPlaceAndDateBeforeSignatures(array $design): array
    {
        $blocks = $design['body']['blocks'] ?? [];
        if (! is_array($blocks)) {
            $blocks = [];
        }

        if (self::hasPlaceAndDateParagraph($blocks)) {
            return [
                'assistantMessage' => 'O layout já contém município e data por extenso antes das assinaturas.',
                'applied' => false,
                'design' => PrintLayoutDesignNormalizer::normalize($design),
                'errors' => [],
            ];
        }

        $signatureIndex = null;
        foreach ($blocks as $index => $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'signature') {
                $signatureIndex = $index;

                break;
            }
        }

        $paragraph = PrintLayoutPresets::makeParagraph(
            '{{filial.municipio}}, {{data.extenso}}.',
            ['align' => 'right', 'fontSizePt' => 11],
        );

        if ($signatureIndex === null) {
            $blocks[] = $paragraph;
        } else {
            array_splice($blocks, $signatureIndex, 0, [$paragraph]);
        }

        $nextDesign = $design;
        $nextDesign['body']['blocks'] = $blocks;
        $nextDesign = PrintLayoutDesignNormalizer::normalize($nextDesign);
        $applied = json_encode($design) !== json_encode($nextDesign);

        return [
            'assistantMessage' => $applied
                ? 'Adicionei município e data por extenso antes das assinaturas. Salve para persistir.'
                : 'Não foi possível inserir município e data por extenso.',
            'applied' => $applied,
            'design' => $nextDesign,
            'errors' => [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private static function hasPlaceAndDateParagraph(array $blocks): bool
    {
        $signatureIndex = count($blocks);

        foreach ($blocks as $index => $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'signature') {
                $signatureIndex = $index;

                break;
            }
        }

        foreach (array_slice($blocks, 0, $signatureIndex) as $block) {
            if (! is_array($block) || ($block['type'] ?? '') !== 'paragraph') {
                continue;
            }

            $paths = self::extractPlaceholderPaths($block['runs'] ?? []);
            $hasMunicipio = in_array('filial.municipio', $paths, true)
                || in_array('empresa.municipio', $paths, true)
                || in_array('filial.cidade', $paths, true);
            $hasDate = in_array('data.extenso', $paths, true);

            if ($hasMunicipio && $hasDate) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<mixed>  $runs
     * @return list<string>
     */
    private static function extractPlaceholderPaths(array $runs): array
    {
        $paths = [];

        foreach ($runs as $run) {
            if (! is_array($run) || ($run['type'] ?? null) !== 'placeholder') {
                continue;
            }

            $path = (string) ($run['path'] ?? '');
            if ($path !== '') {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    public static function removeWatermark(array $design): array
    {
        $nextDesign = $design;
        unset($nextDesign['page']['watermark']);
        $nextDesign = PrintLayoutDesignNormalizer::normalize($nextDesign);
        $applied = json_encode($design) !== json_encode($nextDesign);

        return [
            'assistantMessage' => $applied
                ? 'Removi a marca d\'água do layout. Salve para persistir.'
                : 'O layout já não tinha marca d\'água.',
            'applied' => $applied,
            'design' => $nextDesign,
            'errors' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    public static function generateContractClauses(array $design): array
    {
        $blocks = $design['body']['blocks'] ?? [];
        if (! is_array($blocks)) {
            $blocks = [];
        }

        [$prefix, $suffix] = self::splitContractBodyBlocks($blocks);
        $clauseBlocks = self::buildRobustContractClauseBlocks();
        $intro = PrintLayoutPresets::makeParagraph(
            'As partes abaixo qualificadas, {{parceiro.nome}}, doravante CONTRATANTE, e {{filial.nome}}, doravante CONTRATADA, '
            .'firmam o presente contrato de locação de equipamentos, regido pelas cláusulas e condições seguintes:',
            ['fontSizePt' => 11],
        );

        $nextBlocks = array_merge($prefix, [$intro], $clauseBlocks, $suffix);
        $nextDesign = $design;
        $nextDesign['body']['blocks'] = $nextBlocks;
        $nextDesign = PrintLayoutDesignNormalizer::normalize($nextDesign);
        $applied = json_encode($design) !== json_encode($nextDesign);
        $count = count($clauseBlocks);

        return [
            'assistantMessage' => $applied
                ? "Substituí o corpo do contrato por {$count} cláusulas jurídicas robustas (estilo advogado sênior), sem repetições. Salve para persistir."
                : "O contrato já contém as {$count} cláusulas jurídicas padronizadas.",
            'applied' => $applied,
            'design' => $nextDesign,
            'errors' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    public static function deduplicateBodyBlocks(array $design): array
    {
        $blocks = $design['body']['blocks'] ?? [];
        if (! is_array($blocks) || $blocks === []) {
            return [
                'assistantMessage' => 'Não encontrei blocos duplicados para remover.',
                'applied' => false,
                'design' => PrintLayoutDesignNormalizer::normalize($design),
                'errors' => [],
            ];
        }

        $before = count($blocks);
        $deduped = self::deduplicateParagraphBlocks($blocks);
        $removed = $before - count($deduped);

        $nextDesign = $design;
        $nextDesign['body']['blocks'] = $deduped;
        $nextDesign = PrintLayoutDesignNormalizer::normalize($nextDesign);
        $applied = $removed > 0;

        return [
            'assistantMessage' => $applied
                ? "Removi {$removed} bloco(s) duplicado(s) do corpo. Salve para persistir."
                : 'Não encontrei blocos duplicados para remover.',
            'applied' => $applied,
            'design' => $nextDesign,
            'errors' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $design
     * @return array<string, mixed>
     */
    public static function deduplicateContractClauses(array $design): array
    {
        $blocks = $design['body']['blocks'] ?? [];
        if (! is_array($blocks)) {
            return [
                'assistantMessage' => 'Não encontrei cláusulas duplicadas para remover.',
                'applied' => false,
                'design' => PrintLayoutDesignNormalizer::normalize($design),
                'errors' => [],
            ];
        }

        $before = count($blocks);
        $seen = [];
        $result = [];
        $beforeSignatures = true;

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');

            if ($type === 'signature') {
                $beforeSignatures = false;
                $result[] = $block;

                continue;
            }

            if ($type === 'page_break') {
                $result[] = $block;

                continue;
            }

            if ($type === 'kv' && self::isContractHeaderKv($block)) {
                $result[] = $block;

                continue;
            }

            if (! $beforeSignatures && in_array($type, ['paragraph', 'list'], true)) {
                continue;
            }

            $fingerprint = self::paragraphFingerprint($block);

            if ($fingerprint === null) {
                $result[] = $block;

                continue;
            }

            if (isset($seen[$fingerprint])) {
                continue;
            }

            $seen[$fingerprint] = true;
            $result[] = $block;
        }

        $removed = $before - count($result);

        $nextDesign = $design;
        $nextDesign['body']['blocks'] = $result;
        $nextDesign = PrintLayoutDesignNormalizer::normalize($nextDesign);
        $applied = $removed > 0;

        return [
            'assistantMessage' => $applied
                ? "Removi {$removed} bloco(s) de cláusula duplicado(s). Salve para persistir."
                : 'Não encontrei cláusulas duplicadas para remover.',
            'applied' => $applied,
            'design' => $nextDesign,
            'errors' => [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function deduplicateParagraphBlocks(array $blocks): array
    {
        $seen = [];
        $result = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $fingerprint = self::paragraphFingerprint($block);

            if ($fingerprint === null) {
                $result[] = $block;

                continue;
            }

            if (isset($seen[$fingerprint])) {
                continue;
            }

            $seen[$fingerprint] = true;
            $result[] = $block;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    public static function paragraphFingerprint(array $block): ?string
    {
        if (($block['type'] ?? '') !== 'paragraph') {
            return null;
        }

        $text = self::extractRunsText($block['runs'] ?? []);

        if ($text === '') {
            return null;
        }

        $normalized = Str::lower(Str::ascii(trim($text)));
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/^\d+[\.\)\-\–—\s]+/', '', $normalized) ?? $normalized;

        return substr($normalized, 0, 140);
    }

    /**
     * Separa blocos de cabeçalho (KV) e assinaturas; descarta todo o restante (cláusulas antigas).
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function splitContractBodyBlocks(array $blocks): array
    {
        $prefix = [];
        $suffix = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');

            if ($type === 'signature' || $type === 'page_break') {
                $suffix[] = $block;

                continue;
            }

            if ($type === 'kv' && self::isContractHeaderKv($block)) {
                $prefix[] = $block;
            }

            // Demais blocos (cláusulas, listas, placeholders, parágrafos soltos) são descartados.
        }

        if ($suffix === []) {
            $suffix = [PrintLayoutPresets::makeSignatureBlock()];
        }

        return [$prefix, $suffix];
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private static function isContractHeaderKv(array $block): bool
    {
        if (($block['type'] ?? '') !== 'kv') {
            return false;
        }

        $label = Str::lower(Str::ascii((string) ($block['label'] ?? '')));

        return str_contains($label, 'contratante')
            || str_contains($label, 'contratada')
            || str_contains($label, 'vigencia')
            || str_contains($label, 'vigência');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function buildRobustContractClauseBlocks(): array
    {
        $clauses = [
            '1. DO OBJETO — O presente contrato tem por objeto a locação de equipamentos, acessórios e serviços correlatos descritos na proposta comercial nº {{documento.numero}}, cujas especificações técnicas integram este instrumento como anexo lógico e obrigatório para todos os fins de direito.',
            '2. DO PRAZO E DA VIGÊNCIA — A locação vigorará no período de {{contrato.inicio}} a {{contrato.fim}}, podendo ser prorrogada mediante termo aditivo escrito. Findo o prazo, o CONTRATANTE deverá restituir os bens na forma da cláusula de devolução, salvo renovação expressa.',
            '3. DO VALOR, PREÇO E FORMA DE PAGAMENTO — O CONTRATANTE pagará à CONTRATADA o valor total da locação conforme condições comerciais acordadas, em moeda corrente nacional, mediante fatura/recibo emitidos pela CONTRATADA. Atrasos superiores a 5 (cinco) dias úteis sujeitam-se a multa de 2% (dois por cento), juros de mora de 1% (um por cento) ao mês e correção monetária pelo índice legal ou contratualmente definido.',
            '4. DA ENTREGA, INSTALAÇÃO, MONTAGEM E RETIRADA — A CONTRATADA entregará os equipamentos no local, data e horário acordados, responsabilizando-se pela instalação/montagem quando contratada. A retirada ocorrerá ao término do evento ou prazo, observadas as janelas logísticas informadas. Custos extras de deslocamento, horário especial ou acesso restrito serão previamente aprovados.',
            '5. DAS OBRIGAÇÕES DA CONTRATADA — Compete à CONTRATADA: (a) disponibilizar equipamentos em perfeitas condições de uso; (b) cumprir normas técnicas e de segurança aplicáveis; (c) designar pessoal habilitado quando previsto; (d) substituir ou reparar falhas não imputáveis ao CONTRATANTE, no menor prazo possível; (e) manter sigilo sobre informações do CONTRATANTE.',
            '6. DAS OBRIGAÇÕES DO CONTRATANTE — Compete ao CONTRATANTE: (a) fornecer local adequado, energia e infraestrutura mínima; (b) garantir acesso para entrega/retirada; (c) utilizar os bens conforme manual e finalidade contratada; (d) impedir uso por terceiros não autorizados; (e) comunicar imediatamente avarias, extravios ou incidentes; (f) efetuar pagamentos nos prazos.',
            '7. DO USO, GUARDA, CONSERVAÇÃO E RESPONSABILIDADE — O CONTRATANTE responderá pela guarda e conservação dos equipamentos desde a entrega até a devolução, respondendo por perdas, danos, furtos ou uso inadequado, exceto desgaste natural. Equipamentos danificados serão reparados ou repostos às expensas do responsável, com base em laudo/orçamento da CONTRATADA.',
            '8. DA MANUTENÇÃO, REPAROS E ASSISTÊNCIA TÉCNICA — Manutenções preventivas e corretivas de desgaste natural são de responsabilidade da CONTRATADA durante a vigência. Intervenções necessárias por mau uso, queda, violação ou operação por pessoal não autorizado serão cobradas do CONTRATANTE, sem prejuízo de perdas e danos.',
            '9. DO SEGURO, SINISTROS E RESPONSABILIDADE CIVIL — As partes poderão contratar seguro específico para os equipamentos e responsabilidade civil. Na ausência de cobertura, o causador do sinistro arcará com reparação integral. A CONTRATADA não responde por lucros cessantes ou danos indiretos, salvo dolo ou culpa grave comprovada.',
            '10. DA CONFIDENCIALIDADE E PROTEÇÃO DE DADOS (LGPD) — As partes tratarão dados pessoais e informações comerciais em conformidade com a Lei nº 13.709/2018 (LGPD), utilizando-os exclusivamente para execução contratual. É vedada divulgação a terceiros sem base legal ou consentimento, salvo ordem judicial ou autoridade competente.',
            '11. DA PROPRIEDADE INTELECTUAL — Marcas, projetos, conteúdos digitais, softwares embarcados e materiais gráficos permanecem de titularidade de seus respectivos proprietários. Nenhuma cláusula confere licença de propriedade intelectual além do uso temporário necessário à locação.',
            '12. DA CESSÃO, SUBLOCAÇÃO E TRANSFERÊNCIA — É vedada a cessão, sublocação, empréstimo ou transferência dos equipamentos, total ou parcial, sem anuência prévia e escrita da CONTRATADA. Violação enseja rescisão imediata e multa contratual, sem prejuízo de indenização.',
            '13. DA RESCISÃO, MULTAS E PENALIDADES — O contrato poderá ser rescindido: (a) por acordo; (b) por inadimplemento de obrigação essencial, após notificação e prazo de cura de 5 dias úteis; (c) por caso fortuito/força maior que impossibilite a execução por prazo superior a 15 dias. Cancelamentos antecipados pelo CONTRATANTE poderão incidir em multa compensatória de até 30% do valor remanescente, conforme política comercial informada.',
            '14. DA DEVOLUÇÃO DOS EQUIPAMENTOS — Ao término, o CONTRATANTE disponibilizará os bens no local acordado, desmontados quando aplicável, acompanhados de acessórios e embalagens originais. A recusa ou impossibilidade de retirada por culpa do CONTRATANTE ensejará cobrança de diárias adicionais e custos logísticos até a efetiva restituição.',
            '15. DAS DISPOSIÇÕES GERAIS — Tolerâncias ou não exercício de direitos não implicam renúncia. Alterações somente produzem efeito se formalizadas por escrito. Comunicações válidas incluem e-mail corporativo das partes. Se qualquer cláusula for considerada inválida, as demais permanecerão vigentes.',
            '16. DO FORO E DA LEGISLAÇÃO APLICÁVEL — Fica eleito o foro da comarca da sede da CONTRATADA, com renúncia a qualquer outro, por mais privilegiado que seja, para dirimir controvérsias oriundas deste contrato, regido pelas leis da República Federativa do Brasil.',
        ];

        return array_map(
            fn (string $text) => PrintLayoutPresets::makeParagraph($text, ['fontSizePt' => 10.5]),
            $clauses,
        );
    }

    /**
     * @param  list<mixed>  $runs
     */
    private static function extractRunsText(array $runs): string
    {
        $parts = [];

        foreach ($runs as $run) {
            if (! is_array($run)) {
                continue;
            }

            if (($run['type'] ?? null) === 'placeholder') {
                $parts[] = '{{'.($run['path'] ?? '').'}}';
            } elseif (isset($run['text']) && is_string($run['text'])) {
                $parts[] = $run['text'];
            }
        }

        return trim(implode('', $parts));
    }
}
