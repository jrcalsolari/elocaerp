import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { useConfirm } from '@/Components/ConfirmDialog';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { formatDate } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { useMemo, useState } from 'react';

const statusToneClass = {
    draft: 'bg-gray-100 text-gray-800',
    remitted: 'bg-blue-100 text-blue-800',
    registered: 'bg-indigo-100 text-indigo-800',
    write_off_pending: 'bg-amber-100 text-amber-800',
    rejected: 'bg-rose-100 text-rose-800',
    paid: 'bg-emerald-100 text-emerald-800',
    written_off: 'bg-slate-100 text-slate-800',
    protested: 'bg-orange-100 text-orange-800',
    negativated: 'bg-red-100 text-red-800',
    cancelled: 'bg-gray-100 text-gray-600',
};

export default function Index({
    items,
    filters = {},
    accounts = [],
    selectedIds = [],
    statusOptions = [],
    exportConfig = null,
}) {
    const { open: openPrintPreview } = usePrintPreview();
    const confirm = useConfirm();
    const [selection, setSelection] = useState([]);
    const [showRemittance, setShowRemittance] = useState(false);
    const [showReturn, setShowReturn] = useState(false);

    const remittanceForm = useForm({
        financial_account_id: accounts[0]?.id ?? '',
        bank_slip_ids: [],
        movement: '01',
    });

    const returnForm = useForm({
        financial_account_id: accounts[0]?.id ?? '',
        return_file: null,
    });

    const rows = items?.data ?? [];
    const selectedSlipIds = selection.length ? selection : [];

    const columns = useMemo(() => [
        {
            key: 'our_number',
            label: 'Nosso número',
            sortable: true,
            render: (row) => row.our_number,
        },
        {
            key: 'title',
            label: 'Título',
            render: (row) => row.financial_title?.description ?? '—',
        },
        {
            key: 'partner',
            label: 'Cliente',
            render: (row) => row.financial_title?.partner?.name ?? '—',
        },
        {
            key: 'due_date',
            label: 'Vencimento',
            render: (row) => formatDate(row.financial_title?.due_date),
        },
        {
            key: 'amount',
            label: 'Valor',
            render: (row) => formatMoney(row.financial_title?.amount),
        },
        {
            key: 'status',
            label: 'Status',
            sortable: true,
            render: (row) => (
                <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${statusToneClass[row.status] ?? 'bg-gray-100 text-gray-800'}`}>
                    {statusOptions.find((option) => option.value === row.status)?.label ?? row.status}
                </span>
            ),
        },
        {
            key: 'bank',
            label: 'Banco',
            render: (row) => row.financial_account?.bank_code ?? '—',
        },
    ], [statusOptions]);

    const tableSelectionProps = {
        selectedIds: selection,
        onSelectionChange: setSelection,
        rowId: (row) => row.id,
    };

    const submitRemittance = async (e) => {
        e.preventDefault();

        if (! selectedSlipIds.length) {
            return;
        }

        const accepted = await confirm({
            title: remittanceForm.data.movement === '02' ? 'Gerar remessa de baixa?' : 'Gerar remessa de registro?',
            message: `${selectedSlipIds.length} boleto(s) serão incluídos no arquivo CNAB.`,
            confirmLabel: 'Gerar remessa',
        });

        if (! accepted) {
            return;
        }

        remittanceForm.transform((data) => ({
            ...data,
            bank_slip_ids: selectedSlipIds,
        })).post(route('financial.boletos.remittances.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setShowRemittance(false);
                setSelection([]);
            },
        });
    };

    const submitReturn = (e) => {
        e.preventDefault();

        returnForm.post(route('financial.boletos.returns.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setShowReturn(false);
                returnForm.reset('return_file');
            },
        });
    };

    const printSelected = () => {
        const titleIds = selectedIds.length
            ? selectedIds.join(',')
            : rows.filter((row) => selection.includes(row.id))
                .map((row) => row.financial_title_id)
                .join(',');

        if (! titleIds) {
            return;
        }

        openPrintPreview(
            absoluteRoute('financial.boletos.index', { ids: titleIds, print: 1 }),
            'Boletos',
        );
    };

    return (
        <>
            <Head title="Boletos" />
            <ModuleListPage
                exportConfig={exportConfig}
                title="Boletos bancários"
                subtitle=""
                columns={columns}
                paginator={items}
                filters={filters}
                listStorageKey="financial.boletos"
                tableSelectionProps={tableSelectionProps}
                moreActions={[
                    { key: 'pending-write-off', icon: 'filter', label: 'Pendentes de baixa', onClick: () => reloadListData({ pending_write_off: 1 }) },
                    { key: 'return-file', icon: 'file-import', label: 'Processar retorno', onClick: () => setShowReturn(true) },
                    {
                        key: 'remittance',
                        icon: 'file-export',
                        label: 'Gerar remessa',
                        disabled: ! selectedSlipIds.length,
                        hint: 'Selecione ao menos um boleto para gerar a remessa.',
                        onClick: () => setShowRemittance(true),
                    },
                ]}
                toolbarExtra={(selectedIds.length > 0 || selection.length > 0) ? (
                    <PrimaryButton type="button" icon="print" onClick={printSelected}>
                        Imprimir
                    </PrimaryButton>
                ) : null}
                emptyDescription={(
                    <>
                        Nenhum boleto encontrado. Selecione títulos em{' '}
                        <Link href={route('financial.titles.receivable')} className="text-indigo-600 hover:underline">
                            Contas a receber
                        </Link>
                        {' '}e use Imprimir boletos.
                    </>
                )}
            />

            {showRemittance && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <form onSubmit={submitRemittance} className="w-full max-w-lg rounded-lg bg-white p-6 shadow dark:bg-gray-900">
                        <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Gerar remessa CNAB</h2>
                        <div className="mt-4 space-y-4">
                            <FormField label="Conta bancária">
                                <Select
                                    value={remittanceForm.data.financial_account_id}
                                    onChange={(e) => remittanceForm.setData('financial_account_id', e.target.value)}
                                >
                                    {accounts.map((account) => (
                                        <option key={account.id} value={account.id}>
                                            {account.name} ({account.bank_code})
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Movimento">
                                <Select
                                    value={remittanceForm.data.movement}
                                    onChange={(e) => remittanceForm.setData('movement', e.target.value)}
                                >
                                    <option value="01">01 — Entrada de título</option>
                                    <option value="02">02 — Pedido de baixa</option>
                                </Select>
                            </FormField>
                            <p className="text-sm text-gray-500">{selectedSlipIds.length} boleto(s) selecionado(s)</p>
                        </div>
                        <div className="mt-6 flex justify-end gap-2">
                            <SecondaryButton type="button" onClick={() => setShowRemittance(false)}>Cancelar</SecondaryButton>
                            <PrimaryButton type="submit" disabled={remittanceForm.processing || ! selectedSlipIds.length}>Gerar</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}

            {showReturn && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                    <form onSubmit={submitReturn} className="w-full max-w-lg rounded-lg bg-white p-6 shadow dark:bg-gray-900">
                        <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Processar retorno CNAB</h2>
                        <div className="mt-4 space-y-4">
                            <FormField label="Conta bancária">
                                <Select
                                    value={returnForm.data.financial_account_id}
                                    onChange={(e) => returnForm.setData('financial_account_id', e.target.value)}
                                >
                                    {accounts.map((account) => (
                                        <option key={account.id} value={account.id}>
                                            {account.name} ({account.bank_code})
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                            <FormField label="Arquivo .RET">
                                <input
                                    type="file"
                                    accept=".ret,.txt,.crt"
                                    className="block w-full text-sm"
                                    onChange={(e) => returnForm.setData('return_file', e.target.files?.[0] ?? null)}
                                />
                            </FormField>
                        </div>
                        <div className="mt-6 flex justify-end gap-2">
                            <SecondaryButton type="button" onClick={() => setShowReturn(false)}>Cancelar</SecondaryButton>
                            <PrimaryButton type="submit" disabled={returnForm.processing}>Processar</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}
            <SpecListAssistant
                route="financial.boletos.index"
                entityType="bank_slip"
                title="Assistente de boletos"
                subtitle="Situação no banco, vencimentos e rejeições"
                suggestions={['Quais boletos foram rejeitados pelo banco?', 'Boletos pendentes de baixa no banco', 'Boletos vigentes que vencem esta semana']}
                emptyHint="Pergunte sobre situação no banco, vencimentos ou rejeições; remessa e retorno são feitos na tela."
                search={filters?.search ?? ''}
                recordType="bank_slip"
                recordId={selectedSlipIds.length === 1 ? selectedSlipIds[0] : null}
                selectedIds={selectedSlipIds}
                onReloadList={() => router.reload({ only: ['items', 'filters'], preserveScroll: true })}
            />
        </>
    );
}
