import { RecordShowHero, ShowDetailField, ShowFieldGrid, ShowSection, themeFromStatus } from '@/Components/RecordShow';
import DataTable from '@/Components/DataTable';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import { assetStatusLabel } from '@/utils/assetStatus';
import { formatDate } from '@/utils/datetime';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { router, useForm } from '@inertiajs/react';
import { useConfirm } from '@/Components/ConfirmDialog';

const formatDateTime = (value) =>
    value ? new Date(value).toLocaleString('pt-BR') : '—';

export default function AssetShowPanel({
    product,
    record,
    transitions = [],
    saleReversal = null,
    hasLedgerHistory = false,
    canTransfer = false,
    warehouses = [],
    branches = [],
    customFieldDefinitions = [],
    assetStatusCatalog = [],
    listReloadExtras = {},
}) {
    const asset = record;
    const confirm = useConfirm();
    const customFieldEntries = (customFieldDefinitions ?? [])
        .map((definition) => ({
            label: definition.label,
            value: asset?.custom_fields?.[definition.key],
        }))
        .filter((entry) => entry.value !== null && entry.value !== undefined && entry.value !== '');

    const formatCustomFieldValue = (value) => {
        if (typeof value === 'boolean') {
            return value ? 'Sim' : 'Não';
        }

        return String(value);
    };
    const meterForm = useForm({
        meter_type: 'horimetro',
        value: '',
        read_at: '',
    });

    const transferForm = useForm({
        to_warehouse_id: warehouses[0]?.id ?? '',
        to_branch_id: branches[0]?.id ?? '',
        notes: '',
    });

    const refresh = () => {
        if (route().current() === 'products.assets.show') {
            router.reload({ only: ['asset', 'transitions'], preserveScroll: true });
            return;
        }

        const isCatalog = route().current() === 'products.equipments.index';
        const isNestedInProductList = route().current() === 'products.index';
        const data = {
            ...listReloadExtras,
            ...(isCatalog
                ? { _modal: 'show', _record: asset.id }
                : {
                    tab: 'bens',
                    ...(isNestedInProductList
                        ? { _asset_modal: 'show', _asset_record: asset.id }
                        : { _modal: 'show', _record: asset.id }),
                }),
        };

        reloadListData(
            data,
            isCatalog
                ? ['items', 'filters', 'summary', 'charts', 'highlights', 'modalProps', 'assetStatusCatalog']
                : [
                    'assets',
                    'assetFilters',
                    'assetTqlSchema',
                    'assetFieldLabels',
                    'assetModalProps',
                    'modalProps',
                ],
        );
    };

    const submitMeter = (e) => {
        e.preventDefault();
        meterForm.post(route('products.assets.meters.store', [product.id, asset.id]), {
            preserveScroll: true,
            onSuccess: () => {
                meterForm.reset('value', 'read_at');
                refresh();
            },
        });
    };

    const submitTransfer = (e) => {
        e.preventDefault();
        transferForm.post(route('products.assets.transfer', [product.id, asset.id]), {
            preserveScroll: true,
            onSuccess: () => {
                transferForm.reset('notes');
                refresh();
            },
        });
    };

    const transition = (status) => {
        router.post(
            route('products.assets.transition', [product.id, asset.id]),
            { status },
            {
                preserveScroll: true,
                onSuccess: refresh,
            },
        );
    };

    // QA2-COM-053: bem vendido por engano volta à frota com motivo e entrada de estorno (sem venda aprovada).
    const reverseSale = async () => {
        if (!saleReversal?.allowed) {
            await confirm({
                title: 'Desfazer venda do bem',
                message: saleReversal?.message ?? 'Este bem não pode voltar à frota por aqui.',
                confirmLabel: 'Entendi',
                cancelLabel: 'Voltar',
            });

            return;
        }

        const reason = await confirm({
            title: 'Desfazer venda do bem?',
            message: 'O bem volta a "Disponível" na frota, com uma entrada de estorno no estoque de locação. Use só para bem marcado como vendido por engano.',
            confirmLabel: 'Desfazer venda',
            cancelLabel: 'Voltar',
            prompt: {
                label: 'Motivo',
                placeholder: 'Ex.: venda lançada no bem errado',
                minLength: 3,
            },
        });

        if (typeof reason !== 'string') {
            return;
        }

        router.post(
            route('products.assets.reverse-sale', [product.id, asset.id]),
            { reason },
            {
                preserveScroll: true,
                onSuccess: refresh,
                onError: (errors) => confirm({
                    title: 'Não foi possível desfazer a venda',
                    message: errors.reason ?? 'Tente novamente.',
                    confirmLabel: 'Entendi',
                    cancelLabel: 'Voltar',
                }),
            },
        );
    };

    const heroActions = [
        ...transitions.map((item) => ({
            key: `transition-${item.value}`,
            label: item.label,
            icon: 'arrow-right-arrow-left',
            variant: transitions.length === 1 ? 'primary' : undefined,
            menu: transitions.length > 2,
            section: 'Mudar situação',
            onClick: () => transition(item.value),
        })),
        ...(saleReversal ? [{
            key: 'reverse-sale',
            label: 'Desfazer venda',
            icon: 'rotate-left',
            section: 'Mudar situação',
            onClick: reverseSale,
        }] : []),
    ];

    const columns = [
        { key: 'meter_type', label: 'Tipo', render: (row) => row.meter_type },
        { key: 'value', label: 'Valor', render: (row) => Number(row.value).toLocaleString('pt-BR') },
        { key: 'read_at', label: 'Leitura em', render: (row) => formatDateTime(row.read_at) },
    ];

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(asset.status)}
                eyebrow="Bem seriado"
                eyebrowIcon="barcode"
                title={asset.asset_tag || asset.serial_number || product?.name || 'Bem'}
                subtitle={[asset.manufacturer, asset.model].filter(Boolean).join(' · ') || product?.name}
                badge={(
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-white/80 px-2.5 py-1 text-xs font-semibold text-gray-700 ring-1 ring-inset ring-gray-200 dark:bg-gray-900/70 dark:text-gray-200 dark:ring-gray-700">
                        <span className="h-1.5 w-1.5 rounded-full bg-current opacity-60" aria-hidden="true" />
                        {assetStatusLabel(asset.status, assetStatusCatalog)}
                    </span>
                )}
                facts={[
                    { label: 'Patrimônio', icon: 'tag', value: asset.asset_tag || '—' },
                    { label: 'Série', icon: 'barcode', value: asset.serial_number || '—' },
                    { label: 'Depósito', icon: 'warehouse', value: asset.warehouse?.name ?? '—' },
                    { label: 'Filial', icon: 'building', value: asset.branch?.name ?? '—' },
                ]}
                actions={heroActions}
            />
            <ShowSection title="Identificação" icon="id-card">
                <ShowFieldGrid columns={3}>
                    <ShowDetailField label="Tipo" value={asset.asset_type?.name} />
                    <ShowDetailField label="Patrimônio" value={asset.asset_tag} />
                    <ShowDetailField label="Série" value={asset.serial_number} />
                    <ShowDetailField label="Produto" value={product?.name} />
                    <ShowDetailField label="Depósito" value={asset.warehouse?.name} />
                    <ShowDetailField label="Filial" value={asset.branch?.name} />
                    <ShowDetailField
                        label="Compra"
                        value={asset.purchased_at ? formatDate(asset.purchased_at) : null}
                    />
                    <ShowDetailField label="Ano fab." value={asset.manufactured_year} />
                </ShowFieldGrid>
            </ShowSection>

            {customFieldEntries.length > 0 && (
                <ShowSection title="Campos extras" icon="list">
                    <dl className="grid gap-4 sm:grid-cols-2">
                        {customFieldEntries.map((entry) => (
                            <ShowDetailField
                                key={entry.label}
                                label={entry.label}
                                value={formatCustomFieldValue(entry.value)}
                            />
                        ))}
                    </dl>
                </ShowSection>
            )}

            {(hasLedgerHistory || asset.ledger_movements_count > 0) && (
                <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/40 dark:bg-amber-950/30 dark:text-amber-200">
                    Este bem já teve movimentação. Depósito e filial só podem ser alterados por transferência.
                </div>
            )}

            {canTransfer && warehouses.length > 0 && (
                <ShowSection title="Transferir bem" icon="right-left">
                    <form onSubmit={submitTransfer}>
                        <FormGrid>
                            <FormField label="Depósito destino" required span={4} error={transferForm.errors.to_warehouse_id}>
                                <EntityRelationField
                                    relationKey="warehouse"
                                    value={transferForm.data.to_warehouse_id ?? ''}
                                    onChange={(val) => transferForm.setData('to_warehouse_id', val || '')}
                                    options={warehouses}
                                    hasError={Boolean(transferForm.errors.to_warehouse_id)}
                                />
                            </FormField>
                            <FormField label="Filial destino" span={4} error={transferForm.errors.to_branch_id}>
                                <EntityRelationField
                                    relationKey="branch"
                                    value={transferForm.data.to_branch_id ?? ''}
                                    onChange={(val) => transferForm.setData('to_branch_id', val || null)}
                                    options={branches}
                                    allowEmpty
                                />
                            </FormField>
                            <FormField label="Observação" span={4} error={transferForm.errors.notes}>
                                <TextInput
                                    className="block w-full"
                                    value={transferForm.data.notes}
                                    onChange={(e) => transferForm.setData('notes', e.target.value)}
                                />
                            </FormField>
                            <div className="col-span-12 flex gap-2">
                                <PrimaryButton disabled={transferForm.processing}>Transferir</PrimaryButton>
                                <SecondaryButton type="button" onClick={() => transferForm.reset()}>Limpar</SecondaryButton>
                            </div>
                        </FormGrid>
                    </form>
                </ShowSection>
            )}

            <ShowSection title="Medidores" icon="gauge">
                <form onSubmit={submitMeter} className="mb-4">
                    <FormGrid>
                        <FormField label="Tipo" htmlFor="meter_type" span={3}>
                            <Select
                                id="meter_type"
                                value={meterForm.data.meter_type}
                                onChange={(e) => meterForm.setData('meter_type', e.target.value)}
                            >
                                <option value="horimetro">Horímetro</option>
                                <option value="odometro">Odômetro</option>
                                <option value="contador">Contador</option>
                            </Select>
                        </FormField>
                        <FormField label="Valor" htmlFor="meter_value" required span={3} error={meterForm.errors.value}>
                            <TextInput
                                id="meter_value"
                                type="number"
                                step="0.01"
                                className="block w-full"
                                value={meterForm.data.value}
                                onChange={(e) => meterForm.setData('value', e.target.value)}
                                required
                            />
                        </FormField>
                        <FormField label="Data leitura" htmlFor="meter_read_at" span={3}>
                            <TextInput
                                id="meter_read_at"
                                type="datetime-local"
                                className="block w-full"
                                value={meterForm.data.read_at}
                                onChange={(e) => meterForm.setData('read_at', e.target.value)}
                            />
                        </FormField>
                        <div className="col-span-12 flex items-end md:col-span-3">
                            <PrimaryButton disabled={meterForm.processing} className="w-full justify-center">
                                Registrar
                            </PrimaryButton>
                        </div>
                    </FormGrid>
                </form>
                <DataTable
                    columns={columns}
                    paginator={{ data: asset.meters ?? [], links: [] }}
                    emptyState={{
                        icon: 'gauge',
                        title: 'Sem leituras',
                        message: 'Registre horímetro, odômetro ou contador.',
                    }}
                />
            </ShowSection>
        </div>
    );
}
