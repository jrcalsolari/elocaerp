<?php

namespace App\Support\Commercial;

use App\Models\CommercialDocument;
use Illuminate\Http\Request;

/**
 * QA2-X-017: o Editar de orçamento e venda abre (e volta de um 422) sem `product_ids`/`warehouse_id` na requisição;
 * as posições de estoque vinham vazias e a coluna Estoque mostrava 0. Sem esses parâmetros, o contexto do form
 * vem do próprio documento (filial, depósito e produtos gravados).
 */
final class DocumentFormStockContext
{
    public static function forEdit(Request $request, CommercialDocument $document): Request
    {
        $defaults = array_filter([
            'branch_id' => $document->branch_id,
            'warehouse_id' => $document->warehouse_id,
            'product_ids' => $document->items
                ->pluck('product_id')
                ->filter()
                ->unique()
                ->values()
                ->all(),
        ], fn ($value) => filled($value));

        $missing = array_filter(
            $defaults,
            fn (string $key) => ! $request->filled($key),
            ARRAY_FILTER_USE_KEY,
        );

        if ($missing === []) {
            return $request;
        }

        $contextRequest = $request->duplicate();
        $contextRequest->merge($missing);

        return $contextRequest;
    }
}
