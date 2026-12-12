import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import {
    collectSelectedAssetIds,
    formatAssetOptionLabel,
    isSerializedRentalProduct,
    normalizeItemAssetIds,
    serialSlotCount,
} from '@/utils/rentalAssetSelection';

export default function RentalItemAssetFields({
    item,
    itemIndex,
    items,
    products,
    productAssetsMap,
    loadingProductAssets,
    required = false,
    onChangeAsset,
    errors = {},
}) {
    if (!item.product_id || !isSerializedRentalProduct(item.product_id, products)) {
        return null;
    }

    const assets = productAssetsMap[String(item.product_id)] ?? [];
    const loadingAssets = loadingProductAssets[String(item.product_id)];
    const assetIds = normalizeItemAssetIds(item);
    const slotCount = serialSlotCount(item.quantity);
    const productLabel = products.find((entry) => String(entry.id) === String(item.product_id))?.name ?? 'Produto';

    return (
        <div className="mt-3 rounded-lg border border-dashed border-gray-200 p-3 dark:border-gray-700">
            <p className="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                Bens · {productLabel}
            </p>
            {loadingAssets ? (
                <p className="text-sm text-gray-500 dark:text-gray-400">
                    <i className="fa-solid fa-spinner fa-spin mr-2" aria-hidden />
                    Carregando bens disponíveis…
                </p>
            ) : (
                <div className="space-y-3">
                    {assetIds.map((selectedAssetId, slotIndex) => {
                        const unavailableIds = collectSelectedAssetIds(items, itemIndex, slotIndex);
                        const availableAssets = assets.filter(
                            (asset) => !unavailableIds.includes(String(asset.id))
                                || String(asset.id) === String(selectedAssetId),
                        );

                        return (
                            <FormField
                                key={`asset-${itemIndex}-${slotIndex}`}
                                label={slotCount === 1 ? 'Bem' : `Unidade ${slotIndex + 1}`}
                                required={required}
                                span={12}
                                error={errors[`items.${itemIndex}.asset_ids`] ?? errors[`items.${itemIndex}.asset_ids.${slotIndex}`]}
                            >
                                <Select
                                    value={selectedAssetId ?? ''}
                                    onChange={(event) => onChangeAsset(itemIndex, slotIndex, event.target.value)}
                                    allowEmpty
                                    emptyLabel={required ? 'Selecione o bem' : 'Definir depois'}
                                >
                                    {availableAssets.map((asset) => (
                                        <option key={asset.id} value={asset.id}>
                                            {formatAssetOptionLabel(asset)}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
