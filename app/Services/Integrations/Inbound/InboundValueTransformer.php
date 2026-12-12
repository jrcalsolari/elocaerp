<?php

namespace App\Services\Integrations\Inbound;

use App\Ai\Support\ErpDataQuery\ErpDataQueryCatalog;
use App\Models\InboundWebhookRecordLink;
use App\Services\Integrations\Inbound\Exceptions\InboundTransformException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pipeline de transformações por campo do de/para. Cada passo é {fn, ...parâmetros}.
 */
class InboundValueTransformer
{
    public function __construct(
        private readonly PayloadPathResolver $paths,
        private readonly ErpDataQueryCatalog $catalog,
    ) {}

    /**
     * Catálogo exibido na tela (rótulo, parâmetros e exemplo).
     *
     * @return list<array{fn: string, label: string, group: string, hint: string, params: list<array{name: string, label: string, type: string, placeholder?: string, options?: list<array{value: string, label: string}>}>}>
     */
    public static function catalog(): array
    {
        return [
            ['fn' => 'trim', 'label' => 'Remover espaços', 'group' => 'Texto', 'hint' => '"  Ana " → "Ana"', 'params' => []],
            ['fn' => 'upper', 'label' => 'MAIÚSCULAS', 'group' => 'Texto', 'hint' => '"sp" → "SP"', 'params' => []],
            ['fn' => 'lower', 'label' => 'minúsculas', 'group' => 'Texto', 'hint' => '"ANA@X.COM" → "ana@x.com"', 'params' => []],
            ['fn' => 'digits_only', 'label' => 'Só dígitos', 'group' => 'Texto', 'hint' => '"123.456.789-09" → "12345678909"', 'params' => []],
            ['fn' => 'truncate', 'label' => 'Cortar no tamanho', 'group' => 'Texto', 'hint' => 'Limita a N caracteres', 'params' => [
                ['name' => 'length', 'label' => 'Máximo de caracteres', 'type' => 'number', 'placeholder' => '255'],
            ]],
            ['fn' => 'replace', 'label' => 'Substituir texto', 'group' => 'Texto', 'hint' => 'Troca um trecho por outro', 'params' => [
                ['name' => 'search', 'label' => 'Procurar', 'type' => 'text'],
                ['name' => 'replace', 'label' => 'Trocar por', 'type' => 'text'],
            ]],
            ['fn' => 'template', 'label' => 'Montar texto', 'group' => 'Texto', 'hint' => '"{$.first} {$.last}" → "Ana Souza"', 'params' => [
                ['name' => 'template', 'label' => 'Modelo', 'type' => 'text', 'placeholder' => 'Pedido {$.id} - {$.customer.name}'],
            ]],
            ['fn' => 'number', 'label' => 'Número', 'group' => 'Números e datas', 'hint' => '"1.234,50" → 1234.5', 'params' => [
                ['name' => 'decimal', 'label' => 'Separador decimal', 'type' => 'select', 'options' => [
                    ['value' => 'auto', 'label' => 'Detectar'],
                    ['value' => ',', 'label' => 'Vírgula (1.234,50)'],
                    ['value' => '.', 'label' => 'Ponto (1,234.50)'],
                ]],
            ]],
            ['fn' => 'cents_to_decimal', 'label' => 'Centavos → reais', 'group' => 'Números e datas', 'hint' => '12990 → 129.90', 'params' => []],
            ['fn' => 'date', 'label' => 'Data', 'group' => 'Números e datas', 'hint' => '"25/12/2026" → 2026-12-25', 'params' => [
                ['name' => 'format', 'label' => 'Formato recebido', 'type' => 'select', 'options' => [
                    ['value' => 'auto', 'label' => 'Detectar (ISO, timestamp)'],
                    ['value' => 'd/m/Y', 'label' => 'dd/mm/aaaa'],
                    ['value' => 'm/d/Y', 'label' => 'mm/dd/aaaa'],
                    ['value' => 'Y-m-d', 'label' => 'aaaa-mm-dd'],
                    ['value' => 'timestamp', 'label' => 'Timestamp Unix'],
                ]],
            ]],
            ['fn' => 'boolean', 'label' => 'Sim/Não', 'group' => 'Números e datas', 'hint' => '"yes", "1", "sim" → verdadeiro', 'params' => []],
            ['fn' => 'value_map', 'label' => 'De-para de valores', 'group' => 'Valores', 'hint' => '"paid" → "approved"', 'params' => [
                ['name' => 'map', 'label' => 'Valores', 'type' => 'map'],
                ['name' => 'fallback', 'label' => 'Valor não listado', 'type' => 'select', 'options' => [
                    ['value' => 'keep', 'label' => 'Manter original'],
                    ['value' => 'null', 'label' => 'Deixar vazio'],
                    ['value' => 'error', 'label' => 'Recusar o evento'],
                ]],
            ]],
            ['fn' => 'default', 'label' => 'Valor padrão', 'group' => 'Valores', 'hint' => 'Usado quando vier vazio', 'params' => [
                ['name' => 'value', 'label' => 'Valor', 'type' => 'text'],
            ]],
            ['fn' => 'lookup', 'label' => 'Buscar no ERP', 'group' => 'Relacionamentos', 'hint' => 'CNPJ → cliente; SKU → produto', 'params' => [
                ['name' => 'table', 'label' => 'Tabela', 'type' => 'table'],
                ['name' => 'column', 'label' => 'Comparar com a coluna', 'type' => 'column'],
                ['name' => 'digits', 'label' => 'Comparar só dígitos', 'type' => 'boolean'],
            ]],
            ['fn' => 'link_lookup', 'label' => 'ID externo já recebido', 'group' => 'Relacionamentos', 'hint' => 'ID do cliente na loja → cliente no ERP', 'params' => [
                ['name' => 'entity_key', 'label' => 'Destino que recebeu o ID', 'type' => 'target'],
            ]],
        ];
    }

    /**
     * @return list<string>
     */
    public static function functionNames(): array
    {
        return array_column(self::catalog(), 'fn');
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    public function apply(mixed $value, array $steps, InboundMappingContext $context): mixed
    {
        foreach ($steps as $step) {
            $value = $this->applyStep($value, (array) $step, $context);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function applyStep(mixed $value, array $step, InboundMappingContext $context): mixed
    {
        $fn = (string) ($step['fn'] ?? '');

        if ($fn === 'default') {
            return $this->isBlank($value) ? ($step['value'] ?? null) : $value;
        }

        if ($fn === 'template') {
            return $this->template((string) ($step['template'] ?? ''), $context);
        }

        if ($this->isBlank($value)) {
            return $value;
        }

        return match ($fn) {
            'trim' => is_string($value) ? trim($value) : $value,
            'upper' => is_scalar($value) ? mb_strtoupper((string) $value) : $value,
            'lower' => is_scalar($value) ? mb_strtolower((string) $value) : $value,
            'digits_only' => is_scalar($value) ? preg_replace('/\D+/', '', (string) $value) : $value,
            'truncate' => is_scalar($value) ? Str::limit((string) $value, max(1, (int) ($step['length'] ?? 255)), '') : $value,
            'replace' => is_scalar($value) ? str_replace((string) ($step['search'] ?? ''), (string) ($step['replace'] ?? ''), (string) $value) : $value,
            'number' => $this->number($value, (string) ($step['decimal'] ?? 'auto')),
            'cents_to_decimal' => round($this->number($value, '.') / 100, 2),
            'date' => $this->date($value, (string) ($step['format'] ?? 'auto')),
            'boolean' => $this->boolean($value),
            'value_map' => $this->valueMap($value, (array) ($step['map'] ?? []), (string) ($step['fallback'] ?? 'keep')),
            'lookup' => $this->lookup($value, (string) ($step['table'] ?? ''), (string) ($step['column'] ?? ''), (bool) ($step['digits'] ?? false), $context),
            'link_lookup' => $this->linkLookup($value, (string) ($step['entity_key'] ?? ''), $context),
            default => throw new InboundTransformException("Transformação desconhecida: {$fn}."),
        };
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '') || $value === [];
    }

    private function number(mixed $value, string $decimal): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = preg_replace('/[^\d,.\-]/', '', (string) $value) ?? '';

        if ($decimal === 'auto') {
            $lastComma = strrpos($text, ',');
            $lastDot = strrpos($text, '.');
            $decimal = $lastComma !== false && ($lastDot === false || $lastComma > $lastDot) ? ',' : '.';
        }

        $text = $decimal === ','
            ? str_replace(['.', ','], ['', '.'], $text)
            : str_replace(',', '', $text);

        if (! is_numeric($text)) {
            throw new InboundTransformException("\"{$value}\" não é um número.");
        }

        return (float) $text;
    }

    private function date(mixed $value, string $format): string
    {
        try {
            if ($format === 'timestamp' || ($format === 'auto' && is_numeric($value))) {
                $seconds = (int) $value;
                if ($seconds > 9_999_999_999) {
                    $seconds = intdiv($seconds, 1000);
                }

                return CarbonImmutable::createFromTimestamp($seconds, config('app.timezone'))->toDateString();
            }

            $date = $format === 'auto'
                ? CarbonImmutable::parse((string) $value)
                : CarbonImmutable::createFromFormat('!'.$format, trim((string) $value));

            if ($date === false || $date === null) {
                throw new InboundTransformException("\"{$value}\" não é uma data no formato {$format}.");
            }

            return $date->toDateString();
        } catch (InboundTransformException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new InboundTransformException("\"{$value}\" não é uma data válida.");
        }
    }

    private function boolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(mb_strtolower(trim((string) $value)), ['1', 'true', 'yes', 'y', 'sim', 's', 'on', 'ativo', 'active'], true);
    }

    /**
     * @param  array<mixed>  $map
     */
    private function valueMap(mixed $value, array $map, string $fallback): mixed
    {
        $pairs = [];
        foreach ($map as $key => $entry) {
            if (is_array($entry) && array_key_exists('from', $entry)) {
                $pairs[(string) $entry['from']] = $entry['to'] ?? null;
            } else {
                $pairs[(string) $key] = $entry;
            }
        }

        $key = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;

        if (array_key_exists($key, $pairs)) {
            return $pairs[$key];
        }

        return match ($fallback) {
            'null' => null,
            'error' => throw new InboundTransformException("Valor \"{$key}\" não está no de-para."),
            default => $value,
        };
    }

    private function template(string $template, InboundMappingContext $context): string
    {
        return (string) preg_replace_callback('/\{(\$[^}]*)\}/', function (array $match) use ($context) {
            $path = $match[1];
            $value = str_starts_with($path, '$root')
                ? $this->paths->get($context->payload, '$'.substr($path, 5))
                : $this->paths->get($context->scope(), $path);

            return is_scalar($value) ? (string) $value : '';
        }, $template);
    }

    private function lookup(mixed $value, string $table, string $column, bool $digits, InboundMappingContext $context): ?string
    {
        if (! $this->catalog->isAllowed($table) || ! $this->catalog->hasColumn($table, $column)) {
            throw new InboundTransformException("Busca em {$table}.{$column} não é permitida.");
        }

        if ($context->actingUser !== null && ! in_array($table, $this->catalog->tablesVisibleTo($context->actingUser), true)) {
            throw new InboundTransformException("O usuário executor não pode consultar {$table}.");
        }

        $needle = is_scalar($value) ? trim((string) $value) : '';
        if ($needle === '') {
            return null;
        }

        $query = DB::table($table);
        if (Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        if ($digits) {
            $needle = preg_replace('/\D+/', '', $needle) ?? '';
            $driver = DB::connection()->getDriverName();
            $expression = $driver === 'sqlite'
                ? "replace(replace(replace(replace({$column}, '.', ''), '-', ''), '/', ''), ' ', '')"
                : "regexp_replace({$column}, '[^0-9]', '')";
            $query->whereRaw("{$expression} = ?", [$needle]);
        } else {
            $query->where($column, $needle);
        }

        $id = $query->value('id');

        if ($id === null) {
            throw new InboundTransformException("Nenhum registro em {$table} com {$column} = \"{$needle}\".");
        }

        return (string) $id;
    }

    private function linkLookup(mixed $value, string $entityKey, InboundMappingContext $context): string
    {
        $externalId = is_scalar($value) ? (string) $value : '';

        $internalId = InboundWebhookRecordLink::query()
            ->where('source_system', $context->sourceSystem)
            ->where('entity_key', $entityKey)
            ->where('external_id', $externalId)
            ->value('internal_id');

        if ($internalId === null) {
            throw new InboundTransformException("ID externo \"{$externalId}\" ainda não foi recebido como {$entityKey}.");
        }

        return (string) $internalId;
    }
}
