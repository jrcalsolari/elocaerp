<?php

namespace App\Ai\Support\ScreenActions;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;
use ReflectionProperty;
use Throwable;
use UnitEnum;

/**
 * Lê o FormRequest da tela e devolve o schema do payload que o agente precisa montar: campos, obrigatórios,
 * tipos, opções (in/enum) e relações (exists → tabela a consultar com LookupRecordsTool).
 */
class FormRequestSchemaReader
{
    private const FILE_RULES = ['file', 'image', 'mimes', 'mimetypes', 'extensions'];

    private const TYPE_RULES = ['string', 'integer', 'numeric', 'boolean', 'array', 'date', 'uuid', 'email', 'json', 'decimal'];

    /**
     * Regras cruas do FormRequest, resolvidas no contexto da request informada (rotas com registro vinculado).
     *
     * @param  class-string<FormRequest>  $formRequestClass
     * @return array<string, list<mixed>>
     */
    public function rules(string $formRequestClass, ?Request $request = null): array
    {
        try {
            $form = $this->make($formRequestClass, $request);
            $rules = method_exists($form, 'rules') ? (array) app()->call([$form, 'rules']) : [];
        } catch (Throwable) {
            return [];
        }

        return collect($rules)
            ->map(fn ($rule) => is_string($rule) ? explode('|', $rule) : (is_array($rule) ? array_values($rule) : [$rule]))
            ->all();
    }

    /**
     * Ação que exige arquivo enviado (ex.: retorno CNAB) não é executável pelo assistente; anexos opcionais
     * apenas ficam de fora do payload.
     *
     * @param  class-string<FormRequest>  $formRequestClass
     */
    public function requiresFile(string $formRequestClass): bool
    {
        foreach ($this->rules($formRequestClass) as $rules) {
            $names = collect($rules)->filter(fn ($rule) => is_string($rule))->map(fn (string $rule) => Str::before($rule, ':'));

            if ($names->contains('required') && $names->intersect(self::FILE_RULES)->isNotEmpty()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Schema legível do payload. Campos de lista (items.*.x) viram um campo array com item_fields.
     *
     * @param  class-string<FormRequest>  $formRequestClass
     * @param  string|null  $table  tabela principal da tela, para descrever campos pelo comentário da coluna
     * @return array<string, array<string, mixed>>
     */
    public function describe(string $formRequestClass, ?Request $request = null, ?string $table = null, ?string $connection = null): array
    {
        $rules = $this->rules($formRequestClass, $request);
        $attributes = $this->attributes($formRequestClass, $request);
        $comments = $this->columnComments($table, $connection);
        $fields = [];

        foreach ($rules as $key => $fieldRules) {
            $field = $this->describeField((string) $key, $fieldRules, $attributes, $comments);

            if (! str_contains((string) $key, '.*')) {
                $fields[$key] = [...($fields[$key] ?? []), ...$field];

                continue;
            }

            $parent = Str::before((string) $key, '.*');
            $child = ltrim(Str::after((string) $key, $parent.'.*'), '.');
            $fields[$parent] ??= ['type' => 'array'];

            if ($child === '') {
                $fields[$parent]['item'] = $field;
            } else {
                $fields[$parent]['item_fields'][$child] = $field;
            }
        }

        return $fields;
    }

    /**
     * Relações (exists) declaradas no FormRequest: campo => tabela, coluna e filtros fixos da regra.
     *
     * @param  class-string<FormRequest>  $formRequestClass
     * @return array<string, array{table: string, column: string, filters: array<string, mixed>}>
     */
    public function relations(string $formRequestClass, ?Request $request = null): array
    {
        $relations = [];

        foreach ($this->rules($formRequestClass, $request) as $key => $fieldRules) {
            foreach ($fieldRules as $rule) {
                $relation = $this->relationFromRule($rule);

                if ($relation !== null) {
                    $relations[(string) $key] = $relation;
                }
            }
        }

        return $relations;
    }

    /**
     * Campos de data (regra date ou date_format), inclusive dentro de listas (items.*.due_date).
     *
     * @param  class-string<FormRequest>  $formRequestClass
     * @return list<string>
     */
    public function dateFields(string $formRequestClass, ?Request $request = null): array
    {
        return collect($this->rules($formRequestClass, $request))
            ->filter(fn (array $fieldRules) => collect($fieldRules)->contains(
                fn ($rule) => is_string($rule) && in_array(Str::before($rule, ':'), ['date', 'date_format'], true),
            ))
            ->keys()
            ->map(fn ($key) => (string) $key)
            ->values()
            ->all();
    }

    /**
     * Opções aceitas por campo (in/enum): campo => lista de {value, label}.
     *
     * @param  class-string<FormRequest>  $formRequestClass
     * @return array<string, list<array{value: string, label: string}>>
     */
    public function options(string $formRequestClass, ?Request $request = null): array
    {
        $options = [];

        foreach ($this->rules($formRequestClass, $request) as $key => $fieldRules) {
            foreach ($fieldRules as $rule) {
                $found = $this->optionsFromRule($rule);

                if ($found !== null) {
                    $options[(string) $key] = $found;
                }
            }
        }

        return $options;
    }

    /**
     * @param  class-string<FormRequest>  $formRequestClass
     * @return array<string, string>
     */
    public function attributes(string $formRequestClass, ?Request $request = null): array
    {
        try {
            $form = $this->make($formRequestClass, $request);

            return array_filter((array) $form->attributes(), 'is_string');
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  class-string<FormRequest>  $formRequestClass
     */
    private function make(string $formRequestClass, ?Request $request): FormRequest
    {
        /** @var FormRequest $form */
        $form = $formRequestClass::createFrom($request ?? Request::create('/', 'POST'));
        $form->setContainer(app());
        $form->setRedirector(app(Redirector::class));
        $form->setUserResolver($request?->getUserResolver() ?? fn () => auth()->user());

        return $form;
    }

    /**
     * @param  list<mixed>  $rules
     * @param  array<string, string>  $attributes
     * @param  array<string, string>  $comments
     * @return array<string, mixed>
     */
    private function describeField(string $key, array $rules, array $attributes, array $comments): array
    {
        $names = collect($rules)->filter(fn ($value) => is_string($value))->map(fn (string $rule) => Str::before($rule, ':'))->values();
        $leaf = Str::afterLast($key, '.');
        $label = $attributes[$key] ?? null;
        $field = array_filter([
            'label' => $label,
            'description' => $label === null ? ($comments[$leaf] ?? null) : null,
            'required' => $names->contains('required') ? true : ($names->contains(fn (string $name) => str_starts_with($name, 'required_')) ? 'conditional' : false),
            'nullable' => $names->contains('nullable') ?: null,
            'type' => $names->first(fn (string $name) => in_array($name, self::TYPE_RULES, true)),
        ], fn ($value) => $value !== null);

        foreach ($rules as $rule) {
            if (is_string($rule) && in_array(Str::before($rule, ':'), ['min', 'max', 'size', 'after', 'before', 'after_or_equal', 'before_or_equal', 'date_format', 'digits', 'digits_between', 'regex', 'required_if', 'required_unless', 'required_with', 'required_without', 'prohibited_if', 'gt', 'gte', 'lt', 'lte'], true)) {
                $field['constraints'][] = $rule;
            }

            $relation = $this->relationFromRule($rule);

            if ($relation !== null) {
                $field['relation'] = $relation;
                $field['lookup'] = 'use LookupRecordsTool com este campo para obter o id';
            }

            $options = $this->optionsFromRule($rule);

            if ($options !== null) {
                $field['options'] = $options;
            }
        }

        return $field;
    }

    /**
     * @return array{table: string, column: string, filters: array<string, mixed>}|null
     */
    private function relationFromRule(mixed $rule): ?array
    {
        if ($rule instanceof Exists) {
            $table = (string) $this->readProperty($rule, 'table');
            $column = (string) ($this->readProperty($rule, 'column') ?? 'id');
            $filters = collect((array) $this->readProperty($rule, 'wheres'))
                ->filter(fn ($where) => is_array($where) && isset($where['column']) && ! ($where['value'] instanceof Closure))
                ->mapWithKeys(fn (array $where) => [$where['column'] => $this->normalizeWhereValue($where['value'])])
                ->all();

            return ['table' => $this->tableName($table), 'column' => $column === 'NULL' ? 'id' : $column, 'filters' => [...$filters, ...$this->callbackFilters($rule, $table)]];
        }

        if (! is_string($rule) || ! str_starts_with($rule, 'exists:')) {
            return null;
        }

        $parts = explode(',', Str::after($rule, 'exists:'));
        $filters = [];

        for ($index = 2; isset($parts[$index], $parts[$index + 1]); $index += 2) {
            $filters[$parts[$index]] = $this->normalizeWhereValue($parts[$index + 1]);
        }

        return [
            'table' => $this->tableName($parts[0]),
            'column' => ($parts[1] ?? 'id') !== '' && ($parts[1] ?? 'NULL') !== 'NULL' ? $parts[1] : 'id',
            'filters' => $filters,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>|null
     */
    private function optionsFromRule(mixed $rule): ?array
    {
        if ($rule instanceof Enum) {
            $type = $this->readProperty($rule, 'type');

            if (! is_string($type) || ! enum_exists($type)) {
                return null;
            }

            $only = (array) ($this->readProperty($rule, 'only') ?? []);
            $except = (array) ($this->readProperty($rule, 'except') ?? []);

            return collect($type::cases())
                ->filter(fn (UnitEnum $case) => ($only === [] || in_array($case, $only, true)) && ! in_array($case, $except, true))
                ->map(fn (UnitEnum $case) => [
                    'value' => (string) ($case instanceof BackedEnum ? $case->value : $case->name),
                    'label' => method_exists($case, 'label') ? (string) $case->label() : $case->name,
                ])
                ->values()
                ->all();
        }

        if ($rule instanceof In) {
            $rule = (string) $rule;
        }

        if (! is_string($rule) || ! str_starts_with($rule, 'in:')) {
            return null;
        }

        return collect(str_getcsv(Str::after($rule, 'in:'), ',', '"', '\\'))
            ->map(fn (string $value) => ['value' => $value, 'label' => $value])
            ->values()
            ->all();
    }

    /**
     * Comentários das colunas da tabela principal (documentam o campo quando o FormRequest não tem rótulo).
     *
     * @return array<string, string>
     */
    private function columnComments(?string $table, ?string $connection): array
    {
        if ($table === null) {
            return [];
        }

        try {
            return collect(Schema::connection($connection)->getColumns($table))
                ->filter(fn (array $column) => filled($column['comment'] ?? null))
                ->mapWithKeys(fn (array $column) => [$column['name'] => Str::limit((string) $column['comment'], 160)])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    private function tableName(string $table): string
    {
        if (class_exists($table) && is_subclass_of($table, Model::class)) {
            return (new $table)->getTable();
        }

        return Str::afterLast($table, '.');
    }

    /**
     * Filtros que a regra guarda como callback (whereIn, where com closure): aplicados num query builder que
     * nunca é executado, só para ler as condições simples de igualdade e de lista.
     *
     * @return array<string, mixed>
     */
    private function callbackFilters(Exists $rule, string $table): array
    {
        $callbacks = (array) $this->readProperty($rule, 'using');

        if ($callbacks === []) {
            return [];
        }

        $query = DB::connection('tenant')->query()->from($this->tableName($table));

        try {
            foreach ($callbacks as $callback) {
                if ($callback instanceof Closure) {
                    $callback($query);
                }
            }
        } catch (Throwable) {
            return [];
        }

        return collect($query->wheres)
            ->filter(fn (array $where) => isset($where['column']) && (($where['type'] === 'In' && ! empty($where['values'])) || ($where['type'] === 'Basic' && $where['operator'] === '=')))
            ->mapWithKeys(fn (array $where) => [
                Str::afterLast($where['column'], '.') => $where['type'] === 'In'
                    ? array_values(array_map(fn ($value) => $this->normalizeWhereValue($value), $where['values']))
                    : $this->normalizeWhereValue($where['value']),
            ])
            ->all();
    }

    private function normalizeWhereValue(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value, '"\'');

            return match (strtolower($value)) {
                'true' => true,
                'false' => false,
                'null' => null,
                default => is_numeric($value) ? $value + 0 : $value,
            };
        }

        return $value instanceof BackedEnum ? $value->value : $value;
    }

    private function readProperty(object $object, string $property): mixed
    {
        $class = $object::class;

        while ($class !== false && ! property_exists($class, $property)) {
            $class = get_parent_class($class);
        }

        if ($class === false) {
            return null;
        }

        return (new ReflectionProperty($class, $property))->getValue($object);
    }
}
