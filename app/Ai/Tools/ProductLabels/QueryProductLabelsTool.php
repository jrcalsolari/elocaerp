<?php

namespace App\Ai\Tools\ProductLabels;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\ProductLabel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryProductLabelsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista modelos de etiqueta do tenant (nome, papel, grade, ativo, padrão). '
            .'Use para saber o que já existe antes de criar outro, ou para achar o id de um modelo pelo nome.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_labels.view')) {
            return $error;
        }

        $search = addcslashes(trim((string) $request->string('search')), '%_\\');
        $limit = min(max((int) ($request->integer('limit') ?: 20), 1), 50);

        $query = ProductLabel::query()->orderBy('name');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('paper_preset', 'like', "%{$search}%");
            });
        }

        $rows = $query->limit($limit)->get()->map(fn (ProductLabel $label) => [
            'id' => $label->id,
            'name' => $label->name,
            'paper_preset' => $label->paper_preset,
            'label_width_mm' => (float) $label->label_width_mm,
            'label_height_mm' => (float) $label->label_height_mm,
            'columns' => (int) $label->columns,
            'rows' => (int) $label->rows,
            'active' => $label->active,
            'is_default' => $label->is_default,
        ]);

        return $this->json([
            'count' => $rows->count(),
            'labels' => $rows->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtro por nome ou preset. Vazio lista os primeiros modelos.'),
            'limit' => $schema->integer()->description('Máximo de registros (1–50). Padrão 20.'),
        ];
    }
}
