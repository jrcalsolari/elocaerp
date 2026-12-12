<?php

namespace App\Ai\Tools\ProductLabels\Concerns;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ProductLabel;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

trait ResolvesProductLabelTool
{
    use AuthorizesErpTool;

    protected function resolveLabelId(Request $request, AiAssistantContext $context): ?string
    {
        foreach ([
            (string) $request->string('label_id'),
            (string) $request->string('product_label_id'),
            (string) ($context->context['product_label_id'] ?? ''),
            (string) ($context->entity('product_label')['id'] ?? ''),
        ] as $candidate) {
            if (Str::isUuid($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    protected function findLabel(Request $request, AiAssistantContext $context): ProductLabel|string
    {
        $id = $this->resolveLabelId($request, $context);

        if ($id === null) {
            return $this->json(['error' => 'Informe label_id ou abra o studio de um modelo.']);
        }

        $label = ProductLabel::query()->find($id);

        if (! $label) {
            return $this->json(['error' => 'Modelo de etiqueta não encontrado.']);
        }

        return $label;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function contextDesign(AiAssistantContext $context): ?array
    {
        $design = $context->context['current_design'] ?? null;

        return is_array($design) ? $design : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function decodeJsonList(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter($decoded, 'is_array'));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function decodeJsonObject(?string $json): ?array
    {
        if ($json === null || trim($json) === '') {
            return null;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }
}
