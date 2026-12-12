<?php

namespace App\Support\Schema;

final class ColumnCommentParser
{
    /**
     * @return array{
     *     purpose: string,
     *     enum_values: array<string, string>,
     *     foreign_key: ?string,
     *     logical_foreign_key: ?string,
     *     format: ?string,
     *     php_ref: ?string,
     *     raw: string,
     * }
     */
    public static function parse(?string $comment): array
    {
        $comment = trim((string) $comment);

        if ($comment === '') {
            return self::empty($comment);
        }

        $enumValues = [];
        $foreignKey = null;
        $logicalForeignKey = null;
        $format = null;
        $phpRef = null;
        $purpose = $comment;

        if (preg_match('/\bEnum:\s*(.+?)(?=\.\s*(?:FK|FK lógica|Formato|Ref):|$)/u', $comment, $match)) {
            $enumValues = self::parseEnumPairs(trim($match[1], ' .'));
            $purpose = trim(str_replace($match[0], '', $comment));
        }

        if (preg_match('/\bFK lógica:\s*([a-z0-9_]+\.[a-z0-9_]+)/iu', $comment, $match)) {
            $logicalForeignKey = strtolower($match[1]);
        }

        if (preg_match('/\bFK:\s*([a-z0-9_]+\.[a-z0-9_]+)/iu', $comment, $match)) {
            $foreignKey = strtolower($match[1]);
        }

        if (preg_match('/\bFormato:\s*(.+?)(?=\.\s*(?:Enum|FK|FK lógica|Ref):|$)/u', $comment, $match)) {
            $format = trim($match[1], ' .');
        }

        if (preg_match('/\bRef:\s*([A-Za-z0-9\\\\]+)/u', $comment, $match)) {
            $phpRef = $match[1];
        }

        $purpose = trim(preg_replace('/\.\s*(Enum|FK|FK lógica|Formato|Ref):.+$/u', '', $comment) ?? $comment);
        $purpose = rtrim($purpose, '.');

        return [
            'purpose' => $purpose,
            'enum_values' => $enumValues,
            'foreign_key' => $foreignKey,
            'logical_foreign_key' => $logicalForeignKey,
            'format' => $format,
            'php_ref' => $phpRef,
            'raw' => $comment,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function parseEnumPairs(string $segment): array
    {
        $values = [];
        $parts = preg_split('/\s*;\s*/', $segment) ?: [];

        foreach ($parts as $part) {
            if (preg_match('/^([^=]+)=(.+)$/', trim($part), $match)) {
                $values[trim($match[1])] = trim($match[2]);
            }
        }

        return $values;
    }

    /**
     * @return array{
     *     purpose: string,
     *     enum_values: array<string, string>,
     *     foreign_key: ?string,
     *     logical_foreign_key: ?string,
     *     format: ?string,
     *     php_ref: ?string,
     *     raw: string,
     * }
     */
    private static function empty(string $comment): array
    {
        return [
            'purpose' => '',
            'enum_values' => [],
            'foreign_key' => null,
            'logical_foreign_key' => null,
            'format' => null,
            'php_ref' => null,
            'raw' => $comment,
        ];
    }
}
