import FormField from '@/Components/Form/FormField';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import FormModalLayout from '@/Layouts/FormModalLayout';
import {
    buildLabelPrintUrl,
    extractTokensFromDesign,
    suggestMappings,
} from '@/utils/labelPrintUtils';
import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

function itemKey(item, sourceType) {
    return sourceType === 'asset' ? item.id : item.id;
}

function itemLabel(item, sourceType) {
    if (sourceType === 'asset') {
        return item.serial_number || item.asset_tag || item.id;
    }

    return item.name;
}

function itemSubtitle(item, sourceType) {
    if (sourceType === 'asset') {
        return item.asset_tag || '—';
    }

    return item.sku || '—';
}

export default function LabelPrintModal({
    show,
    onClose,
    sourceType: initialSourceType = 'product',
    products = [],
    assets = [],
    productLabels = [],
    printConfigs = [],
    labelFieldCatalog = { product: [], asset: [] },
    defaultProductLabelId = null,
    defaultPrintConfigId = null,
}) {
    const defaultLabelId = defaultProductLabelId
        ?? productLabels.find((label) => label.is_default)?.id
        ?? productLabels[0]?.id
        ?? '';

    const [printConfigId, setPrintConfigId] = useState(defaultPrintConfigId ?? '');
    const [productLabelId, setProductLabelId] = useState(defaultLabelId);
    const [sourceType, setSourceType] = useState(initialSourceType);
    const [mappings, setMappings] = useState({});
    const [skipCells, setSkipCells] = useState(0);
    const [saveName, setSaveName] = useState('');
    const [showSaveForm, setShowSaveForm] = useState(false);
    const { open: openPrintPreview } = usePrintPreview();

    const items = sourceType === 'asset' ? assets : products;
    const [quantities, setQuantities] = useState(() => (
        Object.fromEntries(items.map((item) => [item.id, 1]))
    ));

    useEffect(() => {
        if (!show) {
            return;
        }

        setQuantities(Object.fromEntries(items.map((item) => [item.id, 1])));
    }, [show, items]);

    const selectedLabel = useMemo(
        () => productLabels.find((label) => label.id === productLabelId) ?? null,
        [productLabels, productLabelId],
    );

    const tokens = useMemo(
        () => extractTokensFromDesign(selectedLabel?.design),
        [selectedLabel],
    );

    const fieldOptions = labelFieldCatalog[sourceType] ?? [];

    useEffect(() => {
        if (!show || printConfigId) {
            return;
        }

        setMappings((current) => {
            const next = { ...current };
            let changed = false;

            tokens.forEach((token) => {
                if (!(token in next)) {
                    next[token] = suggestMappings([token], sourceType)[token] ?? '';
                    changed = true;
                }
            });

            Object.keys(next).forEach((token) => {
                if (!tokens.includes(token)) {
                    delete next[token];
                    changed = true;
                }
            });

            return changed ? next : current;
        });
    }, [tokens, sourceType, show, printConfigId]);

    useEffect(() => {
        if (!printConfigId) {
            return;
        }

        const config = printConfigs.find((entry) => entry.id === printConfigId);
        if (!config) {
            return;
        }

        setProductLabelId(config.product_label_id);
        setSourceType(config.source_type);
        setMappings(config.placeholder_mappings ?? {});
    }, [printConfigId, printConfigs]);

    const printParams = useMemo(() => {
        if (items.length === 0) {
            return null;
        }

        if (!printConfigId && (!productLabelId || tokens.length === 0)) {
            return null;
        }

        if (!printConfigId && tokens.some((token) => !mappings[token])) {
            return null;
        }

        return buildLabelPrintUrl({
            productLabelId,
            printConfigId: printConfigId || null,
            sourceType,
            mappings,
            productIds: sourceType === 'product' ? items.map((item) => item.id) : [],
            assetIds: sourceType === 'asset' ? items.map((item) => item.id) : [],
            quantities,
            skipCells,
        });
    }, [items, printConfigId, productLabelId, tokens, mappings, sourceType, quantities, skipCells]);

    const printUrl = useMemo(() => {
        if (!printParams) {
            return null;
        }

        return `${absoluteRoute('products.labels.print')}?${printParams.toString()}`;
    }, [printParams]);

    const pdfUrl = useMemo(() => {
        if (!printParams) {
            return null;
        }

        const params = new URLSearchParams(printParams);
        params.set('format', 'pdf');

        return `${absoluteRoute('products.labels.print')}?${params.toString()}`;
    }, [printParams]);

    const handleSaveConfig = () => {
        if (!saveName.trim() || !productLabelId || tokens.some((token) => !mappings[token])) {
            return;
        }

        router.post(route('settings.product-label-print-configs.store'), {
            name: saveName.trim(),
            product_label_id: productLabelId,
            source_type: sourceType,
            placeholder_mappings: mappings,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setShowSaveForm(false);
                setSaveName('');
            },
        });
    };

    if (!show) {
        return null;
    }

    return (
        <>
            <FormModalLayout title="Imprimir etiquetas" icon="print" onClose={onClose} size="xl" tourOverlay="show">
                <div className="space-y-4">
                    {productLabels.length === 0 ? (
                        <p className="text-sm text-amber-700 dark:text-amber-300">
                            Cadastre um modelo de etiqueta em Configurações → Etiquetas antes de imprimir.
                        </p>
                    ) : (
                        <>
                            <FormField label="Configuração salva">
                                <select
                                    className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                                    value={printConfigId}
                                    onChange={(e) => {
                                        const value = e.target.value;
                                        setPrintConfigId(value);
                                        if (!value) {
                                            setMappings(suggestMappings(tokens, sourceType));
                                        }
                                    }}
                                >
                                    <option value="">Personalizada (mapear agora)</option>
                                    {printConfigs.map((config) => (
                                        <option key={config.id} value={config.id}>
                                            {config.name} — {config.source_type === 'asset' ? 'Bens' : 'Produtos'}
                                        </option>
                                    ))}
                                </select>
                            </FormField>

                            <div className="grid gap-4 md:grid-cols-2">
                                <FormField label="Modelo de etiqueta">
                                    <select
                                        className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                                        value={productLabelId}
                                        disabled={!!printConfigId}
                                        onChange={(e) => {
                                            setPrintConfigId('');
                                            setProductLabelId(e.target.value);
                                            setMappings({});
                                        }}
                                    >
                                        {productLabels.map((label) => (
                                            <option key={label.id} value={label.id}>
                                                {label.name}{label.is_default ? ' (padrão)' : ''}
                                            </option>
                                        ))}
                                    </select>
                                </FormField>

                                <FormField label="Origem dos dados">
                                    <select
                                        className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                                        value={sourceType}
                                        disabled={!!printConfigId || items.length > 0}
                                        onChange={(e) => {
                                            setPrintConfigId('');
                                            setSourceType(e.target.value);
                                            setMappings({});
                                        }}
                                    >
                                        <option value="product">Produto</option>
                                        <option value="asset">Bem seriado</option>
                                    </select>
                                </FormField>
                            </div>

                            {tokens.length > 0 && !printConfigId && (
                                <div>
                                    <p className="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                                        Mapeamento de placeholders
                                    </p>
                                    <div className="overflow-hidden rounded-md border border-gray-200 dark:border-gray-700">
                                        <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                                            <thead className="bg-gray-50 dark:bg-gray-900/50">
                                                <tr>
                                                    <th className="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Placeholder</th>
                                                    <th className="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Campo</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                                {tokens.map((token) => (
                                                    <tr key={token}>
                                                        <td className="px-3 py-2 font-mono text-xs">{token}</td>
                                                        <td className="px-3 py-2">
                                                            <select
                                                                className="block w-full rounded-md border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900"
                                                                value={mappings[token] ?? ''}
                                                                onChange={(e) => setMappings((current) => ({
                                                                    ...current,
                                                                    [token]: e.target.value,
                                                                }))}
                                                            >
                                                                <option value="">Selecione…</option>
                                                                {Object.entries(
                                                                    fieldOptions.reduce((groups, field) => {
                                                                        const group = field.group || 'Outros';
                                                                        if (!groups[group]) {
                                                                            groups[group] = [];
                                                                        }
                                                                        groups[group].push(field);
                                                                        return groups;
                                                                    }, {}),
                                                                ).map(([group, fields]) => (
                                                                    <optgroup key={group} label={group}>
                                                                        {fields.map((field) => (
                                                                            <option key={field.key} value={field.key}>
                                                                                {field.label}
                                                                            </option>
                                                                        ))}
                                                                    </optgroup>
                                                                ))}
                                                            </select>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}

                            {printConfigId && (
                                <p className="rounded-md bg-indigo-50 px-3 py-2 text-sm text-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-200">
                                    Usando configuração salva. O mapeamento de placeholders será aplicado automaticamente.
                                </p>
                            )}

                            <FormField label="Pular células iniciais (folha parcial)">
                                <TextInput
                                    type="number"
                                    min="0"
                                    value={skipCells}
                                    onChange={(e) => setSkipCells(Number(e.target.value) || 0)}
                                />
                            </FormField>

                            {items.length > 0 ? (
                                <div>
                                    <p className="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                                        {sourceType === 'asset' ? 'Bens selecionados' : 'Produtos selecionados'}
                                    </p>
                                    <div className="max-h-48 space-y-2 overflow-y-auto rounded-md border border-gray-200 p-3 dark:border-gray-700">
                                        {items.map((item) => (
                                            <div key={itemKey(item, sourceType)} className="flex items-center justify-between gap-3">
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium">{itemLabel(item, sourceType)}</p>
                                                    <p className="truncate text-xs text-gray-500">{itemSubtitle(item, sourceType)}</p>
                                                </div>
                                                <TextInput
                                                    type="number"
                                                    min="1"
                                                    className="w-20"
                                                    value={quantities[item.id] ?? 1}
                                                    onChange={(e) => setQuantities((current) => ({
                                                        ...current,
                                                        [item.id]: Math.max(1, Number(e.target.value) || 1),
                                                    }))}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ) : (
                                <p className="text-sm text-amber-700 dark:text-amber-300">
                                    Selecione {sourceType === 'asset' ? 'bens' : 'produtos'} na listagem antes de imprimir.
                                </p>
                            )}

                            {!printConfigId && tokens.length > 0 && (
                                <div className="rounded-md border border-dashed border-gray-300 p-3 dark:border-gray-700">
                                    {!showSaveForm ? (
                                        <SecondaryButton type="button" icon="floppy-disk" onClick={() => setShowSaveForm(true)}>
                                            Salvar configuração para reutilizar
                                        </SecondaryButton>
                                    ) : (
                                        <div className="flex flex-wrap items-end gap-2">
                                            <FormField label="Nome da configuração" className="min-w-[16rem] flex-1">
                                                <TextInput
                                                    value={saveName}
                                                    onChange={(e) => setSaveName(e.target.value)}
                                                    placeholder="Ex.: Prateleira — produto"
                                                />
                                            </FormField>
                                            <SecondaryButton type="button" onClick={() => setShowSaveForm(false)}>Cancelar</SecondaryButton>
                                            <PrimaryButton type="button" onClick={handleSaveConfig} disabled={!saveName.trim()}>
                                                Salvar
                                            </PrimaryButton>
                                        </div>
                                    )}
                                </div>
                            )}
                        </>
                    )}

                    <div className="flex justify-end gap-2">
                        <SecondaryButton type="button" onClick={onClose}>Cancelar</SecondaryButton>
                        <SecondaryButton
                            type="button"
                            icon="file-pdf"
                            disabled={!pdfUrl}
                            onClick={() => openPrintPreview(pdfUrl, 'Etiquetas (PDF)')}
                        >
                            PDF
                        </SecondaryButton>
                        <PrimaryButton
                            type="button"
                            icon="print"
                            disabled={!printUrl}
                            onClick={() => openPrintPreview(printUrl, 'Etiquetas')}
                        >
                            Imprimir
                        </PrimaryButton>
                    </div>
                </div>
            </FormModalLayout>
        </>
    );
}
