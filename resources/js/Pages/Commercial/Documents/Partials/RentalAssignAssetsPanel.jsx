import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import PrimaryButton from '@/Components/PrimaryButton';
import {
    formatAssetOptionLabel,
    normalizeItemAssetIds,
    serialSlotCount,
} from '@/utils/rentalAssetSelection';
import { router } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useMemo, useState } from 'react';

function pendingSlots(item, commitments) {
    const assigned = commitments.filter(
        (entry) => String(entry.product_id) === String(item.product_id) && entry.asset_id,
    ).length;
    const total = serialSlotCount(item.quantity);

    return Math.max(0, total - assigned);
}

export default function RentalAssignAssetsPanel({ rental, onClose }) {
    const [productAssetsMap, setProductAssetsMap] = useState({});
    const [loadingProductAssets, setLoadingProductAssets] = useState({});
    const [selections, setSelections] = useState({});
    const [processing, setProcessing] = useState(false);

    const pendingItems = useMemo(() => {
        return (rental?.items ?? [])
            .map((item) => ({
                item,
                slots: pendingSlots(item, rental?.commitments ?? []),
            }))
            .filter(({ item, slots }) => {
                if (!item.product_id || slots <= 0) {
                    return false;
                }

                const controlMode = item.product?.control_mode;

                return controlMode === 'serialized';
            });
    }, [rental]);

    const fetchProductAssets = useCallback(async (productId) => {
        const key = String(productId);

        setLoadingProductAssets((prev) => ({ ...prev, [key]: true }));

        try {
            const { data: payload } = await axios.get(route('api.lookup.products.assets', productId));
            setProductAssetsMap((prev) => ({ ...prev, [key]: payload.assets ?? [] }));
        } catch {
            setProductAssetsMap((prev) => ({ ...prev, [key]: [] }));
        } finally {
            setLoadingProductAssets((prev) => ({ ...prev, [key]: false }));
        }
    }, []);

    useEffect(() => {
        pendingItems.forEach(({ item }) => {
            const key = String(item.product_id);
            if (!productAssetsMap[key] && !loadingProductAssets[key]) {
                fetchProductAssets(item.product_id);
            }
        });
    }, [fetchProductAssets, loadingProductAssets, pendingItems, productAssetsMap]);

    const updateSelection = (productId, slotIndex, assetId) => {
        const key = String(productId);
        const current = normalizeItemAssetIds({ asset_ids: selections[key] ?? [], quantity: slotIndex + 1 });
        current[slotIndex] = assetId;
        setSelections((prev) => ({ ...prev, [key]: current }));
    };

    const submit = () => {
        const items = pendingItems
            .map(({ item, slots }) => {
                const assetIds = (selections[String(item.product_id)] ?? []).filter(Boolean).slice(0, slots);

                return assetIds.length
                    ? { product_id: item.product_id, asset_ids: assetIds }
                    : null;
            })
            .filter(Boolean);

        if (!items.length) {
            return;
        }

        setProcessing(true);

        router.post(route('commercial.rentals.assign-assets', rental.id), {
            items,
            ...(onClose ? { _modal: 'show-rental', _record: rental.id } : {}),
        }, {
            preserveScroll: true,
            onFinish: () => setProcessing(false),
        });
    };

    if (!pendingItems.length) {
        return null;
    }

    return (
        <section className="rounded-xl border border-amber-200 bg-amber-50/60 p-4 dark:border-amber-900/40 dark:bg-amber-950/20">
            <h3 className="text-sm font-semibold text-amber-900 dark:text-amber-100">
                Definir bens pendentes
            </h3>
            <p className="mt-1 text-sm text-amber-800/90 dark:text-amber-200/90">
                Esta locação foi aprovada sem todos os bens informados. Selecione os equipamentos abaixo.
            </p>

            <div className="mt-4 space-y-4">
                {pendingItems.map(({ item, slots }) => {
                    const key = String(item.product_id);
                    const assets = productAssetsMap[key] ?? [];
                    const loadingAssets = loadingProductAssets[key];
                    const selected = normalizeItemAssetIds({ asset_ids: selections[key] ?? [], quantity: slots });
                    const productLabel = item.product?.name ?? item.description ?? 'Produto';

                    return (
                        <div key={key} className="rounded-lg border border-amber-100 bg-white/80 p-3 dark:border-amber-900/30 dark:bg-gray-900/40">
                            <p className="mb-3 text-sm font-medium text-gray-800 dark:text-gray-100">
                                {productLabel}
                                <span className="ml-2 font-normal text-gray-500">
                                    · {slots} {slots === 1 ? 'bem pendente' : 'bens pendentes'}
                                </span>
                            </p>
                            {loadingAssets ? (
                                <p className="text-sm text-gray-500">Carregando bens…</p>
                            ) : (
                                <div className="space-y-3">
                                    {selected.map((value, slotIndex) => (
                                        <FormField
                                            key={`${key}-${slotIndex}`}
                                            label={`Bem ${slotIndex + 1}`}
                                            required
                                            span={12}
                                        >
                                            <Select
                                                value={value ?? ''}
                                                onChange={(event) => updateSelection(item.product_id, slotIndex, event.target.value)}
                                                allowEmpty
                                                emptyLabel="Selecione o bem"
                                            >
                                                {assets.map((asset) => (
                                                    <option key={asset.id} value={asset.id}>
                                                        {formatAssetOptionLabel(asset)}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                                    ))}
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>

            <div className="mt-4">
                <PrimaryButton type="button" onClick={submit} disabled={processing}>
                    Vincular bens selecionados
                </PrimaryButton>
            </div>
        </section>
    );
}
