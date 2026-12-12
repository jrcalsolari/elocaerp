<?php

declare(strict_types=1);

namespace App\Support\Validation;

use BackedEnum;
use Illuminate\Contracts\Validation\Rule as LegacyRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum as EnumRule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;
use ReflectionProperty;
use Stringable;
use Throwable;

/**
 * Lê um conjunto de regras de validação (string "a|b", array, objetos Rule) e devolve o que interessa
 * para descrever o campo: flags (required, integer, date…), opções (in/enum) e a tabela referenciada (exists).
 */
final class RuleSetInspector
{
    /**
     * @return array{flags: list<string>, options: list<string>, reference: ?array{table: string, column: string}, max: ?int}
     */
    public static function inspect(mixed $ruleSet): array
    {
        $rules = is_string($ruleSet) ? explode('|', $ruleSet) : (array) $ruleSet;
        $flags = [];
        $options = [];
        $reference = null;
        $max = null;

        foreach ($rules as $rule) {
            if (is_string($rule)) {
                [$ruleName, $parameters] = array_pad(explode(':', $rule, 2), 2, null);
                $flags[] = $ruleName;

                if ($ruleName === 'in' && $parameters !== null) {
                    $options = array_map(fn ($value) => trim($value, '"\''), str_getcsv($parameters, ',', '"', ''));
                }

                if ($ruleName === 'exists' && $parameters !== null) {
                    $parts = explode(',', $parameters);
                    $reference = ['table' => self::table($parts[0]), 'column' => $parts[1] ?? 'id'];
                }

                if ($ruleName === 'max' && is_numeric($parameters)) {
                    $max = (int) $parameters;
                }

                continue;
            }

            if ($rule instanceof Exists) {
                $parts = explode(',', Str::after((string) $rule, 'exists:'));
                $reference = ['table' => self::table(trim($parts[0], '"')), 'column' => trim($parts[1] ?? 'id', '"')];

                continue;
            }

            if ($rule instanceof In) {
                $options = array_map(fn ($value) => trim($value, '"\''), str_getcsv(Str::after((string) $rule, 'in:'), ',', '"', ''));

                continue;
            }

            if ($rule instanceof EnumRule) {
                $options = self::enumOptions($rule);

                continue;
            }

            if ($rule instanceof Stringable && ! $rule instanceof ValidationRule && ! $rule instanceof LegacyRule) {
                $flags[] = Str::before((string) $rule, ':');
            }
        }

        return ['flags' => array_values(array_unique($flags)), 'options' => $options, 'reference' => $reference, 'max' => $max];
    }

    /**
     * "connection.table" ou classe de model viram só o nome da tabela.
     */
    private static function table(string $table): string
    {
        if (class_exists($table)) {
            try {
                return (new $table)->getTable();
            } catch (Throwable) {
                return $table;
            }
        }

        return str_contains($table, '.') ? Str::afterLast($table, '.') : $table;
    }

    /**
     * @return list<string>
     */
    private static function enumOptions(EnumRule $rule): array
    {
        try {
            $enumClass = (new ReflectionProperty($rule, 'type'))->getValue($rule);
            $only = (new ReflectionProperty($rule, 'only'))->getValue($rule);
            $except = (new ReflectionProperty($rule, 'except'))->getValue($rule);
        } catch (Throwable) {
            return [];
        }

        if (! is_string($enumClass) || ! enum_exists($enumClass)) {
            return [];
        }

        return collect($enumClass::cases())
            ->filter(fn ($case) => $only === [] || in_array($case, $only, true))
            ->reject(fn ($case) => in_array($case, $except, true))
            ->map(fn ($case) => $case instanceof BackedEnum ? (string) $case->value : $case->name)
            ->values()
            ->all();
    }
}
