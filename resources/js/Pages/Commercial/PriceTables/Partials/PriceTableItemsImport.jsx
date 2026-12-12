import CompactFormModal from '@/Components/CompactFormModal';
import FileDropField from '@/Components/FileDropField';
import CsvColumnMapper from '@/Components/Import/CsvColumnMapper';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { parseCurrencyInput } from '@/utils/formErrors';
import {
    isColumnMapValid,
    parseCsvFileFull,
    parseCsvFilePreview,
    suggestColumnMap,
} from '@/utils/csvImport';
import axios from 'axios';
import { useMemo, useState } from 'react';

const IMPORT_SCHEMA = [
    {
        key: 'sku',
        label: 'SKU / Código',
        required: true,
        aliases: ['codigo', 'code', 'referencia', 'ref'],
    },
    {
        key: 'unit_price',
        label: 'Preço',
        required: true,
        aliases: ['preco', 'price', 'valor', 'unit_price'],
    },
];

const SKU_BATCH_SIZE = 500;

async function resolveProductsBySku(skus) {
    const unique = [...new Set(skus.map((sku) => String(sku).trim()).filter(Boolean))];
    const resolved = {};

    for (let offset = 0; offset < unique.length; offset += SKU_BATCH_SIZE) {
        const batch = unique.slice(offset, offset + SKU_BATCH_SIZE);
        const { data } = await axios.post(route('api.lookup.products.resolve-skus'), { skus: batch });
        Object.assign(resolved, data.products ?? {});
    }

    const notFound = unique.filter((sku) => !resolved[sku]);

    return { products: resolved, notFound };
}

function mapCsvRows(rows, sourceColumns, columnMap) {
    const skuIndex = sourceColumns.indexOf(columnMap.sku);
    const priceIndex = sourceColumns.indexOf(columnMap.unit_price);

    return rows
        .map((row) => {
            const sku = String(row[skuIndex] ?? '').trim();
            if (!sku) {
                return null;
            }

            const unitPrice = parseCurrencyInput(row[priceIndex] ?? '');

            return {
                sku,
                unit_price: unitPrice,
            };
        })
        .filter(Boolean);
}

function itemFromProduct(product, unitPrice, existingId = null) {
    return {
        id: existingId,
        product_id: product.id,
        product_label: product.label,
        product: {
            name: product.name,
            sku: product.sku,
            sale_price: product.sale_price,
        },
        unit_price: unitPrice || product.sale_price || '',
    };
}

function mergeImportedItems(currentItems, mappedRows, resolvedProducts) {
    const next = [...currentItems];
    const indexByProductId = new Map(
        next.map((item, index) => [String(item.product_id), index]),
    );

    let added = 0;
    let updated = 0;
    let skipped = 0;

    for (const row of mappedRows) {
        const product = resolvedProducts[row.sku];

        if (!product) {
            skipped += 1;
            continue;
        }

        const existingIndex = indexByProductId.get(String(product.id));

        if (existingIndex != null) {
            next[existingIndex] = {
                ...next[existingIndex],
                unit_price: row.unit_price || next[existingIndex].unit_price,
            };
            updated += 1;
            continue;
        }

        const item = itemFromProduct(product, row.unit_price);
        indexByProductId.set(String(product.id), next.length);
        next.push(item);
        added += 1;
    }

    return { items: next, added, updated, skipped };
}

export default function PriceTableItemsImport({ show, onClose, items, onImport }) {
    const [step, setStep] = useState('upload');
    const [file, setFile] = useState(null);
    const [parseError, setParseError] = useState(null);
    const [sourceColumns, setSourceColumns] = useState([]);
    const [previewRows, setPreviewRows] = useState([]);
    const [allRows, setAllRows] = useState([]);
    const [totalRows, setTotalRows] = useState(0);
    const [columnMap, setColumnMap] = useState({});
    const [importing, setImporting] = useState(false);
    const [result, setResult] = useState(null);

    const mappingReady = isColumnMapValid(IMPORT_SCHEMA, columnMap);

    const reset = () => {
        setStep('upload');
        setFile(null);
        setParseError(null);
        setSourceColumns([]);
        setPreviewRows([]);
        setAllRows([]);
        setTotalRows(0);
        setColumnMap({});
        setImporting(false);
        setResult(null);
    };

    const handleClose = () => {
        reset();
        onClose?.();
    };

    const handleFileChange = async (nextFile) => {
        setFile(nextFile);
        setParseError(null);
        setResult(null);

        if (!nextFile) {
            setStep('upload');
            setSourceColumns([]);
            setPreviewRows([]);
            setAllRows([]);
            setColumnMap({});

            return;
        }

        try {
            const [preview, full] = await Promise.all([
                parseCsvFilePreview(nextFile),
                parseCsvFileFull(nextFile),
            ]);

            if (preview.header.length === 0) {
                setParseError('A planilha não possui cabeçalho ou está vazia.');
                setStep('upload');

                return;
            }

            setSourceColumns(preview.header);
            setPreviewRows(preview.rows);
            setAllRows(full.rows);
            setTotalRows(full.totalRows);
            setColumnMap(suggestColumnMap(IMPORT_SCHEMA, preview.header));
            setStep('mapping');
        } catch {
            setParseError('Não foi possível ler a planilha. Verifique se o arquivo é um CSV válido.');
            setStep('upload');
        }
    };

    const runImport = async () => {
        if (!mappingReady) {
            setParseError('Mapeie SKU e preço unitário antes de importar.');

            return;
        }

        setImporting(true);
        setParseError(null);

        try {
            const mappedRows = mapCsvRows(allRows, sourceColumns, columnMap);
            const uniqueSkus = mappedRows.map((row) => row.sku);
            const { products, notFound } = await resolveProductsBySku(uniqueSkus);
            const mergeResult = mergeImportedItems(items, mappedRows, products);

            onImport(mergeResult.items);

            setResult({
                total: mappedRows.length,
                added: mergeResult.added,
                updated: mergeResult.updated,
                notFound,
                skippedEmpty: allRows.length - mappedRows.length,
            });
            setStep('done');
        } catch {
            setParseError('Falha ao importar. Tente novamente.');
        } finally {
            setImporting(false);
        }
    };

    const templateCsv = useMemo(
        () => 'sku;preco\nBET-400;350,00\nBET-200;220,00',
        [],
    );

    const downloadTemplate = () => {
        const blob = new Blob([templateCsv], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'modelo-tabela-precos.csv';
        link.click();
        URL.revokeObjectURL(url);
    };

    return (
        <CompactFormModal
            show={show}
            title="Importar preços via CSV"
            subtitle="Carregue uma planilha com SKU e preço."
            maxWidth="2xl"
            onClose={handleClose}
            tourOverlay="create"
        >
            <div className="space-y-4">
                {step === 'upload' && (
                    <>
                        <p className="text-sm text-gray-500 dark:text-gray-400">
                            Use ponto e vírgula ou vírgula como separador. Colunas sugeridas:{' '}
                            <span className="font-mono text-xs">sku</span>,{' '}
                            <span className="font-mono text-xs">preco</span>.
                        </p>
                        <FileDropField
                            accept=".csv,text/csv"
                            file={file}
                            hint="Arraste o CSV ou clique para selecionar"
                            onChange={handleFileChange}
                        />
                        <SecondaryButton type="button" icon="fa-download" onClick={downloadTemplate}>
                            Baixar modelo CSV
                        </SecondaryButton>
                    </>
                )}

                {step === 'mapping' && (
                    <>
                        <p className="text-sm text-gray-500 dark:text-gray-400">
                            {totalRows.toLocaleString('pt-BR')} linha(s) detectada(s) no arquivo{' '}
                            <span className="font-medium text-gray-700 dark:text-gray-200">{file?.name}</span>.
                        </p>
                        <CsvColumnMapper
                            schemaFields={IMPORT_SCHEMA}
                            sourceColumns={sourceColumns}
                            columnMap={columnMap}
                            previewRows={previewRows}
                            onChange={setColumnMap}
                        />
                    </>
                )}

                {step === 'done' && result && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50/80 p-4 text-sm text-emerald-900 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-100">
                        <p className="font-semibold">Importação concluída</p>
                        <ul className="mt-2 space-y-1">
                            <li>{result.added.toLocaleString('pt-BR')} produto(s) adicionado(s)</li>
                            <li>{result.updated.toLocaleString('pt-BR')} preço(s) atualizado(s)</li>
                            {result.notFound.length > 0 && (
                                <li className="text-amber-700 dark:text-amber-300">
                                    {result.notFound.length.toLocaleString('pt-BR')} SKU(s) não encontrado(s)
                                    {result.notFound.length <= 5
                                        ? `: ${result.notFound.join(', ')}`
                                        : `: ${result.notFound.slice(0, 5).join(', ')}…`}
                                </li>
                            )}
                        </ul>
                    </div>
                )}

                {parseError && (
                    <p className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-200">
                        {parseError}
                    </p>
                )}

                <div className="flex flex-wrap justify-end gap-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                    {step === 'mapping' && (
                        <SecondaryButton type="button" onClick={() => setStep('upload')}>
                            Voltar
                        </SecondaryButton>
                    )}
                    {step === 'done' ? (
                        <PrimaryButton type="button" onClick={handleClose}>
                            Fechar
                        </PrimaryButton>
                    ) : (
                        <>
                            <SecondaryButton type="button" onClick={handleClose}>
                                Cancelar
                            </SecondaryButton>
                            {step === 'mapping' && (
                                <PrimaryButton
                                    type="button"
                                    icon="fa-file-import"
                                    disabled={!mappingReady || importing}
                                    onClick={runImport}
                                >
                                    {importing ? 'Importando…' : `Importar ${totalRows.toLocaleString('pt-BR')} linha(s)`}
                                </PrimaryButton>
                            )}
                        </>
                    )}
                </div>
            </div>
        </CompactFormModal>
    );
}
