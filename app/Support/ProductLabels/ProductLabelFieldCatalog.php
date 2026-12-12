<?php

namespace App\Support\ProductLabels;

use App\Enums\EntityType;
use App\Models\CustomFieldDefinition;
use App\Services\CustomField\CustomFieldService;
use Illuminate\Support\Collection;

class ProductLabelFieldCatalog
{
    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    public static function forSourceType(string $sourceType): array
    {
        return self::build($sourceType);
    }

    /**
     * @param  Collection<int, CustomFieldDefinition>|null  $productDefinitions
     * @param  Collection<int, CustomFieldDefinition>|null  $assetDefinitions
     * @return list<array{key: string, label: string, group: string}>
     */
    public static function build(
        string $sourceType,
        ?Collection $productDefinitions = null,
        ?Collection $assetDefinitions = null,
    ): array {
        $productDefinitions ??= app(CustomFieldService::class)->getDefinitions(EntityType::Product);
        $assetDefinitions ??= app(CustomFieldService::class)->getDefinitions(EntityType::Asset);

        $shared = self::sharedFields();

        if ($sourceType === 'asset') {
            return array_merge(
                self::assetBaseFields(),
                self::productBaseFields(),
                self::customFieldEntries($productDefinitions, 'produto.custom.', 'Produto'),
                self::customFieldEntries($assetDefinitions, 'bem.custom.', 'Bem'),
                $shared,
            );
        }

        return array_merge(
            self::productBaseFields(),
            self::customFieldEntries($productDefinitions, 'produto.custom.', 'Produto'),
            $shared,
        );
    }

    /**
     * @return list<string>
     */
    public static function allowedKeys(string $sourceType): array
    {
        return array_column(self::build($sourceType), 'key');
    }

    public static function isAllowedFieldPath(string $path, string $sourceType): bool
    {
        if (in_array($path, self::allowedKeys($sourceType), true)) {
            return true;
        }

        if ($sourceType === 'product') {
            return (bool) preg_match('/^produto\.custom\.[a-z0-9_]+$/', $path);
        }

        return (bool) preg_match('/^(produto|bem)\.custom\.[a-z0-9_]+$/', $path);
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function sharedFields(): array
    {
        return [
            ['key' => 'filial.nome', 'label' => 'Filial — nome', 'group' => 'Filial'],
            ['key' => 'filial.documento', 'label' => 'Filial — documento', 'group' => 'Filial'],
            ['key' => 'filial.logo', 'label' => 'Filial — logo (URL)', 'group' => 'Filial'],
            ['key' => 'data.hoje', 'label' => 'Data de hoje', 'group' => 'Sistema'],
        ];
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function productBaseFields(): array
    {
        return [
            ['key' => 'produto.nome', 'label' => 'Produto — nome', 'group' => 'Produto'],
            ['key' => 'produto.sku', 'label' => 'Produto — SKU', 'group' => 'Produto'],
            ['key' => 'produto.gtin', 'label' => 'Produto — GTIN', 'group' => 'Produto'],
            ['key' => 'produto.preco', 'label' => 'Produto — preço', 'group' => 'Produto'],
            ['key' => 'produto.unidade', 'label' => 'Produto — unidade', 'group' => 'Produto'],
            ['key' => 'produto.ncm', 'label' => 'Produto — NCM', 'group' => 'Produto'],
            ['key' => 'produto.categoria', 'label' => 'Produto — categoria', 'group' => 'Produto'],
            ['key' => 'produto.imagem', 'label' => 'Produto — imagem (URL)', 'group' => 'Produto'],
        ];
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function assetBaseFields(): array
    {
        return [
            ['key' => 'bem.serial', 'label' => 'Bem — nº série', 'group' => 'Bem'],
            ['key' => 'bem.patrimonio', 'label' => 'Bem — patrimônio', 'group' => 'Bem'],
            ['key' => 'bem.status', 'label' => 'Bem — situação', 'group' => 'Bem'],
            ['key' => 'bem.deposito', 'label' => 'Bem — depósito', 'group' => 'Bem'],
        ];
    }

    /**
     * @param  Collection<int, CustomFieldDefinition>  $definitions
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function customFieldEntries(Collection $definitions, string $prefix, string $entityLabel): array
    {
        return $definitions
            ->map(fn ($definition) => [
                'key' => $prefix.$definition->key,
                'label' => $entityLabel.' — '.$definition->label,
                'group' => $definition->group ?: 'Campos customizados',
            ])
            ->values()
            ->all();
    }
}
