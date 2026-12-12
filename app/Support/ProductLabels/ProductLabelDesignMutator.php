<?php

namespace App\Support\ProductLabels;

use Illuminate\Support\Str;

class ProductLabelDesignMutator
{
    public const ELEMENT_TYPES = ['text', 'barcode', 'qr', 'image', 'shape'];

    /** Nomes que o modelo costuma usar para os tipos do designer. */
    private const TYPE_ALIASES = ['qrcode' => 'qr', 'qr_code' => 'qr', 'bar_code' => 'barcode', 'ean' => 'barcode', 'img' => 'image', 'picture' => 'image'];

    /** Linha e retângulo são formas (`shape`) com `style.shape`. */
    private const SHAPE_ALIASES = ['line' => 'line', 'rect' => 'rect', 'rectangle' => 'rect', 'box' => 'rect'];

    /**
     * @param  array<string, mixed>|null  $design
     * @return array{version: int, elements: list<array<string, mixed>>}
     */
    public function normalize(?array $design, float $labelWidthMm, float $labelHeightMm): array
    {
        $elements = [];

        foreach ($design['elements'] ?? [] as $element) {
            if (! is_array($element)) {
                continue;
            }

            $elements[] = $this->normalizeElement($element, $labelWidthMm, $labelHeightMm);
        }

        return [
            'version' => 1,
            'elements' => array_values($elements),
        ];
    }

    /**
     * @param  array<string, mixed>  $element
     * @return array<string, mixed>
     */
    public function normalizeElement(array $element, float $labelWidthMm, float $labelHeightMm): array
    {
        $requestedType = strtolower(str_replace(['-', ' '], '_', (string) ($element['type'] ?? '')));
        $shapeAlias = self::SHAPE_ALIASES[$requestedType] ?? null;
        $requestedType = self::TYPE_ALIASES[$requestedType] ?? ($shapeAlias !== null ? 'shape' : $requestedType);
        $type = in_array($requestedType, self::ELEMENT_TYPES, true) ? $requestedType : 'text';

        if ($shapeAlias !== null) {
            $element['style'] = [...(is_array($element['style'] ?? null) ? $element['style'] : []), 'shape' => $shapeAlias];
        }

        $normalized = [
            'id' => is_string($element['id'] ?? null) && $element['id'] !== ''
                ? substr($element['id'], 0, 64)
                : $this->newElementId($type),
            'type' => $type,
            'x' => (float) ($element['x'] ?? 2),
            'y' => (float) ($element['y'] ?? 2),
            'w' => (float) ($element['w'] ?? 20),
            'h' => (float) ($element['h'] ?? 6),
            'content' => (string) ($element['content'] ?? ''),
            'style' => is_array($element['style'] ?? null) ? $element['style'] : [],
        ];

        return $this->clampElement($normalized, $labelWidthMm, $labelHeightMm);
    }

    /**
     * @param  array<string, mixed>  $element
     * @return array<string, mixed>
     */
    public function clampElement(array $element, float $labelWidthMm, float $labelHeightMm): array
    {
        $width = max(5.0, $labelWidthMm);
        $height = max(5.0, $labelHeightMm);

        $element['x'] = max(0, min((float) $element['x'], $width - 1));
        $element['y'] = max(0, min((float) $element['y'], $height - 1));
        $element['w'] = max(1, min((float) $element['w'], $width - $element['x']));
        $element['h'] = max(0.5, min((float) $element['h'], $height - $element['y']));

        return $element;
    }

    /**
     * @param  array<string, mixed>  $design
     * @param  list<array<string, mixed>>  $operations
     * @return array{design: array{version: int, elements: list<array<string, mixed>>}, applied: list<string>, errors: list<string>}
     */
    public function applyOperations(array $design, array $operations, float $labelWidthMm, float $labelHeightMm): array
    {
        $current = $this->normalize($design, $labelWidthMm, $labelHeightMm);
        $applied = [];
        $errors = [];

        foreach ($operations as $index => $operation) {
            if (! is_array($operation)) {
                $errors[] = "Operação {$index} inválida.";

                continue;
            }

            $op = (string) ($operation['op'] ?? $operation['operation'] ?? '');

            $result = match ($op) {
                'replace' => $this->opReplace($current, $operation, $labelWidthMm, $labelHeightMm),
                'replace_elements' => $this->opReplaceElements($current, $operation, $labelWidthMm, $labelHeightMm),
                'add_element', 'add' => $this->opAdd($current, $operation, $labelWidthMm, $labelHeightMm),
                'update_element', 'update' => $this->opUpdate($current, $operation, $labelWidthMm, $labelHeightMm),
                'delete_element', 'delete' => $this->opDelete($current, $operation),
                default => ['error' => "Operação desconhecida: {$op}"],
            };

            if (isset($result['error'])) {
                $errors[] = $result['error'];

                continue;
            }

            $current = $result['design'];
            $applied[] = $result['applied'];
        }

        return [
            'design' => $this->normalize($current, $labelWidthMm, $labelHeightMm),
            'applied' => $applied,
            'errors' => $errors,
        ];
    }

    public function newElementId(string $type): string
    {
        return substr($type.'-'.Str::lower(Str::ulid()), 0, 64);
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $operation
     * @return array{design: array<string, mixed>, applied: string}|array{error: string}
     */
    private function opReplace(array $current, array $operation, float $labelWidthMm, float $labelHeightMm): array
    {
        $design = $operation['design'] ?? null;

        if (! is_array($design)) {
            return ['error' => 'replace exige design completo.'];
        }

        return [
            'design' => $this->normalize($design, $labelWidthMm, $labelHeightMm),
            'applied' => 'replace',
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $operation
     * @return array{design: array<string, mixed>, applied: string}|array{error: string}
     */
    private function opReplaceElements(array $current, array $operation, float $labelWidthMm, float $labelHeightMm): array
    {
        $elements = $operation['elements'] ?? null;

        if (! is_array($elements)) {
            return ['error' => 'replace_elements exige a lista elements.'];
        }

        return [
            'design' => $this->normalize(['version' => 1, 'elements' => $elements], $labelWidthMm, $labelHeightMm),
            'applied' => 'replace_elements',
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $operation
     * @return array{design: array<string, mixed>, applied: string}|array{error: string}
     */
    private function opAdd(array $current, array $operation, float $labelWidthMm, float $labelHeightMm): array
    {
        $element = $operation['element'] ?? null;

        if (! is_array($element)) {
            return ['error' => 'add_element exige o objeto element.'];
        }

        $current['elements'][] = $this->normalizeElement($element, $labelWidthMm, $labelHeightMm);

        return [
            'design' => $current,
            'applied' => 'add_element:'.$current['elements'][array_key_last($current['elements'])]['id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $operation
     * @return array{design: array<string, mixed>, applied: string}|array{error: string}
     */
    private function opUpdate(array $current, array $operation, float $labelWidthMm, float $labelHeightMm): array
    {
        $id = (string) ($operation['id'] ?? $operation['element_id'] ?? '');
        $patch = $operation['patch'] ?? $operation['element'] ?? null;

        if ($id === '' || ! is_array($patch)) {
            return ['error' => 'update_element exige id e patch.'];
        }

        $found = false;

        foreach ($current['elements'] as $index => $element) {
            if (($element['id'] ?? '') !== $id) {
                continue;
            }

            $merged = array_merge($element, $patch);
            $merged['id'] = $id;
            $merged['style'] = array_merge(
                is_array($element['style'] ?? null) ? $element['style'] : [],
                is_array($patch['style'] ?? null) ? $patch['style'] : [],
            );
            $current['elements'][$index] = $this->normalizeElement($merged, $labelWidthMm, $labelHeightMm);
            $found = true;

            break;
        }

        if (! $found) {
            return ['error' => "Elemento não encontrado: {$id}"];
        }

        return [
            'design' => $current,
            'applied' => 'update_element:'.$id,
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $operation
     * @return array{design: array<string, mixed>, applied: string}|array{error: string}
     */
    private function opDelete(array $current, array $operation): array
    {
        $id = (string) ($operation['id'] ?? $operation['element_id'] ?? '');

        if ($id === '') {
            return ['error' => 'delete_element exige id.'];
        }

        $before = count($current['elements']);
        $current['elements'] = array_values(array_filter(
            $current['elements'],
            fn (array $element) => ($element['id'] ?? '') !== $id,
        ));

        if (count($current['elements']) === $before) {
            return ['error' => "Elemento não encontrado: {$id}"];
        }

        return [
            'design' => $current,
            'applied' => 'delete_element:'.$id,
        ];
    }
}
