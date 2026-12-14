import { useState } from 'react';
import { router } from '@inertiajs/react';
import { useConfirm } from '@/Components/ConfirmDialog';
import { usePermission } from '@/hooks/usePermission';
import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { digitsOnly, formatDocument } from '@/utils/formErrors';
import { relation } from '@/utils/model';
import { formatMoney } from '@/utils/money';
import { openWorkspaceListModal } from '@/utils/workspacePartialVisit';

function initials(name) {
    const parts = String(name ?? '').trim().split(/\s+/).filter(Boolean);
    const letters = `${parts[0]?.[0] ?? ''}${parts[1]?.[0] ?? ''}`;

    return letters.toUpperCase() || 'BX';
}

function partnerDocument(partner) {
    const digits = digitsOnly(partner?.document ?? '');

    if (!digits) {
        return null;
    }

    return formatDocument(digits, digits.length > 11 ? 'pj' : 'pf');
}

function Field({ icon, label, children, emphasize = false }) {
    return (
        <div className="min-w-0">
            <p className="flex items-center gap-1.5 text-[11px] text-slate-400">
                <Icon name={icon} className="text-[10px]" />
                {label}
            </p>
            <p className={`mt-0.5 truncate text-sm ${emphasize ? 'font-semibold text-rose-600 dark:text-rose-400' : 'font-medium text-slate-800 dark:text-slate-100'}`}>
                {children}
            </p>
        </div>
    );
}

export default function SettlementInspector({ settlement }) {
    const confirm = useConfirm();
    const { can } = usePermission();
    const canReverse = can('financial.settlements.delete');
    const { openTab } = useWorkspaceTabs();
    const [reason, setReason] = useState('');
    const [reasonError, setReasonError] = useState('');
    const [reversing, setReversing] = useState(false);
    const title = relation(settlement, 'title');
    const partner = relation(title, 'partner');
    const account = relation(settlement, 'financialAccount');
    const method = relation(settlement, 'paymentMethod');
    const reversal = relation(settlement, 'reversal');
    const payable = title?.type === 'payable';
    const documentLabel = partnerDocument(partner);

    const openTitle = () => {
        if (!title?.id) {
            return;
        }

        const routeName = payable ? 'financial.titles.payable' : 'financial.titles.receivable';
        openTab({ route: routeName });
        openWorkspaceListModal({
            routeName,
            type: 'show-title',
            recordId: title.id,
        });
    };

    const reverse = async () => {
        const trimmed = reason.trim();

        if (trimmed.length < 3) {
            setReasonError('Informe um motivo com pelo menos 3 caracteres.');

            return;
        }

        const accepted = await confirm({
            title: 'Estornar esta baixa?',
            message: `A baixa de ${formatMoney(settlement.amount)} será estornada e o título voltará ao saldo anterior.`,
            confirmLabel: 'Estornar',
            cancelLabel: 'Voltar',
        });

        if (!accepted) {
            return;
        }

        setReversing(true);
        router.post(route('financial.settlements.reverse', settlement.id), { reason: trimmed }, {
            preserveScroll: true,
            onFinish: () => setReversing(false),
            onSuccess: () => {
                setReason('');
                setReasonError('');
            },
            // QA2-FIN-006: a recusa do estorno (ou do motivo) aparece no painel, não some com o diálogo.
            onError: (errors) => setReasonError(errors.reason ?? errors.reverse ?? 'Não foi possível estornar a baixa.'),
        });
    };

    return (
        <aside className="w-full shrink-0 rounded-2xl border border-slate-200/80 bg-white shadow-sm shadow-slate-200/60 xl:sticky xl:top-4 xl:max-h-[calc(100vh-7rem)] xl:overflow-y-auto dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
            <div className="border-b border-slate-100 p-4 dark:border-slate-800">
                <div className="flex items-start gap-3">
                    <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                        {initials(partner?.name ?? title?.description)}
                    </span>
                    <div className="min-w-0 flex-1">
                        <div className="flex items-start justify-between gap-2">
                            <h2 className="truncate text-sm font-semibold text-slate-900 dark:text-white">
                                {partner?.name ?? 'Sem parceiro'}
                            </h2>
                            <span className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium ${
                                reversal
                                    ? 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-200'
                                    : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200'
                            }`}>
                                {reversal ? 'Estornada' : 'Confirmada'}
                            </span>
                        </div>
                        {documentLabel && (
                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{documentLabel}</p>
                        )}
                    </div>
                </div>

                <div className="mt-4 grid grid-cols-2 gap-x-3 gap-y-3">
                    <Field icon="file-lines" label="Título">{title?.description ?? '—'}</Field>
                    <Field icon={payable ? 'arrow-up' : 'arrow-down'} label="Tipo">{payable ? 'A pagar' : 'A receber'}</Field>
                    <Field icon="calendar-day" label="Data da baixa">{formatDate(settlement?.settled_at)}</Field>
                    <Field icon="dollar-sign" label="Valor" emphasize={Boolean(reversal)}>{formatMoney(settlement?.amount)}</Field>
                    <Field icon="building-columns" label="Conta financeira">{account?.name ?? '—'}</Field>
                    <Field icon="money-check-dollar" label="Forma de pagamento">{method?.name ?? '—'}</Field>
                </div>

                {settlement?.notes && (
                    <p className="mt-3 text-xs text-slate-500 dark:text-slate-400">{settlement.notes}</p>
                )}

                <div className="mt-4 flex flex-wrap gap-2">
                    {title?.id && (
                        <PrimaryButton type="button" icon="eye" onClick={openTitle}>
                            Ver título
                        </PrimaryButton>
                    )}
                </div>
            </div>

            {reversal ? (
                <div className="p-4">
                    <h3 className="flex items-center gap-2 text-sm font-semibold text-rose-700 dark:text-rose-300">
                        <Icon name="rotate-left" />
                        Estorno
                    </h3>
                    <p className="mt-2 text-sm text-slate-700 dark:text-slate-200">{reversal.reason || 'Sem motivo informado'}</p>
                    <p className="mt-1 text-xs text-slate-400">{formatDateTime(reversal.reversed_at)}</p>
                </div>
            ) : canReverse ? (
                <div className="p-4">
                    <h3 className="text-sm font-semibold text-slate-900 dark:text-white">Estornar baixa</h3>
                    <label className="mt-3 block text-[11px] text-slate-400" htmlFor="settlement-reverse-reason">
                        Motivo
                    </label>
                    <textarea
                        id="settlement-reverse-reason"
                        value={reason}
                        onChange={(event) => {
                            setReason(event.target.value);
                            setReasonError('');
                        }}
                        rows={2}
                        className="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-800 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        placeholder="Informe o motivo do estorno"
                    />
                    {reasonError && (
                        <p className="mt-1 text-xs text-rose-600">{reasonError}</p>
                    )}
                    <SecondaryButton type="button" className="mt-3" disabled={reversing} onClick={reverse}>
                        <Icon name="rotate-left" className="mr-1.5" />
                        Estornar
                    </SecondaryButton>
                </div>
            ) : null}
        </aside>
    );
}
