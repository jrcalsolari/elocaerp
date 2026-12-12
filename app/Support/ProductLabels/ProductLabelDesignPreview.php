<?php

namespace App\Support\ProductLabels;

use App\Models\ProductLabel;

/**
 * Traduz as operações que o assistente quer aplicar no designer de etiquetas em linhas legíveis
 * para o cartão de confirmação ("Nome do produto: negrito", "Adicionar QR Code com o SKU").
 */
final class ProductLabelDesignPreview
{
    private const TYPE_LABELS = [
        'text' => 'Texto',
        'barcode' => 'Código de barras',
        'qr' => 'QR Code',
        'qrcode' => 'QR Code',
        'image' => 'Imagem',
        'shape' => 'Forma',
        'line' => 'Linha',
        'rect' => 'Retângulo',
    ];

    private const LEGACY_PLACEHOLDERS = [
        'titulo' => 'nome do produto',
        'codigo' => 'código do produto',
        'preco' => 'preço do produto',
    ];

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<array{label: string, value: string, source: string}>
     */
    public static function rows(array $arguments, ?ProductLabel $label, ?array $currentDesign = null): array
    {
        $design = $currentDesign ?? (is_array($label?->design) ? $label->design : []);
        $elements = collect($design['elements'] ?? [])->filter(fn ($element): bool => is_array($element))->keyBy('id');
        $rows = $label ? [['label' => 'Modelo', 'value' => $label->name, 'source' => 'IA']] : [];

        if (($arguments['mode'] ?? 'patch') === 'replace') {
            $replacement = json_decode((string) ($arguments['design_json'] ?? ''), true);
            $newElements = array_values(array_filter(is_array($replacement['elements'] ?? null) ? $replacement['elements'] : [], 'is_array'));
            $rows[] = ['label' => 'Redesenhar', 'value' => 'Etiqueta refeita com '.count($newElements).' elemento(s)', 'source' => 'IA'];

            foreach ($newElements as $element) {
                $rows[] = ['label' => 'Elemento', 'value' => self::describeElement($element).self::describeStyle($element), 'source' => 'IA'];
            }

            return $rows;
        }

        $operations = json_decode((string) ($arguments['operations_json'] ?? ''), true);

        foreach (is_array($operations) ? $operations : [] as $operation) {
            if (! is_array($operation)) {
                continue;
            }

            $row = match ($operation['op'] ?? null) {
                'add_element' => ['Adicionar', self::describeElement(is_array($operation['element'] ?? null) ? $operation['element'] : [])],
                'update_element' => [
                    'Ajustar '.self::describeElement($elements->get($operation['id'] ?? '') ?? []),
                    self::describePatch(is_array($operation['patch'] ?? null) ? $operation['patch'] : []),
                ],
                'delete_element' => ['Remover', self::describeElement($elements->get($operation['id'] ?? '') ?? [])],
                'replace_elements' => ['Redesenhar', 'Elementos da etiqueta substituídos'],
                default => null,
            };

            if ($row !== null) {
                $rows[] = ['label' => $row[0], 'value' => $row[1], 'source' => 'IA'];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private static function describeElement(array $element): string
    {
        $type = self::TYPE_LABELS[$element['type'] ?? ''] ?? 'elemento';
        $content = self::describeContent((string) ($element['content'] ?? ''));

        return $content === '' ? $type : "{$type} com {$content}";
    }

    private static function describeContent(string $content): string
    {
        $labels = collect(ProductLabelFieldCatalog::forSourceType('product'))->pluck('label', 'key');

        return trim((string) preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}/u', function (array $match) use ($labels): string {
            $label = $labels->get($match[1]) ?? self::LEGACY_PLACEHOLDERS[$match[1]] ?? $match[1];

            return preg_match('/^Produto — (.+)$/u', (string) $label, $field) ? "{$field[1]} do produto" : mb_strtolower((string) $label);
        }, $content));
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private static function describeStyle(array $element): string
    {
        $style = is_array($element['style'] ?? null) ? $element['style'] : [];
        $parts = [];

        if (in_array((string) ($style['fontWeight'] ?? ''), ['bold', '600', '700', '800', '900'], true)) {
            $parts[] = 'negrito';
        }

        if (isset($style['fontSize'])) {
            $parts[] = 'fonte '.$style['fontSize'];
        }

        return $parts === [] ? '' : ' ('.implode(', ', $parts).')';
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    private static function describePatch(array $patch): string
    {
        $style = is_array($patch['style'] ?? null) ? $patch['style'] : [];
        $parts = [];

        if (isset($style['fontWeight'])) {
            $parts[] = in_array((string) $style['fontWeight'], ['bold', '600', '700', '800', '900'], true) ? 'negrito' : 'sem negrito';
        }

        if (isset($style['fontSize'])) {
            $parts[] = 'fonte '.$style['fontSize'];
        }

        if (isset($style['align'])) {
            $parts[] = match ($style['align']) {
                'center' => 'centralizado',
                'right' => 'alinhado à direita',
                default => 'alinhado à esquerda',
            };
        }

        if (isset($style['color'])) {
            $parts[] = 'cor '.$style['color'];
        }

        if (array_intersect(array_keys($patch), ['x', 'y'])) {
            $parts[] = 'nova posição';
        }

        if (array_intersect(array_keys($patch), ['w', 'h'])) {
            $parts[] = 'novo tamanho';
        }

        if (isset($patch['content'])) {
            $parts[] = 'conteúdo: '.self::describeContent((string) $patch['content']);
        }

        return $parts === [] ? 'Propriedades ajustadas' : ucfirst(implode(', ', $parts));
    }
}
