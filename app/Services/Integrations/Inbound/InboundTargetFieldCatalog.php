<?php

namespace App\Services\Integrations\Inbound;

use App\Services\Integrations\Inbound\Targets\InboundTarget;
use App\Support\Schema\ColumnCommentParser;
use App\Support\Validation\FormRequestIntrospector;
use App\Support\Validation\RuleSetInspector;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Campos de cada destino derivados do MESMO FormRequest da tela (o que é aceito, tipo, obrigatoriedade)
 * e descritos pelos comentários das colunas do banco. Arrays de objetos (items.*.campo) viram grupos filhos.
 */
class InboundTargetFieldCatalog
{
    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    /**
     * @return array{
     *     key: string, label: string, icon: string, group: string, description: string,
     *     fields: list<array<string, mixed>>,
     *     children: list<array{key: string, label: string, required: bool, fields: list<array<string, mixed>>}>
     * }
     */
    public function describe(InboundTarget $target): array
    {
        return $this->cache[$target->key()] ??= $this->build($target);
    }

    /**
     * @return list<string>
     */
    public function requiredRootFields(InboundTarget $target): array
    {
        return collect($this->describe($target)['fields'])
            ->where('required', true)
            ->pluck('name')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function build(InboundTarget $target): array
    {
        $routeName = $target->validationRouteName(false);
        $rules = $this->rules($target->storeRequest(), $routeName);
        $attributes = $this->requestAttributes($target->storeRequest(), $routeName);
        $hidden = array_flip([...$target->hiddenFields(), ...array_keys($target->forcedValues())]);
        $childDefinitions = $target->children();
        $essential = array_flip($target->essentialFields());
        $rootComments = $this->columnComments($target->table());

        $root = [];
        $children = [];

        foreach ($rules as $name => $ruleSet) {
            $name = (string) $name;
            $normalized = $this->normalizeRules($ruleSet);

            if (preg_match('/^([a-z0-9_]+)\.\*\.([a-z0-9_]+)$/i', $name, $match)) {
                [$childKey, $field] = [$match[1], $match[2]];

                if (! isset($childDefinitions[$childKey]) || isset($hidden[$childKey])) {
                    continue;
                }

                $children[$childKey]['fields'][] = $this->describeField(
                    $field,
                    $normalized,
                    $attributes[$name] ?? null,
                    $this->columnComments($childDefinitions[$childKey]['table'] ?? null)[$field] ?? null,
                    false,
                );

                continue;
            }

            if (str_contains($name, '*') || isset($hidden[$name]) || str_starts_with($name, '_')) {
                continue;
            }

            $rootSegment = Str::before($name, '.');
            if (isset($childDefinitions[$rootSegment]) && ! str_contains($name, '.')) {
                $children[$rootSegment]['required'] = in_array('required', $normalized['flags'], true);

                continue;
            }

            if (isset($hidden[$rootSegment]) || (in_array('array', $normalized['flags'], true) && ! str_contains($name, '.'))) {
                continue;
            }

            $root[] = $this->describeField(
                $name,
                $normalized,
                $attributes[$name] ?? null,
                $rootComments[$name] ?? null,
                isset($essential[$name]),
            );
        }

        usort($root, fn (array $a, array $b) => [! $a['required'], ! $a['essential'], $a['label']]
            <=> [! $b['required'], ! $b['essential'], $b['label']]);

        $childList = [];
        foreach ($childDefinitions as $key => $definition) {
            if (! isset($children[$key]['fields'])) {
                continue;
            }

            $fields = $children[$key]['fields'];
            usort($fields, fn (array $a, array $b) => [! $a['required'], $a['label']] <=> [! $b['required'], $b['label']]);

            $childList[] = [
                'key' => $key,
                'label' => $definition['label'],
                'required' => (bool) ($children[$key]['required'] ?? false),
                'fields' => $fields,
            ];
        }

        return [
            'key' => $target->key(),
            'label' => $target->label(),
            'icon' => $target->icon(),
            'group' => $target->group(),
            'description' => $target->description(),
            'fields' => $root,
            'children' => $childList,
        ];
    }

    /**
     * @param  array{flags: list<string>, options: list<string>, reference: ?array{table: string, column: string}}  $rules
     * @return array<string, mixed>
     */
    private function describeField(string $name, array $rules, ?string $attribute, ?string $comment, bool $essential): array
    {
        $parsed = ColumnCommentParser::parse($comment);
        $flags = $rules['flags'];
        $options = $rules['options'];

        if ($options === [] && $parsed['enum_values'] !== []) {
            $options = array_keys($parsed['enum_values']);
        }

        return [
            'name' => $name,
            'label' => $this->label($name, $attribute, $parsed['purpose']),
            'description' => $parsed['purpose'] !== '' ? $parsed['purpose'] : null,
            'type' => $this->type($flags, $rules['reference'], $options),
            'required' => in_array('required', $flags, true),
            'essential' => $essential,
            'options' => array_map(fn (string $value) => [
                'value' => $value,
                'label' => $parsed['enum_values'][$value] ?? $value,
            ], $options),
            'reference' => $rules['reference'],
            'format' => $parsed['format'],
        ];
    }

    /**
     * @param  list<string>  $flags
     * @param  ?array{table: string, column: string}  $reference
     * @param  list<string>  $options
     */
    private function type(array $flags, ?array $reference, array $options): string
    {
        return match (true) {
            $reference !== null => 'reference',
            $options !== [] => 'enum',
            in_array('boolean', $flags, true) => 'boolean',
            in_array('integer', $flags, true) => 'integer',
            in_array('numeric', $flags, true) => 'number',
            in_array('date', $flags, true) => 'date',
            in_array('email', $flags, true) => 'email',
            in_array('array', $flags, true) => 'object',
            default => 'string',
        };
    }

    private function label(string $name, ?string $attribute, string $purpose): string
    {
        if (filled($attribute)) {
            return Str::ucfirst((string) $attribute);
        }

        if ($purpose !== '' && mb_strlen($purpose) <= 40) {
            return Str::ucfirst($purpose);
        }

        return Str::ucfirst(str_replace(['_id', '_', '.'], ['', ' ', ' › '], $name));
    }

    /**
     * @return array{flags: list<string>, options: list<string>, reference: ?array{table: string, column: string}, max: ?int}
     */
    private function normalizeRules(mixed $ruleSet): array
    {
        return RuleSetInspector::inspect($ruleSet);
    }

    /**
     * @param  class-string<FormRequest>  $requestClass
     * @return array<string, mixed>
     */
    private function rules(string $requestClass, ?string $routeName): array
    {
        return FormRequestIntrospector::rules($requestClass, $routeName);
    }

    /**
     * @param  class-string<FormRequest>  $requestClass
     * @return array<string, string>
     */
    private function requestAttributes(string $requestClass, ?string $routeName): array
    {
        return FormRequestIntrospector::attributes($requestClass, $routeName);
    }

    /**
     * @return array<string, string>
     */
    private function columnComments(?string $table): array
    {
        if ($table === null || ! Schema::hasTable($table)) {
            return [];
        }

        $comments = [];
        foreach (Schema::getColumns($table) as $column) {
            $comments[(string) $column['name']] = (string) ($column['comment'] ?? '');
        }

        return $comments;
    }
}
