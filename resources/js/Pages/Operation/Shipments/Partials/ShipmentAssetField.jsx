import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { formatAssetOptionLabel } from '@/utils/rentalAssetSelection';
import axios from 'axios';
import { useEffect, useState } from 'react';

const PROBE_LIMIT = 21;
const SEARCH_LIMIT = 20;

export default function ShipmentAssetField({
    productId,
    value = '',
    label = '',
    excludedIds = [],
    onChange,
}) {
    const [query, setQuery] = useState('');
    const [assets, setAssets] = useState([]);
    const [mode, setMode] = useState('loading');
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (!productId) {
            return undefined;
        }

        let cancelled = false;
        setLoading(true);
        setMode('loading');
        setQuery('');

        axios.get(route('api.lookup.products.assets', productId), {
            params: { purpose: 'shipment', limit: PROBE_LIMIT },
        }).then(({ data }) => {
            if (cancelled) {
                return;
            }

            const rows = data.assets ?? [];

            if (rows.length >= PROBE_LIMIT) {
                setAssets(rows.slice(0, SEARCH_LIMIT));
                setMode('search');
            } else {
                setAssets(rows);
                setMode('select');
            }
        }).catch(() => {
            if (!cancelled) {
                setAssets([]);
                setMode('search');
            }
        }).finally(() => {
            if (!cancelled) {
                setLoading(false);
            }
        });

        return () => {
            cancelled = true;
        };
    }, [productId]);

    useEffect(() => {
        if (mode !== 'search') {
            return undefined;
        }

        let cancelled = false;
        const handle = window.setTimeout(() => {
            setLoading(true);

            axios.get(route('api.lookup.products.assets', productId), {
                params: { purpose: 'shipment', q: query.trim(), limit: SEARCH_LIMIT },
            }).then(({ data }) => {
                if (!cancelled) {
                    setAssets(data.assets ?? []);
                }
            }).catch(() => {
                if (!cancelled) {
                    setAssets([]);
                }
            }).finally(() => {
                if (!cancelled) {
                    setLoading(false);
                }
            });
        }, 250);

        return () => {
            cancelled = true;
            window.clearTimeout(handle);
        };
    }, [mode, productId, query]);

    const blocked = new Set((excludedIds || []).map(String).filter((id) => id && id !== String(value)));
    const options = assets.filter((asset) => !blocked.has(String(asset.id)));

    if (mode === 'loading') {
        return <p className="text-sm text-gray-500">Carregando bens…</p>;
    }

    if (mode === 'select') {
        return (
            <Select
                value={value ?? ''}
                onChange={(event) => {
                    const asset = options.find((row) => String(row.id) === event.target.value);
                    onChange(event.target.value, asset ? formatAssetOptionLabel(asset) : '');
                }}
                required
            >
                <option value="">Selecione o equipamento</option>
                {options.map((asset) => (
                    <option key={asset.id} value={asset.id}>
                        {formatAssetOptionLabel(asset)}
                    </option>
                ))}
            </Select>
        );
    }

    if (value) {
        return (
            <div className="flex items-center justify-between gap-2 rounded-md border border-gray-200 px-3 py-2 dark:border-gray-700">
                <span className="min-w-0 truncate text-sm text-gray-800 dark:text-gray-100">
                    {label || 'Equipamento selecionado'}
                </span>
                <button
                    type="button"
                    className="shrink-0 text-xs font-medium text-indigo-600"
                    onClick={() => onChange('', '')}
                >
                    Trocar
                </button>
            </div>
        );
    }

    return (
        <div>
            <TextInput
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder="Buscar série ou patrimônio..."
                className="block w-full"
                aria-label="Buscar equipamento"
            />
            <div className="mt-1 max-h-40 overflow-y-auto rounded-md border border-gray-200 dark:border-gray-700">
                {loading && <p className="px-3 py-2 text-xs text-gray-500">Buscando…</p>}
                {!loading && options.length === 0 && (
                    <p className="px-3 py-2 text-xs text-gray-500">Nenhum equipamento disponível para esta busca.</p>
                )}
                {options.map((asset) => (
                    <button
                        key={asset.id}
                        type="button"
                        className="block w-full truncate px-3 py-1.5 text-left text-sm hover:bg-gray-50 dark:hover:bg-gray-800"
                        onClick={() => onChange(asset.id, formatAssetOptionLabel(asset))}
                    >
                        {formatAssetOptionLabel(asset)}
                    </button>
                ))}
            </div>
        </div>
    );
}
