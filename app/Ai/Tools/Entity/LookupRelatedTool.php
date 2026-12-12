<?php

namespace App\Ai\Tools\Entity;

use App\Ai\Tools\Entity\Concerns\UsesEntitySpec;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupRelatedTool implements Tool
{
    use UsesEntitySpec;

    public function description(): Stringable|string
    {
        $fields = collect($this->spec->relations)
            ->map(fn (array $relation, string $field) => "{$field} ({$relation['label']})")
            ->join(', ');

        return "Busca o id de um registro relacionado pelo nome/código para preencher: {$fields}. "
            .'Nunca invente ids: use o id devolvido aqui.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission($this->spec->permissions['view'])) {
            return $error;
        }

        $field = trim((string) $request->string('field'));
        $relation = $this->spec->relations[$field] ?? null;

        if ($relation === null) {
            return $this->json(['error' => "Campo sem relação: {$field}", 'fields' => array_keys($this->spec->relations)]);
        }

        $search = trim((string) $request->string('search'));
        $display = $relation['display'] ?? 'name';
        $query = ($relation['model'])::query();
        $nested = collect([$display, ...$relation['search']])
            ->filter(fn (string $column) => str_contains($column, '.'))
            ->map(fn (string $column) => Str::beforeLast($column, '.'))
            ->unique()
            ->values()
            ->all();

        if ($nested !== []) {
            $query->with($nested);
        }

        if (isset($relation['scope'])) {
            ($relation['scope'])($query);
        }

        if ($search !== '') {
            $query->where(function ($inner) use ($relation, $search) {
                foreach ($relation['search'] as $column) {
                    if (str_contains($column, '.')) {
                        $inner->orWhereHas(Str::beforeLast($column, '.'), fn ($related) => $related->where(Str::afterLast($column, '.'), 'like', "%{$search}%"));

                        continue;
                    }

                    $inner->orWhere($column, 'like', "%{$search}%");
                }
            });
        }

        if (in_array('active', (new ($relation['model']))->getFillable(), true)) {
            $query->orderByDesc('active');
        }

        if (! str_contains($display, '.')) {
            $query->orderBy($display);
        }

        $candidates = $query->limit(10)->get()
            ->map(fn ($record) => collect(['id' => $record->getKey(), $display => data_get($record, $display)])
                ->merge(collect($relation['search'])->mapWithKeys(fn ($column) => [$column => data_get($record, $column)]))
                ->all())
            ->all();

        return $this->json(['field' => $field, 'candidates' => $candidates]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'field' => $schema->string()->description('Campo de relação, ex.: branch_id')->required(),
            'search' => $schema->string()->description('Nome ou código procurado (vazio lista os primeiros)'),
        ];
    }
}
