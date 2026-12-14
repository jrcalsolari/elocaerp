import { useStatusCatalog } from '@/Components/StatusBadge';
import PublicPurchaseFields from '@/Components/Fiscal/PublicPurchaseFields';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormModalFooter from '@/Components/Form/FormModalFooter';
import Select from '@/Components/Form/Select';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormSection from '@/Components/FormSection';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { assetStatusLabels } from '@/config/constants';
import { textareaClasses } from '@/config/formClasses';
import { getFieldError } from '@/utils/formErrors';
import {
    deliveryAddressIbge,
    deliveryAddressText,
    findPartnerAddress,
    formatPartnerAddressLabel,
    LOCATION_SAME_AS_DELIVERY,
    LOCATION_SAME_AS_USAGE,
    partnerAddressText,
    resolveLocationFieldsFromMetadata,
    returnAddressText,
} from '@/utils/partnerAddress';
import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useId, useMemo, useState } from 'react';
import { addCalendarDays, toCalendarDateInput } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { ACTIVE_PARTNERS_ONLY } from '@/config/entityRelations';

const WIZARD_PHASES = [
    { id: 'client', label: 'Cliente', title: 'Cliente e prazo', description: 'Quem vai alugar e por quanto tempo.' },
    { id: 'locations', label: 'Locais', title: 'Onde o bem vai', description: 'Local de uso, entrega e devolução.' },
    { id: 'items', label: 'Itens', title: 'O que locar', description: 'Produtos, serviços extras e reserva de bens.' },
    { id: 'billing', label: 'Cobrança', title: 'Cobrança e garantias', description: 'Pagamento, caução e tipo de operação.' },
    { id: 'review', label: 'Revisar', title: 'Revisar e confirmar', description: 'Confira tudo antes de criar a locação.' },
];

const DURATION_SHORTCUTS = [
    { days: 7, label: '7 dias' },
    { days: 15, label: '15 dias' },
    { days: 30, label: '30 dias' },
];

const PAYMENT_OPTIONS = [
    { value: 'pix', label: 'PIX', icon: 'qrcode' },
    { value: 'boleto', label: 'Boleto', icon: 'barcode' },
    { value: 'cartao', label: 'Cartão', icon: 'credit-card' },
    { value: 'faturamento', label: 'Faturamento', icon: 'file-invoice' },
];

const OPERATION_OPTIONS = [
    { value: 'rental', label: 'Locação', description: 'Faturamento recorrente', icon: 'key' },
    { value: 'comodato', label: 'Comodato', description: 'Empréstimo sem cobrança', icon: 'handshake' },
    { value: 'demo', label: 'Demonstração', description: 'Teste antes da venda', icon: 'eye' },
];

const ALLOCATION_OPTIONS = [
    { value: 'generic', label: 'Definir na separação', description: 'O bem será escolhido quando preparar o envio.', icon: 'boxes-stacked' },
    { value: 'specific', label: 'Já sei o número de série', description: 'Escolher o bem seriado de cada item agora.', icon: 'barcode' },
    { value: 'none', label: 'Sem reserva de bem', description: 'Não reserva estoque nem serial antecipadamente.', icon: 'ban' },
];

const DEPOSIT_OPTIONS = [
    { value: 'none', label: 'Sem caução', description: 'Nenhum valor retido como garantia nesta locação.', icon: 'ban' },
    { value: 'required', label: 'Exigir caução', description: 'Valor depositado pelo cliente e devolvido ao final.', icon: 'hand-holding-dollar' },
];

const GUARANTEE_OPTIONS = [
    { value: 'default', label: 'Padrão do contrato', description: 'Usar as cláusulas de garantia já definidas na empresa.', icon: 'file-shield' },
    { value: 'custom', label: 'Condições especiais', description: 'Descrever garantias específicas para esta locação.', icon: 'pen-to-square' },
];

const DEPOSIT_PERCENT_SHORTCUTS = [10, 20, 30];

const lineTotal = (item) => Number(item.quantity || 0) * Number(item.unit_price || 0);

const itemName = (item, catalog) =>
    catalog.find((entry) => String(entry.id) === String(item.product_id))?.name || 'Item';

const isSerializedProduct = (productId, catalog) =>
    catalog.some((entry) => String(entry.id) === String(productId) && entry.control_mode === 'serialized');

const formatAssetOptionLabel = (asset, statusLabels = assetStatusLabels) => {
    const serial = asset.serial_number || '—';
    const tag = asset.asset_tag ? ` · ${asset.asset_tag}` : '';
    const status = asset.status ? ` (${statusLabels[asset.status] ?? asset.status})` : '';

    return `${serial}${tag}${status}`;
};

function serialSlotCount(quantity) {
    const qty = Number(quantity || 1);

    if (!Number.isFinite(qty) || qty <= 0) {
        return 1;
    }

    return Math.max(1, Math.round(qty));
}

function normalizeItemAssetIds(item) {
    const slots = serialSlotCount(item.quantity);
    const current = Array.isArray(item.asset_ids)
        ? [...item.asset_ids]
        : (item.asset_id ? [item.asset_id] : []);

    while (current.length < slots) {
        current.push('');
    }

    return current.slice(0, slots);
}

function collectSelectedAssetIds(items, excludeItemIndex = null, excludeSlotIndex = null) {
    const ids = [];

    (items || []).forEach((item, itemIndex) => {
        normalizeItemAssetIds(item).forEach((assetId, slotIndex) => {
            if (!assetId) {
                return;
            }

            if (itemIndex === excludeItemIndex && slotIndex === excludeSlotIndex) {
                return;
            }

            ids.push(String(assetId));
        });
    });

    return ids;
}

function createEmptyItem() {
    return { product_id: '', quantity: 1, unit_price: 0, asset_ids: [] };
}

function formatDateInput(value) {
    if (!value) {
        return '';
    }

    return String(value).slice(0, 10);
}

function createDefaultFormData(partners, products) {
    return {
        partner_id: partners[0]?.id ?? '',
        start_date: toCalendarDateInput(),
        end_date: addCalendarDays(new Date(), 7),
        notes: '',
        usage_partner_address_id: '',
        delivery_partner_address_id: LOCATION_SAME_AS_USAGE,
        return_partner_address_id: LOCATION_SAME_AS_DELIVERY,
        payment_method: 'boleto',
        deposit_mode: 'none',
        guarantee_mode: 'default',
        recurrence_cycle_days: 30,
        deposit_amount: '',
        guarantee_notes: '',
        additional_services: '',
        additional_service_amount: '',
        service_activity_id: '',
        operation_type: 'rental',
        allocation_mode: 'generic',
        requires_approval: false,
        generate_contract: true,
        request_signature: false,
        create_separation: true,
        commitment_number: '',
        public_process_number: '',
        public_contract_number: '',
        purchase_order_number: '',
        coproperty_cib: '',
        labor_assignment: false,
        presencial_dispensa_licitacao: false,
        items: [{ product_id: products[0]?.id ?? '', quantity: 1, unit_price: products[0]?.sale_price ?? 0, asset_ids: [] }],
    };
}

function mapRentalRecordToForm(record) {
    const metadata = record.metadata ?? {};
    const customerParty = record.parties?.find((party) => party.role === 'customer' || party.role === 'client');
    const depositAmount = metadata.deposit_amount;

    const items = (record.items ?? []).map((item) => {
        const relatedCommitments = (record.commitments ?? []).filter(
            (entry) => String(entry.product_id) === String(item.product_id) && entry.asset_id,
        );

        return {
            product_id: item.product_id ?? '',
            quantity: Number(item.quantity ?? 1),
            unit_price: item.unit_price ?? 0,
            asset_ids: relatedCommitments.map((entry) => entry.asset_id),
        };
    });

    return {
        partner_id: customerParty?.partner_id ?? '',
        start_date: formatDateInput(record.start_date),
        end_date: formatDateInput(record.end_date),
        notes: record.notes ?? '',
        usage_partner_address_id: metadata.usage_partner_address_id ?? '',
        delivery_partner_address_id: metadata.delivery_partner_address_id ?? LOCATION_SAME_AS_USAGE,
        return_partner_address_id: metadata.return_partner_address_id ?? LOCATION_SAME_AS_DELIVERY,
        payment_method: metadata.payment_method ?? 'boleto',
        deposit_mode: depositAmount ? 'required' : 'none',
        guarantee_mode: metadata.guarantee_notes ? 'custom' : 'default',
        recurrence_cycle_days: metadata.recurrence_cycle_days ?? 30,
        deposit_amount: depositAmount ? String(depositAmount) : '',
        guarantee_notes: metadata.guarantee_notes ?? '',
        additional_services: metadata.additional_services ?? '',
        additional_service_amount: metadata.additional_service_amount ? String(metadata.additional_service_amount) : '',
        service_activity_id: metadata.service_activity_id ?? '',
        operation_type: metadata.operation_type ?? 'rental',
        allocation_mode: metadata.allocation_mode ?? 'generic',
        requires_approval: Boolean(metadata.requires_approval),
        generate_contract: metadata.generate_contract !== false,
        request_signature: Boolean(metadata.request_signature),
        create_separation: metadata.create_separation !== false,
        commitment_number: record.commitment_number ?? '',
        public_process_number: record.public_process_number ?? '',
        public_contract_number: record.public_contract_number ?? '',
        purchase_order_number: record.purchase_order_number ?? '',
        coproperty_cib: record.coproperty_cib ?? '',
        labor_assignment: Boolean(record.labor_assignment),
        presencial_dispensa_licitacao: Boolean(record.presencial_dispensa_licitacao),
        items: items.length ? items : [createEmptyItem()],
    };
}

function buildSubmitPayload(formData, partnerAddresses) {
    const payload = buildLocationPayload(formData, partnerAddresses);
    const { deposit_mode, guarantee_mode, ...rest } = payload;
    const hasServiceAmount = Number(rest.additional_service_amount) > 0;

    return {
        ...rest,
        deposit_amount: deposit_mode === 'required' ? rest.deposit_amount : '',
        guarantee_notes: guarantee_mode === 'custom' ? rest.guarantee_notes : '',
        additional_services: hasServiceAmount ? rest.additional_services : '',
        additional_service_amount: hasServiceAmount ? rest.additional_service_amount : '',
        service_activity_id: hasServiceAmount ? rest.service_activity_id : null,
    };
}

function daysBetween(start, end) {
    if (!start || !end) {
        return 0;
    }

    const startMs = new Date(`${start}T00:00:00`).getTime();
    const endMs = new Date(`${end}T00:00:00`).getTime();

    if (Number.isNaN(startMs) || Number.isNaN(endMs) || endMs < startMs) {
        return 0;
    }

    return Math.round((endMs - startMs) / 86400000) + 1;
}

function formatPeriodLabel(start, end, cycleDays) {
    const days = daysBetween(start, end);

    if (days <= 0) {
        return 'Informe início e fim';
    }

    const dayLabel = days === 1 ? '1 dia' : `${days} dias`;

    if (days <= 30) {
        return dayLabel;
    }

    const cycles = Math.ceil(days / Number(cycleDays || 30));

    return `${dayLabel} · ${cycles} ${cycles === 1 ? 'ciclo' : 'ciclos'} de cobrança`;
}

function formatDateBr(value) {
    if (!value) {
        return '—';
    }

    return new Date(`${value}T00:00:00`).toLocaleDateString('pt-BR');
}

function addDaysToDate(isoDate, days) {
    return addCalendarDays(isoDate, days);
}

function WizardStepper({ phases, currentIndex, maxCompletedIndex, onStepClick }) {
    return (
        <nav aria-label="Etapas da locação" className="mb-6">
            <ol className="flex items-center gap-1 overflow-x-auto pb-1 sm:gap-2">
                {phases.map((phase, index) => {
                    const isCurrent = index === currentIndex;
                    const isCompleted = index < currentIndex;
                    const isClickable = index <= maxCompletedIndex && index !== currentIndex;

                    return (
                        <li key={phase.id} className="flex min-w-0 flex-1 items-center">
                            <button
                                type="button"
                                disabled={!isClickable}
                                onClick={() => isClickable && onStepClick(index)}
                                className={`flex min-w-0 flex-1 flex-col items-center gap-1 rounded-lg px-1 py-2 text-center transition sm:px-2 ${
                                    isCurrent
                                        ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-200'
                                        : isCompleted
                                          ? 'text-indigo-600 hover:bg-gray-50 dark:text-indigo-300 dark:hover:bg-gray-800/60'
                                          : 'text-gray-400 dark:text-gray-500'
                                } ${isClickable ? 'cursor-pointer' : 'cursor-default'}`}
                            >
                                <span
                                    className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold ${
                                        isCurrent
                                            ? 'bg-indigo-600 text-white'
                                            : isCompleted
                                              ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/60 dark:text-indigo-200'
                                              : 'bg-gray-100 text-gray-400 dark:bg-gray-800 dark:text-gray-500'
                                    }`}
                                >
                                    {isCompleted ? (
                                        <i className="fa-solid fa-check text-[10px]" aria-hidden />
                                    ) : (
                                        index + 1
                                    )}
                                </span>
                                <span className="hidden truncate text-[11px] font-medium sm:block">{phase.label}</span>
                            </button>
                            {index < phases.length - 1 && (
                                <i
                                    className={`fa-solid fa-chevron-right mx-0.5 hidden shrink-0 text-[10px] sm:inline md:text-xs ${
                                        index < currentIndex
                                            ? 'text-indigo-400 dark:text-indigo-500'
                                            : 'text-gray-300 dark:text-gray-600'
                                    }`}
                                    aria-hidden
                                />
                            )}
                        </li>
                    );
                })}
            </ol>
            <div className="mt-3 h-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                <div
                    className="h-full rounded-full bg-indigo-500 transition-all duration-300"
                    style={{ width: `${((currentIndex + 1) / phases.length) * 100}%` }}
                />
            </div>
        </nav>
    );
}

function ChoiceCard({ selected, onClick, label, description, icon }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`flex w-full items-start gap-3 rounded-xl border p-3 text-left transition ${
                selected
                    ? 'border-indigo-500 bg-indigo-50 ring-1 ring-indigo-500 dark:border-indigo-400 dark:bg-indigo-950/30 dark:ring-indigo-400'
                    : 'border-gray-200 bg-white hover:border-indigo-300 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-indigo-600'
            }`}
        >
            {icon ? (
                <span className={`mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${
                    selected ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/60 dark:text-indigo-200' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400'
                }`}>
                    <i className={`fa-solid fa-${icon}`} aria-hidden />
                </span>
            ) : null}
            <span className="min-w-0">
                <span className="block text-sm font-medium text-gray-800 dark:text-gray-100">{label}</span>
                {description ? (
                    <span className="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{description}</span>
                ) : null}
            </span>
        </button>
    );
}

function AvailabilityBadge({ status }) {
    if (!status || status.loading) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-[11px] text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                <i className="fa-solid fa-spinner fa-spin text-[10px]" aria-hidden />
                Verificando…
            </span>
        );
    }

    if (status.at_risk) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-950/50 dark:text-amber-300">
                <i className="fa-solid fa-triangle-exclamation text-[10px]" aria-hidden />
                Em risco
            </span>
        );
    }

    if (status.projected && !status.available) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2 py-0.5 text-[11px] font-medium text-sky-800 dark:bg-sky-950/50 dark:text-sky-300">
                <i className="fa-solid fa-clock text-[10px]" aria-hidden />
                Projetada
            </span>
        );
    }

    if (status.available) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
                <i className="fa-solid fa-circle-check text-[10px]" aria-hidden />
                Disponível
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-medium text-rose-800 dark:bg-rose-950/50 dark:text-rose-300">
            <i className="fa-solid fa-circle-xmark text-[10px]" aria-hidden />
            Indisponível
        </span>
    );
}

function RentalSummaryPanel({
    partnerName,
    periodLabel,
    startDate,
    endDate,
    lines,
    total,
    currentPhaseIndex,
}) {
    const remaining = WIZARD_PHASES.length - currentPhaseIndex - 1;

    return (
        <div className="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div className="hidden border-b border-gray-100 px-4 py-3 lg:block dark:border-gray-800">
                <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Resumo</p>
                <p className="mt-0.5 truncate text-sm font-medium text-gray-800 dark:text-gray-100">
                    {partnerName || 'Selecione o cliente'}
                </p>
                {startDate && endDate ? (
                    <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">
                        {formatDateBr(startDate)} → {formatDateBr(endDate)}
                    </p>
                ) : null}
                <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{periodLabel}</p>
            </div>

            <ul className="max-h-40 space-y-2 overflow-y-auto px-4 py-3">
                {lines.length === 0 ? (
                    <li className="text-sm text-gray-400">Nenhum item ainda</li>
                ) : (
                    lines.map((line, index) => (
                        <li key={`${line.name}-${index}`} className="flex items-start justify-between gap-3 text-sm">
                            <span className="min-w-0 truncate text-gray-600 dark:text-gray-300">{line.name}</span>
                            <span className="shrink-0 tabular-nums text-gray-800 dark:text-gray-100">{formatMoney(line.amount)}</span>
                        </li>
                    ))
                )}
            </ul>

            <div className="flex items-baseline justify-between border-t border-gray-200 px-4 py-3 dark:border-gray-700">
                <span className="text-sm font-medium text-gray-700 dark:text-gray-200">Total estimado</span>
                <span className="text-xl font-semibold tabular-nums text-gray-900 dark:text-white">{formatMoney(total)}</span>
            </div>

            {remaining > 0 ? (
                <p className="border-t border-gray-100 px-4 py-2 text-xs text-gray-400 dark:border-gray-800">
                    {remaining === 1 ? 'Falta 1 etapa' : `Faltam ${remaining} etapas`}
                </p>
            ) : null}
        </div>
    );
}

function AddressPreview({ text }) {
    if (!text) {
        return null;
    }

    return (
        <div className="flex gap-3 rounded-xl border border-gray-100 bg-gray-50 p-3 dark:border-gray-800 dark:bg-gray-800/40">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-600 dark:bg-indigo-900/60 dark:text-indigo-200">
                <i className="fa-solid fa-map-pin text-sm" aria-hidden />
            </span>
            <p className="min-w-0 whitespace-pre-line text-sm leading-relaxed text-gray-700 dark:text-gray-300">{text}</p>
        </div>
    );
}

function LocationsEmptyState() {
    return (
        <div className="rounded-xl border border-dashed border-amber-200 bg-amber-50 p-4 dark:border-amber-900/50 dark:bg-amber-950/20">
            <div className="flex gap-3">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
                    <i className="fa-solid fa-address-book" aria-hidden />
                </span>
                <div className="min-w-0 text-sm text-amber-900 dark:text-amber-100">
                    <p className="font-medium">Nenhum endereço cadastrado</p>
                    <p className="mt-1 text-amber-800 dark:text-amber-200/90">
                        Volte à etapa anterior e cadastre pelo botão <strong>+</strong> ao lado do cliente.
                    </p>
                </div>
            </div>
        </div>
    );
}

function LocationsLoadingState() {
    return (
        <p className="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
            <i className="fa-solid fa-spinner fa-spin" aria-hidden />
            Carregando endereços do cliente…
        </p>
    );
}

function buildLocationPayload(formData, partnerAddresses) {
    const {
        usage_partner_address_id,
        delivery_partner_address_id,
        return_partner_address_id,
        usage_location_mode,
        usage_location_notes,
        usage_location_manual,
        delivery_location_mode,
        delivery_location_notes,
        delivery_location_manual,
        return_location_mode,
        return_location_notes,
        return_location_manual,
        same_delivery_as_usage,
        same_return_as_delivery,
        ...rest
    } = formData;

    return {
        ...rest,
        usage_partner_address_id,
        delivery_partner_address_id,
        return_partner_address_id,
        usage_location: partnerAddressText(usage_partner_address_id, partnerAddresses),
        delivery_address: deliveryAddressText(delivery_partner_address_id, usage_partner_address_id, partnerAddresses),
        return_location: returnAddressText(return_partner_address_id, delivery_partner_address_id, usage_partner_address_id, partnerAddresses),
        usage_location_ibge: deliveryAddressIbge(delivery_partner_address_id, usage_partner_address_id, partnerAddresses),
    };
}

function validatePhase(phaseId, data, partnerAddresses = [], products = []) {
    const errors = {};

    if (phaseId === 'client') {
        if (!data.partner_id) {
            errors.partner_id = 'Selecione o cliente.';
        }

        if (!data.start_date) {
            errors.start_date = 'Informe a data de início.';
        }

        if (!data.end_date) {
            errors.end_date = 'Informe a data de fim.';
        } else if (data.start_date && data.end_date < data.start_date) {
            errors.end_date = 'A data de fim deve ser igual ou posterior ao início.';
        }
    }

    if (phaseId === 'items') {
        const validItems = (data.items || []).filter((item) => item.product_id);

        if (validItems.length === 0) {
            errors.items = 'Adicione pelo menos um produto.';
        } else if (data.allocation_mode === 'specific') {
            const serializedItems = validItems.filter((item) => isSerializedProduct(item.product_id, products));

            if (serializedItems.length === 0) {
                errors.items = 'Nenhum produto seriado nos itens. Escolha outro modo de reserva ou adicione um produto seriado.';
            } else {
                const incomplete = serializedItems.find((item) => {
                    const assetIds = normalizeItemAssetIds(item);

                    return assetIds.length !== serialSlotCount(item.quantity)
                        || assetIds.some((assetId) => !assetId);
                });

                if (incomplete) {
                    const slots = serialSlotCount(incomplete.quantity);
                    const label = itemName(incomplete, products);
                    errors.items = slots === 1
                        ? `Selecione o número de série de ${label}.`
                        : `Selecione ${slots} números de série para ${label} (quantidade ${slots}).`;
                } else {
                    const assetIds = serializedItems.flatMap((item) =>
                        normalizeItemAssetIds(item).filter(Boolean).map(String),
                    );

                    if (new Set(assetIds).size !== assetIds.length) {
                        errors.items = 'Cada número de série só pode ser usado uma vez.';
                    }
                }
            }
        }
    }

    if (phaseId === 'locations') {
        if (partnerAddresses.length === 0) {
            errors.usage_location = 'Cadastre ao menos um endereço no cliente antes de continuar.';
        } else if (!data.usage_partner_address_id) {
            errors.usage_location = 'Selecione o endereço de uso.';
        }

        if (partnerAddresses.length > 0
            && data.delivery_partner_address_id
            && data.delivery_partner_address_id !== LOCATION_SAME_AS_USAGE
            && !findPartnerAddress(partnerAddresses, data.delivery_partner_address_id)) {
            errors.delivery_address = 'Selecione o endereço de entrega.';
        }

        if (partnerAddresses.length > 0
            && data.return_partner_address_id
            && data.return_partner_address_id !== LOCATION_SAME_AS_DELIVERY
            && !findPartnerAddress(partnerAddresses, data.return_partner_address_id)) {
            errors.return_location = 'Selecione o endereço de devolução.';
        }
    }

    if (phaseId === 'billing' || phaseId === 'items') {
        if (Number(data.additional_service_amount) > 0 && !data.service_activity_id) {
            errors.service_activity_id = 'Selecione o tipo de serviço (LC 116) quando houver valor de serviço.';
        }
    }

    if (phaseId === 'billing') {
        if (data.deposit_mode === 'required' && !Number(data.deposit_amount)) {
            errors.deposit_amount = 'Informe o valor da caução ou escolha "Sem caução".';
        }

        if (data.guarantee_mode === 'custom' && !String(data.guarantee_notes ?? '').trim()) {
            errors.guarantee_notes = 'Descreva as condições especiais de garantia.';
        }
    }

    return errors;
}

export function RentalWizardForm({ partners, products, serviceActivities = [], record = null, onCancel }) {
    const assetStatusCatalog = useStatusCatalog('asset');
    const assetStatusNames = { ...assetStatusLabels, ...(assetStatusCatalog.labels ?? {}) };
    const formId = useId();
    const isEditing = Boolean(record?.id);
    const recordPartnerId = record?.parties?.find(
        (party) => party.role === 'customer' || party.role === 'client',
    )?.partner_id ?? null;

    const [phaseIndex, setPhaseIndex] = useState(0);
    const [maxCompletedIndex, setMaxCompletedIndex] = useState(isEditing ? WIZARD_PHASES.length - 1 : 0);
    const [stepErrors, setStepErrors] = useState({});
    const [summaryOpen, setSummaryOpen] = useState(false);
    const [showAdditionalServices, setShowAdditionalServices] = useState(Boolean(record?.metadata?.additional_services));
    const [availabilityMap, setAvailabilityMap] = useState({});
    const [partnerAddresses, setPartnerAddresses] = useState([]);
    const [loadingAddresses, setLoadingAddresses] = useState(false);
    const [productAssetsMap, setProductAssetsMap] = useState({});
    const [loadingProductAssets, setLoadingProductAssets] = useState({});
    const [locationFieldsApplied, setLocationFieldsApplied] = useState(false);

    const phase = WIZARD_PHASES[phaseIndex];

    const { data, setData, post, put, processing, errors } = useForm(
        record ? mapRentalRecordToForm(record) : createDefaultFormData(partners, products),
    );

    const rentalDays = useMemo(() => daysBetween(data.start_date, data.end_date), [data.start_date, data.end_date]);
    const showRecurrence = rentalDays > 30;

    const total = useMemo(
        () => (data.items || []).reduce((sum, item) => sum + lineTotal(item), 0)
            + Number(data.additional_service_amount || 0),
        [data.items, data.additional_service_amount],
    );

    const partnerName = partners.find((p) => String(p.id) === String(data.partner_id))?.name ?? '';
    const periodLabel = formatPeriodLabel(data.start_date, data.end_date, data.recurrence_cycle_days);

    const summaryLines = useMemo(
        () => (data.items || [])
            .filter((item) => item.product_id)
            .map((item) => ({ name: itemName(item, products), amount: lineTotal(item) })),
        [data.items, products],
    );

    const resolvedUsage = useMemo(
        () => partnerAddressText(data.usage_partner_address_id, partnerAddresses),
        [data.usage_partner_address_id, partnerAddresses],
    );

    const resolvedDelivery = useMemo(
        () => deliveryAddressText(data.delivery_partner_address_id, data.usage_partner_address_id, partnerAddresses),
        [data.delivery_partner_address_id, data.usage_partner_address_id, partnerAddresses],
    );

    const resolvedReturn = useMemo(
        () => returnAddressText(data.return_partner_address_id, data.delivery_partner_address_id, data.usage_partner_address_id, partnerAddresses),
        [data.return_partner_address_id, data.delivery_partner_address_id, data.usage_partner_address_id, partnerAddresses],
    );

    const updateItem = (index, field, value) => {
        const items = [...data.items];
        items[index] = { ...items[index], [field]: value };

        if (field === 'product_id') {
            const product = products.find((p) => String(p.id) === String(value));

            if (product?.sale_price) {
                items[index].unit_price = product.sale_price;
            }

            items[index].asset_ids = [];
        }

        if (field === 'quantity') {
            items[index].asset_ids = normalizeItemAssetIds(items[index]);
        }

        setData('items', items);
    };

    const updateItemAsset = (index, slotIndex, assetId) => {
        const items = [...data.items];
        const assetIds = normalizeItemAssetIds(items[index]);
        assetIds[slotIndex] = assetId;
        items[index] = { ...items[index], asset_ids: assetIds };
        setData('items', items);
    };

    const addItem = () => setData('items', [...data.items, createEmptyItem()]);
    const removeItem = (index) => setData('items', data.items.filter((_, i) => i !== index));

    const applyPartnerAddressDefaults = useCallback((addresses) => {
        const primary = addresses.find((address) => address.is_primary) ?? addresses[0] ?? null;

        setData((current) => ({
            ...current,
            usage_partner_address_id: primary?.id ?? '',
            delivery_partner_address_id: LOCATION_SAME_AS_USAGE,
            return_partner_address_id: LOCATION_SAME_AS_DELIVERY,
        }));
    }, [setData]);

    useEffect(() => {
        if (!data.partner_id) {
            setPartnerAddresses([]);
            return undefined;
        }

        let cancelled = false;
        setLoadingAddresses(true);

        axios.get(route('api.lookup.partners.addresses', data.partner_id))
            .then(({ data: payload }) => {
                if (cancelled) {
                    return;
                }

                const addresses = payload.addresses ?? [];
                setPartnerAddresses(addresses);

                if (
                    isEditing
                    && record
                    && String(data.partner_id) === String(recordPartnerId)
                    && !locationFieldsApplied
                ) {
                    const locationFields = resolveLocationFieldsFromMetadata(record.metadata ?? {}, addresses);
                    setData((current) => ({ ...current, ...locationFields }));
                    setLocationFieldsApplied(true);
                } else if (!isEditing || String(data.partner_id) !== String(recordPartnerId)) {
                    applyPartnerAddressDefaults(addresses);
                }
            })
            .catch(() => {
                if (!cancelled) {
                    setPartnerAddresses([]);
                }
            })
            .finally(() => {
                if (!cancelled) {
                    setLoadingAddresses(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [
        applyPartnerAddressDefaults,
        data.partner_id,
        isEditing,
        locationFieldsApplied,
        record,
        recordPartnerId,
        setData,
    ]);

    const fetchProductAssets = useCallback(async (productId) => {
        const key = String(productId);

        if (!productId || !isSerializedProduct(productId, products)) {
            return;
        }

        setLoadingProductAssets((prev) => ({ ...prev, [key]: true }));

        try {
            const { data: payload } = await axios.get(route('api.lookup.products.assets', productId));
            setProductAssetsMap((prev) => ({ ...prev, [key]: payload.assets ?? [] }));
        } catch {
            setProductAssetsMap((prev) => ({ ...prev, [key]: [] }));
        } finally {
            setLoadingProductAssets((prev) => ({ ...prev, [key]: false }));
        }
    }, [products]);

    useEffect(() => {
        if (data.allocation_mode !== 'specific') {
            return;
        }

        const productIds = [...new Set(
            (data.items || [])
                .map((item) => item.product_id)
                .filter((productId) => productId && isSerializedProduct(productId, products)),
        )];

        productIds.forEach((productId) => {
            if (!productAssetsMap[String(productId)]) {
                fetchProductAssets(productId);
            }
        });
    }, [data.allocation_mode, data.items, fetchProductAssets, productAssetsMap, products]);

    const applyDurationShortcut = (days) => {
        setData({
            ...data,
            end_date: addDaysToDate(data.start_date, days - 1),
        });
    };

    const applyDepositPercent = (percent) => {
        const amount = Math.round(total * (percent / 100) * 100) / 100;
        setData({
            ...data,
            deposit_mode: 'required',
            deposit_amount: amount > 0 ? String(amount) : '',
        });
    };

    const checkAvailability = useCallback(async () => {
        const itemsWithProduct = (data.items || []).filter((item) => item.product_id);

        if (!itemsWithProduct.length || !data.start_date || !data.end_date) {
            return;
        }

        for (const item of itemsWithProduct) {
            const key = String(item.product_id);
            setAvailabilityMap((prev) => ({ ...prev, [key]: { loading: true } }));

            try {
                const { data: result } = await axios.post(route('availability.check'), {
                    product_id: item.product_id,
                    start_date: data.start_date,
                    end_date: data.end_date,
                });
                setAvailabilityMap((prev) => ({ ...prev, [key]: result }));
            } catch {
                setAvailabilityMap((prev) => ({ ...prev, [key]: { available: null, error: true } }));
            }
        }
    }, [data.end_date, data.items, data.start_date]);

    useEffect(() => {
        if (phase.id !== 'items') {
            return undefined;
        }

        const timer = setTimeout(() => {
            checkAvailability();
        }, 400);

        return () => clearTimeout(timer);
    }, [phase.id, data.start_date, data.end_date, data.items, checkAvailability]);

    const goNext = () => {
        const validation = validatePhase(phase.id, data, partnerAddresses, products);

        if (Object.keys(validation).length > 0) {
            setStepErrors(validation);
            return;
        }

        setStepErrors({});
        const next = Math.min(phaseIndex + 1, WIZARD_PHASES.length - 1);
        setPhaseIndex(next);
        setMaxCompletedIndex((current) => Math.max(current, next));
    };

    const goBack = () => {
        setStepErrors({});
        setPhaseIndex((i) => Math.max(0, i - 1));
    };

    const goToPhase = (index) => {
        if (index <= maxCompletedIndex) {
            setStepErrors({});
            setPhaseIndex(index);
        }
    };

    const confirmRental = () => {
        if (phaseIndex !== WIZARD_PHASES.length - 1) {
            return;
        }

        const validation = validatePhase('client', data, partnerAddresses, products);
        const locationsValidation = validatePhase('locations', data, partnerAddresses, products);
        const billingValidation = validatePhase('billing', data, partnerAddresses, products);
        const itemsValidation = validatePhase('items', data, partnerAddresses, products);
        const merged = { ...validation, ...locationsValidation, ...billingValidation, ...itemsValidation };

        if (Object.keys(merged).length > 0) {
            setStepErrors(merged);

            if (validation.partner_id || validation.start_date || validation.end_date) {
                setPhaseIndex(0);
            } else if (locationsValidation.usage_location || locationsValidation.delivery_address || locationsValidation.return_location) {
                setPhaseIndex(1);
            } else if (itemsValidation.items || itemsValidation.service_activity_id) {
                setPhaseIndex(2);
            } else if (billingValidation.deposit_amount || billingValidation.guarantee_notes || billingValidation.service_activity_id) {
                setPhaseIndex(3);
            }

            return;
        }

        const options = {
            preserveScroll: true,
            transform: (formData) => buildSubmitPayload(formData, partnerAddresses),
            onSuccess: () => onCancel?.(),
        };

        if (isEditing) {
            put(route('commercial.rentals.update', record.id), options);
            return;
        }

        post(route('commercial.rentals.store'), options);
    };

    const preventAccidentalSubmit = (event) => {
        if (event.key !== 'Enter' || event.target.tagName === 'TEXTAREA') {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
    };

    const mergedErrors = { ...errors, ...stepErrors };

    const renderClientPhase = () => (
        <FormSection title="Cliente" icon="user" description="Quem vai alugar os equipamentos." collapsible={false}>
            <FormGrid>
                <FormField label="Cliente" htmlFor="partner_id" required span={12} error={getFieldError(mergedErrors, 'partner_id')}>
                    <EntityRelationField
                        relationKey="partner"
                        value={data.partner_id ?? ''}
                        onChange={(val) => setData('partner_id', val || null)}
                        options={partners}
                        searchParams={ACTIVE_PARTNERS_ONLY}
                        hasError={Boolean(getFieldError(mergedErrors, 'partner_id'))}
                    />
                </FormField>
            </FormGrid>
        </FormSection>
    );

    const renderPeriodSection = () => (
        <FormSection title="Período da locação" icon="calendar-days" description="Quando começa e termina." collapsible={false}>
            <div className="space-y-4">
                <FormGrid>
                    <FormField label="Início" htmlFor="start_date" required span={6} error={getFieldError(mergedErrors, 'start_date')}>
                        <TextInput
                            type="date"
                            className="block w-full"
                            value={data.start_date}
                            onChange={(e) => setData('start_date', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Fim" htmlFor="end_date" required span={6} error={getFieldError(mergedErrors, 'end_date')}>
                        <TextInput
                            type="date"
                            className="block w-full"
                            value={data.end_date}
                            onChange={(e) => setData('end_date', e.target.value)}
                        />
                    </FormField>
                </FormGrid>

                <div className="flex flex-wrap gap-2">
                    {DURATION_SHORTCUTS.map(({ days, label }) => (
                        <SecondaryButton key={days} type="button" onClick={() => applyDurationShortcut(days)}>
                            {label}
                        </SecondaryButton>
                    ))}
                </div>

                <p className="rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600 dark:bg-gray-800/60 dark:text-gray-300">
                    <i className="fa-solid fa-clock mr-2 text-indigo-500" aria-hidden />
                    {periodLabel}
                </p>

                {showRecurrence ? (
                    <FormField
                        label="Ciclo de cobrança (dias)"
                        hint="Locações longas são cobradas em ciclos de até 30 dias."
                        span={12}
                        error={getFieldError(mergedErrors, 'recurrence_cycle_days')}
                    >
                        <TextInput
                            type="number"
                            min="1"
                            max="30"
                            className="block w-full max-w-xs"
                            value={data.recurrence_cycle_days}
                            onChange={(e) => setData('recurrence_cycle_days', e.target.value)}
                        />
                    </FormField>
                ) : null}
            </div>
        </FormSection>
    );

    const renderLocationsPhase = () => {
        if (loadingAddresses) {
            return (
                <FormSection title="Endereços do cliente" icon="location-dot" description="Carregando cadastro de endereços…" collapsible={false}>
                    <LocationsLoadingState />
                </FormSection>
            );
        }

        if (partnerAddresses.length === 0) {
            return (
                <FormSection
                    title="Endereços do cliente"
                    icon="location-dot"
                    description="Local de uso, entrega e devolução vêm do cadastro do parceiro."
                    collapsible={false}
                >
                    <LocationsEmptyState />
                </FormSection>
            );
        }

        const deliveryUsesSame = data.delivery_partner_address_id === LOCATION_SAME_AS_USAGE;
        const returnUsesSame = data.return_partner_address_id === LOCATION_SAME_AS_DELIVERY;

        const pickAlternateAddress = (currentId) => {
            const alternate = partnerAddresses.find((address) => String(address.id) !== String(currentId));

            return alternate?.id ?? partnerAddresses[0]?.id ?? '';
        };

        return (
            <div className="space-y-5">
                <FormSection
                    title="Local de uso"
                    icon="location-dot"
                    description="Onde o equipamento ficará durante a locação."
                    collapsible={false}
                >
                    <div className="space-y-4">
                        <FormField
                            label="Endereço"
                            required
                            span={12}
                            error={getFieldError(mergedErrors, 'usage_location')}
                        >
                            <Select
                                value={data.usage_partner_address_id ?? ''}
                                onChange={(event) => setData('usage_partner_address_id', event.target.value)}
                                allowEmpty
                                emptyLabel="Selecione um endereço"
                            >
                                {partnerAddresses.map((address) => (
                                    <option key={address.id} value={address.id}>
                                        {formatPartnerAddressLabel(address)}
                                    </option>
                                ))}
                            </Select>
                        </FormField>
                        <AddressPreview text={resolvedUsage} />
                    </div>
                </FormSection>

                <FormSection
                    title="Entrega"
                    icon="truck"
                    description="Para onde a equipe leva os equipamentos."
                    collapsible={false}
                >
                    <div className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <ChoiceCard
                                selected={deliveryUsesSame}
                                onClick={() => setData('delivery_partner_address_id', LOCATION_SAME_AS_USAGE)}
                                label="Mesmo local de uso"
                                description="Entrega no endereço selecionado acima."
                                icon="equals"
                            />
                            <ChoiceCard
                                selected={!deliveryUsesSame}
                                onClick={() => setData(
                                    'delivery_partner_address_id',
                                    deliveryUsesSame
                                        ? pickAlternateAddress(data.usage_partner_address_id)
                                        : data.delivery_partner_address_id,
                                )}
                                label="Outro endereço do cliente"
                                description="Escolher outro endereço cadastrado."
                                icon="address-book"
                            />
                        </div>

                        {!deliveryUsesSame ? (
                            <FormField label="Endereço de entrega" span={12} error={getFieldError(mergedErrors, 'delivery_address')}>
                                <Select
                                    value={data.delivery_partner_address_id ?? ''}
                                    onChange={(event) => setData('delivery_partner_address_id', event.target.value)}
                                >
                                    {partnerAddresses.map((address) => (
                                        <option key={address.id} value={address.id}>
                                            {formatPartnerAddressLabel(address)}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                        ) : null}

                        <AddressPreview text={resolvedDelivery} />
                    </div>
                </FormSection>

                <FormSection
                    title="Devolução"
                    icon="rotate-left"
                    description="Onde buscar os equipamentos ao final da locação."
                    collapsible={false}
                >
                    <div className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <ChoiceCard
                                selected={returnUsesSame}
                                onClick={() => setData('return_partner_address_id', LOCATION_SAME_AS_DELIVERY)}
                                label="Mesmo local de entrega"
                                description="Devolver no mesmo ponto de entrega."
                                icon="equals"
                            />
                            <ChoiceCard
                                selected={!returnUsesSame}
                                onClick={() => setData(
                                    'return_partner_address_id',
                                    returnUsesSame
                                        ? pickAlternateAddress(
                                            deliveryUsesSame
                                                ? data.usage_partner_address_id
                                                : data.delivery_partner_address_id,
                                        )
                                        : data.return_partner_address_id,
                                )}
                                label="Outro endereço do cliente"
                                description="Escolher endereço cadastrado para retirada."
                                icon="address-book"
                            />
                        </div>

                        {!returnUsesSame ? (
                            <FormField label="Endereço de devolução" span={12} error={getFieldError(mergedErrors, 'return_location')}>
                                <Select
                                    value={data.return_partner_address_id ?? ''}
                                    onChange={(event) => setData('return_partner_address_id', event.target.value)}
                                >
                                    {partnerAddresses.map((address) => (
                                        <option key={address.id} value={address.id}>
                                            {formatPartnerAddressLabel(address)}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                        ) : null}

                        <AddressPreview text={resolvedReturn} />
                    </div>
                </FormSection>
            </div>
        );
    };

    const renderItemsPhase = () => (
        <>
            <FormSection title="Produtos" icon="box" description="O que será locado e por quanto tempo." collapsible={false}>
                <div>
                    <div className="mb-3 flex items-center justify-between">
                        <h3 className="text-sm font-medium text-gray-700 dark:text-gray-200">Itens da locação</h3>
                        <SecondaryButton type="button" onClick={addItem}>Adicionar produto</SecondaryButton>
                    </div>

                    {getFieldError(mergedErrors, 'items') ? (
                        <p className="mb-3 text-sm text-red-600 dark:text-red-400">{getFieldError(mergedErrors, 'items')}</p>
                    ) : null}

                    {(data.items || []).length === 0 ? (
                        <p className="rounded-lg border border-dashed border-gray-200 px-3 py-6 text-center text-sm text-gray-400 dark:border-gray-700">
                            Nenhum produto adicionado
                        </p>
                    ) : (
                        <div className="space-y-3">
                            <div className="hidden grid-cols-[minmax(0,1fr)_5.5rem_8rem_6.5rem_auto_2rem] gap-3 px-1 text-[11px] font-medium uppercase tracking-wide text-gray-400 md:grid">
                                <span>Produto</span>
                                <span>Qtd</span>
                                <span>Preço</span>
                                <span className="text-right">Total</span>
                                <span>Disponib.</span>
                                <span />
                            </div>
                            {(data.items || []).map((item, index) => (
                                <div
                                    key={`item-${index}`}
                                    className="grid gap-3 rounded-lg border border-gray-100 p-3 md:grid-cols-[minmax(0,1fr)_5.5rem_8rem_6.5rem_auto_2rem] md:items-center md:border-0 md:p-0 dark:border-gray-800"
                                >
                                    <EntityRelationField
                                        relationKey="product"
                                        value={item.product_id ?? ''}
                                        onChange={(val) => updateItem(index, 'product_id', val || '')}
                                        options={products}
                                        hasError={Boolean(getFieldError(mergedErrors, `items.${index}.product_id`))}
                                    />
                                    <TextInput
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        className="block w-full"
                                        value={item.quantity}
                                        aria-label="Quantidade"
                                        onFocus={(e) => e.target.select()}
                                        onChange={(e) => updateItem(index, 'quantity', e.target.value)}
                                    />
                                    <CurrencyInput
                                        className="block w-full"
                                        value={item.unit_price}
                                        aria-label="Preço unitário"
                                        onChange={(e) => updateItem(index, 'unit_price', e.target.value)}
                                    />
                                    <p className="text-right text-sm font-medium tabular-nums text-gray-800 dark:text-gray-100">
                                        {formatMoney(lineTotal(item))}
                                    </p>
                                    <div className="flex items-center">
                                        {item.product_id ? (
                                            <AvailabilityBadge status={availabilityMap[String(item.product_id)]} />
                                        ) : null}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => removeItem(index)}
                                        className="inline-flex h-9 w-8 items-center justify-center rounded-md text-gray-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
                                        aria-label="Remover item"
                                    >
                                        <i className="fa-solid fa-xmark" aria-hidden />
                                    </button>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </FormSection>

            <FormSection title="Reserva de bens" icon="tags" description="Como identificar os equipamentos que saem do estoque." collapsible={false}>
                <div className="grid gap-3 sm:grid-cols-3">
                    {ALLOCATION_OPTIONS.map((option) => (
                        <ChoiceCard
                            key={option.value}
                            selected={data.allocation_mode === option.value}
                            onClick={() => {
                                if (option.value !== 'specific') {
                                    setData({
                                        ...data,
                                        allocation_mode: option.value,
                                        items: data.items.map((item) => ({ ...item, asset_ids: [] })),
                                    });
                                    return;
                                }

                                setData('allocation_mode', option.value);
                            }}
                            label={option.label}
                            description={option.description}
                        />
                    ))}
                </div>
            </FormSection>

            {data.allocation_mode === 'specific' ? (() => {
                const serializedItems = (data.items || [])
                    .map((item, index) => ({ item, index }))
                    .filter(({ item }) => item.product_id && isSerializedProduct(item.product_id, products));

                if (serializedItems.length === 0) {
                    return (
                        <FormSection title="Números de série" icon="barcode" collapsible={false}>
                            <p className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                                Adicione pelo menos um produto seriado ou escolha outro modo de reserva.
                            </p>
                        </FormSection>
                    );
                }

                return (
                    <FormSection title="Números de série" icon="barcode" description="Escolha um bem para cada unidade seriada." collapsible={false}>
                        <div className="space-y-5">
                            {serializedItems.map(({ item, index }) => {
                                const assets = productAssetsMap[String(item.product_id)] ?? [];
                                const loadingAssets = loadingProductAssets[String(item.product_id)];
                                const assetIds = normalizeItemAssetIds(item);
                                const slotCount = serialSlotCount(item.quantity);
                                const productLabel = itemName(item, products);

                                return (
                                    <div key={`serial-${index}`} className="rounded-lg border border-gray-100 p-3 dark:border-gray-800">
                                        <p className="mb-3 text-sm font-medium text-gray-800 dark:text-gray-100">
                                            {productLabel}
                                            <span className="ml-2 font-normal text-gray-500 dark:text-gray-400">
                                                · {slotCount} {slotCount === 1 ? 'unidade' : 'unidades'}
                                            </span>
                                        </p>
                                        {loadingAssets ? (
                                            <p className="text-sm text-gray-500 dark:text-gray-400">
                                                <i className="fa-solid fa-spinner fa-spin mr-2" aria-hidden />
                                                Carregando seriais disponíveis…
                                            </p>
                                        ) : (
                                            <div className="space-y-3">
                                                {assetIds.map((selectedAssetId, slotIndex) => {
                                                    const unavailableIds = collectSelectedAssetIds(
                                                        data.items,
                                                        index,
                                                        slotIndex,
                                                    );
                                                    const availableAssets = assets.filter(
                                                        (asset) => !unavailableIds.includes(String(asset.id))
                                                            || String(asset.id) === String(selectedAssetId),
                                                    );

                                                    return (
                                                        <FormField
                                                            key={`serial-${index}-${slotIndex}`}
                                                            label={slotCount === 1 ? 'Número de série' : `Unidade ${slotIndex + 1}`}
                                                            required
                                                            span={12}
                                                        >
                                                            <Select
                                                                value={selectedAssetId ?? ''}
                                                                onChange={(event) => updateItemAsset(
                                                                    index,
                                                                    slotIndex,
                                                                    event.target.value,
                                                                )}
                                                                allowEmpty
                                                                emptyLabel="Selecione o número de série"
                                                            >
                                                                {availableAssets.map((asset) => (
                                                                    <option key={asset.id} value={asset.id}>
                                                                        {formatAssetOptionLabel(asset, assetStatusNames)}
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
                            })}
                        </div>
                    </FormSection>
                );
            })() : null}

            <FormSection
                title="Serviços extras"
                icon="screwdriver-wrench"
                description="Montagem, operador, frete especial — cobrados à parte da locação."
                defaultOpen={showAdditionalServices}
                collapsible
            >
                <div className="space-y-4">
                    <FormField label="Descrição do serviço" span={12}>
                        <textarea
                            rows={2}
                            value={data.additional_services}
                            onChange={(e) => setData('additional_services', e.target.value)}
                            className={textareaClasses}
                            placeholder="Ex.: Montagem e operador por 1 dia"
                        />
                    </FormField>
                    {(data.additional_services || showAdditionalServices) ? (
                        <FormGrid>
                            <FormField label="Valor do serviço" span={6} error={getFieldError(mergedErrors, 'additional_service_amount')}>
                                <CurrencyInput
                                    className="block w-full"
                                    value={data.additional_service_amount}
                                    onChange={(e) => setData('additional_service_amount', e.target.value)}
                                />
                            </FormField>
                            <FormField
                                label="Tipo de serviço (LC 116)"
                                hint="Obrigatório quando houver valor de serviço."
                                span={6}
                                error={getFieldError(mergedErrors, 'service_activity_id')}
                            >
                                <EntityRelationField
                                    relationKey="serviceActivity"
                                    value={data.service_activity_id ?? ''}
                                    onChange={(val) => setData('service_activity_id', val || null)}
                                    options={serviceActivities}
                                    allowEmpty
                                />
                            </FormField>
                        </FormGrid>
                    ) : (
                        <SecondaryButton type="button" onClick={() => setShowAdditionalServices(true)}>
                            Adicionar serviço extra
                        </SecondaryButton>
                    )}
                </div>
            </FormSection>
        </>
    );

    const renderBillingPhase = () => (
        <>
            <FormSection title="Forma de pagamento" icon="credit-card" collapsible={false}>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {PAYMENT_OPTIONS.map((option) => (
                        <ChoiceCard
                            key={option.value}
                            selected={data.payment_method === option.value}
                            onClick={() => setData('payment_method', option.value)}
                            label={option.label}
                            icon={option.icon}
                        />
                    ))}
                </div>
            </FormSection>

            <FormSection title="Tipo de operação" icon="file-contract" collapsible={false}>
                <div className="grid gap-3 sm:grid-cols-3">
                    {OPERATION_OPTIONS.map((option) => (
                        <ChoiceCard
                            key={option.value}
                            selected={data.operation_type === option.value}
                            onClick={() => setData('operation_type', option.value)}
                            label={option.label}
                            description={option.description}
                            icon={option.icon}
                        />
                    ))}
                </div>
            </FormSection>

            <FormSection title="Caução" icon="hand-holding-dollar" description="Valor retido como garantia e devolvido ao final da locação." collapsible={false}>
                <div className="space-y-4">
                    <div className="grid gap-3 sm:grid-cols-2">
                        {DEPOSIT_OPTIONS.map((option) => (
                            <ChoiceCard
                                key={option.value}
                                selected={data.deposit_mode === option.value}
                                onClick={() => setData({
                                    ...data,
                                    deposit_mode: option.value,
                                    deposit_amount: option.value === 'none' ? '' : data.deposit_amount,
                                })}
                                label={option.label}
                                description={option.description}
                                icon={option.icon}
                            />
                        ))}
                    </div>

                    {data.deposit_mode === 'required' ? (
                        <div className="space-y-3">
                            <FormGrid>
                                <FormField label="Valor da caução" required span={6} error={getFieldError(mergedErrors, 'deposit_amount')}>
                                    <CurrencyInput
                                        className="block w-full"
                                        value={data.deposit_amount}
                                        onChange={(e) => setData('deposit_amount', e.target.value)}
                                    />
                                </FormField>
                            </FormGrid>
                            {total > 0 ? (
                                <div className="flex flex-wrap gap-2">
                                    {DEPOSIT_PERCENT_SHORTCUTS.map((percent) => (
                                        <SecondaryButton key={percent} type="button" onClick={() => applyDepositPercent(percent)}>
                                            {percent}% do total ({formatMoney(total * percent / 100)})
                                        </SecondaryButton>
                                    ))}
                                </div>
                            ) : null}
                        </div>
                    ) : (
                        <FormGrid>
                            <FormField
                                label="Valor da caução"
                                hint='Selecione "Exigir caução" acima para informar um valor.'
                                span={6}
                            >
                                <CurrencyInput className="block w-full" value="" disabled />
                            </FormField>
                        </FormGrid>
                    )}
                </div>
            </FormSection>

            <FormSection title="Garantias" icon="shield-halved" description="Como o cliente garante o cumprimento do contrato." collapsible={false}>
                <div className="space-y-4">
                    <div className="grid gap-3 sm:grid-cols-2">
                        {GUARANTEE_OPTIONS.map((option) => (
                            <ChoiceCard
                                key={option.value}
                                selected={data.guarantee_mode === option.value}
                                onClick={() => setData({
                                    ...data,
                                    guarantee_mode: option.value,
                                    guarantee_notes: option.value === 'default' ? '' : data.guarantee_notes,
                                })}
                                label={option.label}
                                description={option.description}
                                icon={option.icon}
                            />
                        ))}
                    </div>

                    {data.guarantee_mode === 'custom' ? (
                        <FormField label="Condições de garantia" required span={12} error={getFieldError(mergedErrors, 'guarantee_notes')}>
                            <textarea
                                rows={3}
                                value={data.guarantee_notes}
                                onChange={(e) => setData('guarantee_notes', e.target.value)}
                                className={textareaClasses}
                                placeholder="Ex.: Fiador cadastrado, seguro garantia, nota promissória…"
                            />
                        </FormField>
                    ) : (
                        <p className="rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600 dark:bg-gray-800/60 dark:text-gray-300">
                            <i className="fa-solid fa-file-contract mr-2 text-indigo-500" aria-hidden />
                            Serão aplicadas as cláusulas padrão do contrato gerado pelo sistema.
                        </p>
                    )}
                </div>
            </FormSection>

            <FormSection title="Compra pública" icon="landmark" description="Empenho e dados da administração pública." defaultOpen={false}>
                <PublicPurchaseFields data={data} setData={setData} errors={mergedErrors} />
            </FormSection>
        </>
    );

    const paymentLabel = PAYMENT_OPTIONS.find((o) => o.value === data.payment_method)?.label ?? data.payment_method;
    const operationLabel = OPERATION_OPTIONS.find((o) => o.value === data.operation_type)?.label ?? data.operation_type;
    const allocationLabel = ALLOCATION_OPTIONS.find((o) => o.value === data.allocation_mode)?.label ?? data.allocation_mode;
    const billingCycles = rentalDays > 30 ? Math.ceil(rentalDays / Number(data.recurrence_cycle_days || 30)) : 1;

    const renderReviewPhase = () => (
        <>
            <FormSection title="Resumo da locação" icon="clipboard-list" collapsible={false}>
                <dl className="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Cliente</dt>
                        <dd className="font-medium text-gray-900 dark:text-gray-100">{partnerName || '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Período</dt>
                        <dd className="font-medium text-gray-900 dark:text-gray-100">
                            {formatDateBr(data.start_date)} → {formatDateBr(data.end_date)}
                            <span className="mt-0.5 block text-xs font-normal text-gray-500">{periodLabel}</span>
                        </dd>
                    </div>
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Local de uso</dt>
                        <dd className="whitespace-pre-line font-medium text-gray-900 dark:text-gray-100">{resolvedUsage || '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Entrega</dt>
                        <dd className="whitespace-pre-line font-medium text-gray-900 dark:text-gray-100">{resolvedDelivery || '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Devolução</dt>
                        <dd className="whitespace-pre-line font-medium text-gray-900 dark:text-gray-100">{resolvedReturn || '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Itens</dt>
                        <dd className="font-medium text-gray-900 dark:text-gray-100">
                            {summaryLines.length} produto(s) · {formatMoney(total)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Pagamento</dt>
                        <dd className="font-medium text-gray-900 dark:text-gray-100">{paymentLabel}</dd>
                    </div>
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Caução</dt>
                        <dd className="font-medium text-gray-900 dark:text-gray-100">
                            {data.deposit_mode === 'required' && Number(data.deposit_amount) > 0
                                ? formatMoney(data.deposit_amount)
                                : 'Sem caução'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-gray-500 dark:text-gray-400">Garantias</dt>
                        <dd className="font-medium text-gray-900 dark:text-gray-100">
                            {data.guarantee_mode === 'custom'
                                ? (data.guarantee_notes || 'Condições especiais')
                                : 'Padrão do contrato'}
                        </dd>
                    </div>
                </dl>
            </FormSection>

            <div className="grid gap-4 sm:grid-cols-3">
                <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-emerald-600 dark:text-emerald-400">Financeiro</p>
                    <p className="mt-2 text-lg font-semibold tabular-nums text-gray-900 dark:text-white">{formatMoney(total)}</p>
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {billingCycles > 1
                            ? `${billingCycles} ciclos de cobrança · ${paymentLabel}`
                            : `Pagamento via ${paymentLabel}`}
                    </p>
                    {data.deposit_mode === 'required' && Number(data.deposit_amount) > 0 ? (
                        <p className="mt-1 text-xs text-gray-500">Caução: {formatMoney(data.deposit_amount)}</p>
                    ) : null}
                </div>
                <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-sky-600 dark:text-sky-400">Operacional</p>
                    <p className="mt-2 text-sm font-medium text-gray-900 dark:text-white">{allocationLabel}</p>
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {isEditing
                            ? 'Alterações serão salvas no rascunho.'
                            : 'Reserva criada ao confirmar.'}{' '}
                        Separação {data.create_separation ? 'será preparada' : 'não será criada'} automaticamente.
                    </p>
                </div>
                <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-violet-600 dark:text-violet-400">Fiscal</p>
                    <p className="mt-2 text-sm font-medium text-gray-900 dark:text-white">{operationLabel}</p>
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {data.generate_contract ? 'Contrato será gerado após confirmação.' : 'Sem geração automática de contrato.'}
                    </p>
                </div>
            </div>

            <FormSection
                title={isEditing ? 'Opções adicionais:' : 'Ao confirmar, o sistema também:'}
                icon="gears"
                collapsible={false}
            >
                <div className="space-y-4">
                    <ToggleSwitch
                        label="Exigir aprovação interna antes de ativar"
                        checked={Boolean(data.requires_approval)}
                        onChange={(checked) => setData('requires_approval', checked)}
                    />
                    <ToggleSwitch
                        label="Gerar contrato Word → PDF"
                        checked={Boolean(data.generate_contract)}
                        onChange={(checked) => setData('generate_contract', checked)}
                    />
                    <ToggleSwitch
                        label="Solicitar assinatura eletrônica"
                        description="Integração Clicksign (em breve)"
                        checked={Boolean(data.request_signature)}
                        onChange={(checked) => setData('request_signature', checked)}
                    />
                    <ToggleSwitch
                        label="Criar separação pendente após assinatura"
                        checked={Boolean(data.create_separation)}
                        onChange={(checked) => setData('create_separation', checked)}
                    />
                </div>
            </FormSection>

            <FormSection title="Observações" icon="comment" defaultOpen={false}>
                <FormField label="Visíveis ao cliente" span={12} error={getFieldError(mergedErrors, 'notes')}>
                    <textarea
                        rows={3}
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        className={textareaClasses}
                    />
                </FormField>
            </FormSection>
        </>
    );

    const phaseTitle = phase.id === 'review' && isEditing ? 'Revisar e salvar' : phase.title;
    const phaseDescription =
        phase.id === 'review'
            ? isEditing
                ? 'Confira tudo antes de salvar a locação.'
                : phase.description
            : phase.description;

    const renderPhaseContent = () => {
        switch (phase.id) {
            case 'client':
                return (
                    <div className="space-y-5">
                        {renderClientPhase()}
                        {renderPeriodSection()}
                    </div>
                );
            case 'locations':
                return <div className="space-y-5">{renderLocationsPhase()}</div>;
            case 'items':
                return <div className="space-y-5">{renderItemsPhase()}</div>;
            case 'billing':
                return <div className="space-y-5">{renderBillingPhase()}</div>;
            case 'review':
                return <div className="space-y-5">{renderReviewPhase()}</div>;
            default:
                return null;
        }
    };

    return (
        <form
            id={formId}
            onSubmit={(event) => event.preventDefault()}
            onKeyDown={preventAccidentalSubmit}
        >
            <WizardStepper
                phases={WIZARD_PHASES}
                currentIndex={phaseIndex}
                maxCompletedIndex={maxCompletedIndex}
                onStepClick={goToPhase}
            />

            <p className="mb-4 text-sm text-gray-500 dark:text-gray-400">
                Etapa {phaseIndex + 1} de {WIZARD_PHASES.length} — <span className="font-medium text-gray-700 dark:text-gray-200">{phaseTitle}</span>
                {phaseDescription ? (
                    <span className="mt-0.5 block text-xs">{phaseDescription}</span>
                ) : null}
            </p>

            <div className="lg:grid lg:grid-cols-[minmax(0,1fr)_19rem] lg:items-start lg:gap-8">
                <div>
                    <div className="sticky top-0 z-10 mb-4 lg:hidden">
                        <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
                            <button
                                type="button"
                                className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left"
                                aria-expanded={summaryOpen}
                                onClick={() => setSummaryOpen((value) => !value)}
                            >
                                <span className="text-sm text-gray-600 dark:text-gray-300">
                                    {summaryLines.length === 1 ? '1 item' : `${summaryLines.length} itens`}
                                </span>
                                <span className="flex items-center gap-2">
                                    <span className="text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">{formatMoney(total)}</span>
                                    <i className={`fa-solid fa-chevron-${summaryOpen ? 'up' : 'down'} text-xs text-gray-400`} aria-hidden />
                                </span>
                            </button>
                            {summaryOpen ? (
                                <div className="border-t border-gray-100 dark:border-gray-800">
                                    <RentalSummaryPanel
                                        partnerName={partnerName}
                                        periodLabel={periodLabel}
                                        startDate={data.start_date}
                                        endDate={data.end_date}
                                        lines={summaryLines}
                                        total={total}
                                        currentPhaseIndex={phaseIndex}
                                    />
                                </div>
                            ) : null}
                        </div>
                    </div>
                    {renderPhaseContent()}
                </div>
                <aside className="hidden lg:sticky lg:top-0 lg:block">
                    <RentalSummaryPanel
                        partnerName={partnerName}
                        periodLabel={periodLabel}
                        startDate={data.start_date}
                        endDate={data.end_date}
                        lines={summaryLines}
                        total={total}
                        currentPhaseIndex={phaseIndex}
                    />
                </aside>
            </div>

            <FormModalFooter>
                <div className="flex w-full flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-3">
                        <SecondaryButton type="button" disabled={phaseIndex === 0} onClick={goBack}>
                            Voltar
                        </SecondaryButton>
                        {phaseIndex < WIZARD_PHASES.length - 1 ? (
                            <PrimaryButton type="button" onClick={goNext}>
                                Continuar
                            </PrimaryButton>
                        ) : (
                            <PrimaryButton type="button" onClick={confirmRental} disabled={processing}>
                                {isEditing ? 'Salvar locação' : 'Confirmar locação'}
                            </PrimaryButton>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        {onCancel ? (
                            <SecondaryButton type="button" onClick={onCancel}>
                                Cancelar
                            </SecondaryButton>
                        ) : null}
                    </div>
                </div>
            </FormModalFooter>
        </form>
    );
}
