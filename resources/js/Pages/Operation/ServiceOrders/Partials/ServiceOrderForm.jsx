import CommercialDocumentForm from '@/Pages/Commercial/Partials/CommercialDocumentForm';
import { formatDateTime, toCalendarDateInput } from '@/utils/datetime';
import { optionLabel } from '@/utils/formSummary';
import { formatMoney } from '@/utils/money';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import CurrencyInput from '@/Components/Form/CurrencyInput';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import SecondaryButton from '@/Components/SecondaryButton';
import { textareaClasses } from '@/config/formClasses';
import { resolveInitialPartnerId } from '@/utils/commercialCreateDefaults';
import axios from 'axios';
import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function defaultServiceOrderDueLocal() {
    const date = new Date();
    date.setDate(date.getDate() + 7);
    const pad = (value) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

const emptyEquipment = () => ({
    name: '',
    brand: '',
    model: '',
    serial: '',
    conditions: '',
    defects: '',
    accessories: '',
    solution: '',
    report: '',
    terms: '',
    asset_id: '',
    product_id: '',
    rental_key: '',
    source: '',
});

const equipmentOptionValue = (entry) => {
    if (entry.type === 'asset') {
        return `asset:${entry.asset_id}`;
    }

    return `product:${entry.product_id}`;
};

const EQUIPMENT_SOURCES = [
    { value: 'rental', label: 'Alugado', hint: 'Manutenção de item em contrato' },
    { value: 'stock', label: 'Estoque', hint: 'Bem do pátio ou depósito' },
    { value: 'third_party', label: 'De terceiro', hint: 'Assistência técnica' },
];

export function presentedEquipmentSource(source, equipments = []) {
    if (source === 'rental' || source === 'stock' || source === 'third_party') {
        return source;
    }

    return (equipments ?? []).some((equipment) => equipment.asset_id) ? 'stock' : 'third_party';
}

const equipmentMatchesRental = (equipment, rentalEquipment) => rentalEquipment.some((entry) => {
    if (equipment.rental_key) {
        return equipmentOptionValue(entry) === equipment.rental_key;
    }

    if (equipment.asset_id && entry.type === 'asset') {
        return String(entry.asset_id) === String(equipment.asset_id);
    }

    if (equipment.product_id) {
        return String(entry.product_id) === String(equipment.product_id);
    }

    return false;
});

export function resetServiceOrderEquipmentContext(setData) {
    setData((current) => ({
        ...current,
        rental_id: '',
        equipments: [emptyEquipment()],
    }));
}

const identityFromAsset = (asset) => ({
    name: asset?.product?.name ?? asset?.asset_tag ?? '',
    brand: asset?.manufacturer ?? '',
    model: asset?.model ?? '',
    serial: asset?.serial_number ?? asset?.asset_tag ?? '',
});

const identityFromRentalEntry = (entry) => ({
    name: entry?.name ?? entry?.label ?? '',
    brand: entry?.brand ?? '',
    model: entry?.model ?? '',
    serial: entry?.serial ?? '',
});

const hasCatalogSelection = (equipment) => Boolean(
    equipment.asset_id || equipment.rental_key,
);

const resolveEquipmentIdentity = (equipment, assets = []) => {
    if (!equipment.asset_id) {
        return equipment;
    }

    const asset = assets.find((entry) => String(entry.id) === String(equipment.asset_id));

    if (!asset) {
        return equipment;
    }

    return {
        ...equipment,
        ...identityFromAsset(asset),
        name: equipment.name || identityFromAsset(asset).name,
    };
};

function EquipmentCatalogSummary({ equipment }) {
    const details = [
        equipment.brand,
        equipment.model,
        equipment.serial ? `Série/tag: ${equipment.serial}` : '',
    ].filter(Boolean);

    if (!equipment.name && details.length === 0) {
        return null;
    }

    return (
        <div className="rounded-md border border-gray-100 bg-gray-50 px-3 py-2 text-sm dark:border-gray-800 dark:bg-gray-800/40">
            {equipment.name && (
                <p className="font-medium text-gray-900 dark:text-gray-100">{equipment.name}</p>
            )}
            {details.length > 0 && (
                <p className="mt-0.5 text-gray-500 dark:text-gray-400">{details.join(' · ')}</p>
            )}
        </div>
    );
}

export function defaultServiceOrderFormData() {
    const now = new Date();
    const entryLocal = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 16);

    return {
        partner_id: '',
        branch_id: '',
        warehouse_id: '',
        price_table_id: '',
        salesperson_id: '',
        sales_channel_id: '',
        cost_center_id: '',
        carrier_id: '',
        freight_amount: '',
        inform_delivery_address: false,
        delivery_address: '',
        discount: '',
        other_amount: '',
        show_total_on_print: true,
        payment_method: '',
        payment_terms: 'cash',
        installments_count: 2,
        notes: '',
        internal_notes: '',
        items: [],
        status: 'open',
        priority: 'medium',
        maintenance_type: 'corrective',
        entry_at: entryLocal,
        due_at: defaultServiceOrderDueLocal(),
        technician_ids: [],
        equipment_source: 'third_party',
        rental_id: '',
        equipments: [emptyEquipment()],
        issue_date: toCalendarDateInput(),
        document_type: 'service_order',
        field_activity_type_id: '',
        partner_address_id: '',
        sla_policy_id: '',
    };
}

function ServiceOrderFieldSection({
    data,
    setData,
    errors,
    fieldActivityTypes = [],
    slaPolicyOptions = [],
}) {
    const [partnerAddresses, setPartnerAddresses] = useState([]);
    const [loadingAddresses, setLoadingAddresses] = useState(false);

    useEffect(() => {
        if (!data.partner_id) {
            setPartnerAddresses([]);
            setData('partner_address_id', '');
            return;
        }

        let cancelled = false;
        setLoadingAddresses(true);

        axios.get(route('api.lookup.partners.addresses', data.partner_id))
            .then((response) => {
                if (cancelled) {
                    return;
                }
                const addresses = response.data.addresses ?? response.data ?? [];
                setPartnerAddresses(addresses);
            })
            .finally(() => {
                if (!cancelled) {
                    setLoadingAddresses(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [data.partner_id]);

    if (fieldActivityTypes.length === 0 && slaPolicyOptions.length === 0) {
        return null;
    }

    return (
        <FormDetailSection
            title="Visita em campo"
            icon="map-location-dot"
            persistKey="service-order:field"
            errors={errors}
            fields={['field_activity_type_id', 'sla_policy_id', 'partner_address_id']}
            summary={[
                { label: 'Atividade', value: optionLabel(fieldActivityTypes, data.field_activity_type_id) },
                { label: 'SLA', value: optionLabel(slaPolicyOptions, data.sla_policy_id) },
                { label: 'Endereço', value: optionLabel(partnerAddresses, data.partner_address_id, { labelKey: 'label' }) },
            ]}
        >
            <FormGrid>
                {fieldActivityTypes.length > 0 && (
                    <FormField label="Tipo de atividade" span={6} error={errors.field_activity_type_id}>
                        <Select
                            value={data.field_activity_type_id ?? ''}
                            onChange={(e) => setData('field_activity_type_id', e.target.value)}
                        >
                            <option value="">Padrão da visita</option>
                            {fieldActivityTypes.map((type) => (
                                <option key={type.id} value={type.id}>{type.name}</option>
                            ))}
                        </Select>
                    </FormField>
                )}
                {slaPolicyOptions.length > 0 && (
                    <FormField label="Política SLA (campo)" span={6} error={errors.sla_policy_id}>
                        <Select
                            value={data.sla_policy_id ?? ''}
                            onChange={(e) => setData('sla_policy_id', e.target.value)}
                        >
                            <option value="">Sem SLA específico</option>
                            {slaPolicyOptions.map((policy) => (
                                <option key={policy.id} value={policy.id}>{policy.name}</option>
                            ))}
                        </Select>
                    </FormField>
                )}
                <FormField
                    label="Endereço do atendimento"
                    span={12}
                    error={errors.partner_address_id}
                    hint={!data.partner_id ? 'Selecione o cliente no atendimento.' : undefined}
                >
                    <Select
                        value={data.partner_address_id ?? ''}
                        onChange={(e) => setData('partner_address_id', e.target.value)}
                        disabled={!data.partner_id || loadingAddresses}
                    >
                        <option value="">
                            {loadingAddresses ? 'Carregando endereços…' : 'Endereço principal / padrão'}
                        </option>
                        {partnerAddresses.map((address) => (
                            <option key={address.id} value={address.id}>
                                {[address.label, address.city, address.state].filter(Boolean).join(' — ')}
                            </option>
                        ))}
                    </Select>
                </FormField>
            </FormGrid>
        </FormDetailSection>
    );
}

function ServiceOrderContextSections({
    data,
    setData,
    errors,
    technicians = [],
    costCenters = [],
    statusOptions = [],
    priorityOptions = [],
    assets = [],
    fieldActivityTypes = [],
    slaPolicyOptions = [],
    render,
}) {
    const [rentals, setRentals] = useState([]);
    const [rentalEquipment, setRentalEquipment] = useState([]);
    const [loadingRentals, setLoadingRentals] = useState(false);
    const [loadingRentalEquipment, setLoadingRentalEquipment] = useState(false);

    const equipmentSource = presentedEquipmentSource(data.equipment_source, data.equipments);
    const isRental = equipmentSource === 'rental';
    const isStock = equipmentSource === 'stock';
    const isThirdParty = equipmentSource === 'third_party';
    const partnerChangeInitialized = useRef(false);

    useEffect(() => {
        if (!partnerChangeInitialized.current) {
            partnerChangeInitialized.current = true;
            return;
        }

        resetServiceOrderEquipmentContext(setData);
    }, [data.partner_id]);

    useEffect(() => {
        if (!data.partner_id) {
            setRentals([]);
            setRentalEquipment([]);
            return;
        }

        let cancelled = false;
        setLoadingRentals(true);

        axios.get(route('api.lookup.partners.active-rentals', data.partner_id), {
            params: { purpose: 'service_order' },
        })
            .then((response) => {
                if (cancelled) {
                    return;
                }
                setRentals(response.data.rentals ?? []);
            })
            .finally(() => {
                if (!cancelled) {
                    setLoadingRentals(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [data.partner_id]);

    useEffect(() => {
        if (!isRental || loadingRentals || !data.rental_id || rentals.length === 0) {
            return;
        }

        const rentalStillValid = rentals.some((entry) => String(entry.id) === String(data.rental_id));

        if (!rentalStillValid) {
            resetServiceOrderEquipmentContext(setData);
        }
    }, [rentals, loadingRentals, data.rental_id, isRental]);

    useEffect(() => {
        if (!isRental || !data.rental_id) {
            setRentalEquipment([]);
            return;
        }

        const rental = rentals.find((entry) => String(entry.id) === String(data.rental_id));
        if (rental?.branch_id && !data.branch_id) {
            setData('branch_id', rental.branch_id);
        }

        let cancelled = false;
        setLoadingRentalEquipment(true);

        axios.get(route('api.lookup.commercial-documents.involved-equipment', data.rental_id))
            .then((response) => {
                if (cancelled) {
                    return;
                }
                setRentalEquipment(response.data.equipment ?? []);
            })
            .finally(() => {
                if (!cancelled) {
                    setLoadingRentalEquipment(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [data.rental_id, isRental, rentals]);

    useEffect(() => {
        if (!isRental || !data.rental_id || loadingRentalEquipment) {
            return;
        }

        setData((current) => {
            const equipments = current.equipments ?? [];
            let changed = false;

            const nextEquipments = equipments.map((equipment) => {
                const hasSelection = equipment.rental_key || equipment.asset_id || equipment.product_id;

                if (!hasSelection) {
                    return equipment;
                }

                if (equipmentMatchesRental(equipment, rentalEquipment)) {
                    return equipment;
                }

                changed = true;

                return emptyEquipment();
            });

            return changed ? { ...current, equipments: nextEquipments } : current;
        });
    }, [rentalEquipment, loadingRentalEquipment, data.rental_id, isRental]);

    const setEquipmentSource = (source) => {
        setData((current) => ({
            ...current,
            equipment_source: source,
            rental_id: source === 'rental' ? current.rental_id : '',
            equipments: [emptyEquipment()],
        }));
    };

    const addTechnician = () => {
        const next = [...(data.technician_ids ?? [])];
        const candidate = technicians.find((t) => !next.includes(String(t.id)));
        if (candidate) {
            setData('technician_ids', [...next, String(candidate.id)]);
        }
    };

    const removeTechnician = (index) => {
        setData('technician_ids', (data.technician_ids ?? []).filter((_, i) => i !== index));
    };

    const patchEquipment = (index, patch) => {
        const equipments = [...(data.equipments ?? [])];
        equipments[index] = { ...equipments[index], ...patch };
        setData('equipments', equipments);
    };

    const pickRentalEquipment = (index, value) => {
        const entry = rentalEquipment.find((item) => equipmentOptionValue(item) === value);

        if (!entry) {
            patchEquipment(index, {
                rental_key: '',
                asset_id: '',
                product_id: '',
                name: '',
                brand: '',
                model: '',
                serial: '',
                source: 'rental',
            });
            return;
        }

        patchEquipment(index, {
            rental_key: value,
            asset_id: entry.asset_id ?? '',
            product_id: entry.product_id ?? '',
            source: 'rental',
            ...identityFromRentalEntry(entry),
        });
    };

    const pickStandaloneAsset = (index, assetId) => {
        const asset = assets.find((entry) => String(entry.id) === String(assetId));

        if (!assetId) {
            patchEquipment(index, {
                asset_id: '',
                product_id: '',
                name: '',
                brand: '',
                model: '',
                serial: '',
                source: 'standalone',
                rental_key: '',
            });
            return;
        }

        patchEquipment(index, {
            asset_id: assetId,
            product_id: asset?.product_id ?? '',
            source: 'standalone',
            rental_key: '',
            ...identityFromAsset(asset),
        });
    };

    const statusPriorityCenterFields = (
        <FormGrid>
            <FormField label="Situação" span={4} error={errors.status}>
                <Select value={data.status ?? 'open'} onChange={(e) => setData('status', e.target.value)}>
                    {statusOptions.map((option) => (
                        <option key={option.value} value={option.value}>{option.label}</option>
                    ))}
                </Select>
            </FormField>
            <FormField label="Entrada" span={4} error={errors.entry_at}>
                <TextInput type="datetime-local" className="block w-full" value={data.entry_at ?? ''} onChange={(e) => setData('entry_at', e.target.value)} />
            </FormField>
            <FormField label="Saída prevista" span={4} error={errors.due_at}>
                <TextInput type="datetime-local" className="block w-full" value={data.due_at ?? ''} onChange={(e) => setData('due_at', e.target.value)} />
            </FormField>
            <FormField label="Centro de custo" span={6} error={errors.cost_center_id}>
                <EntityRelationField
                    relationKey="costCenter"
                    value={data.cost_center_id ?? ''}
                    onChange={(val) => setData('cost_center_id', val || '')}
                    options={costCenters}
                    allowEmpty
                />
            </FormField>
        </FormGrid>
    );

    const equipmentSourceSwitcher = (
        <div className="grid grid-cols-1 gap-2 sm:grid-cols-3" role="radiogroup" aria-label="Origem do equipamento">
            {EQUIPMENT_SOURCES.map((option) => {
                const selected = equipmentSource === option.value;

                return (
                    <label
                        key={option.value}
                        className={`cursor-pointer rounded-lg border px-3 py-2 ${selected ? 'border-indigo-500 bg-indigo-50 dark:border-indigo-400 dark:bg-indigo-950/40' : 'border-gray-200 dark:border-gray-700'}`}
                    >
                        <input
                            type="radio"
                            name="equipment_source"
                            value={option.value}
                            checked={selected}
                            onChange={() => setEquipmentSource(option.value)}
                            className="sr-only"
                        />
                        <span className="block text-sm font-medium text-gray-900 dark:text-gray-100">{option.label}</span>
                        <span className="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{option.hint}</span>
                    </label>
                );
            })}
        </div>
    );

    const rentalContractField = isRental ? (
        <FormGrid>
            <FormField
                label="Contrato / locação"
                required
                span={6}
                error={errors.rental_id}
                hint={!data.partner_id ? 'Selecione o cliente antes.' : undefined}
            >
                <Select
                    value={data.rental_id ?? ''}
                    onChange={(e) => {
                        setData((current) => ({
                            ...current,
                            rental_id: e.target.value,
                            equipments: [emptyEquipment()],
                        }));
                    }}
                    disabled={!data.partner_id || loadingRentals}
                >
                    <option value="">
                        {loadingRentals ? 'Carregando contratos…' : 'Selecione o contrato'}
                    </option>
                    {rentals.map((rental) => (
                        <option key={rental.id} value={rental.id}>{rental.label}</option>
                    ))}
                </Select>
            </FormField>
        </FormGrid>
    ) : null;

    const renderEquipmentBlock = (index, equipment, { compact = false, extrasOnly = false } = {}) => {
        const resolvedEquipment = resolveEquipmentIdentity(equipment, assets);
        const catalogSelected = hasCatalogSelection(resolvedEquipment);
        const several = (data.equipments?.length ?? 0) > 1;
        const bare = !several && (compact || extrasOnly);

        const body = (
                <FormGrid>
                    {!extrasOnly && isRental && (
                        <FormField
                            label="Equipamento do contrato"
                            required
                            span={6}
                            error={errors[`equipments.${index}.asset_id`]}
                        >
                            <Select
                                value={equipment.rental_key ?? ''}
                                onChange={(e) => pickRentalEquipment(index, e.target.value)}
                                disabled={!data.rental_id || loadingRentalEquipment}
                            >
                                <option value="">
                                    {loadingRentalEquipment ? 'Carregando equipamentos…' : 'Selecione'}
                                </option>
                                {rentalEquipment.map((entry) => (
                                    <option key={equipmentOptionValue(entry)} value={equipmentOptionValue(entry)}>
                                        {entry.label}
                                    </option>
                                ))}
                            </Select>
                        </FormField>
                    )}
                    {!extrasOnly && isStock && (
                        <FormField
                            label="Bem do estoque"
                            required
                            span={6}
                            error={errors[`equipments.${index}.asset_id`]}
                        >
                            <EntityRelationField
                                relationKey="asset"
                                value={equipment.asset_id ?? ''}
                                onChange={(val) => pickStandaloneAsset(index, val)}
                                options={assets}
                                allowEmpty
                            />
                        </FormField>
                    )}
                    {!extrasOnly && (isRental || isStock) && catalogSelected && (
                        <FormField label="Identificação" span={6}>
                            <EquipmentCatalogSummary equipment={resolvedEquipment} />
                        </FormField>
                    )}
                    {!extrasOnly && isThirdParty && (
                        <>
                            <FormField label="Descrição" required span={6} error={errors[`equipments.${index}.name`]}>
                                <TextInput
                                    className="block w-full"
                                    value={equipment.name ?? ''}
                                    onChange={(e) => patchEquipment(index, { name: e.target.value })}
                                    placeholder="Equipamento do cliente"
                                />
                            </FormField>
                            <FormField label="Marca" span={2} error={errors[`equipments.${index}.brand`]}>
                                <TextInput className="block w-full" value={equipment.brand ?? ''} onChange={(e) => patchEquipment(index, { brand: e.target.value })} />
                            </FormField>
                            <FormField label="Modelo" span={2} error={errors[`equipments.${index}.model`]}>
                                <TextInput className="block w-full" value={equipment.model ?? ''} onChange={(e) => patchEquipment(index, { model: e.target.value })} />
                            </FormField>
                            <FormField label="Série / tag" span={2} error={errors[`equipments.${index}.serial`]}>
                                <TextInput className="block w-full" value={equipment.serial ?? ''} onChange={(e) => patchEquipment(index, { serial: e.target.value })} />
                            </FormField>
                        </>
                    )}
                    {compact && !extrasOnly && (
                        <FormField label="Problema" span={12} error={errors[`equipments.${index}.defects`]}>
                            <textarea
                                rows={2}
                                value={equipment.defects ?? ''}
                                onChange={(e) => patchEquipment(index, { defects: e.target.value })}
                                placeholder="O que o cliente relatou"
                                className={textareaClasses}
                            />
                        </FormField>
                    )}
                    {(extrasOnly || !compact) && [
                        ['conditions', 'Condições'],
                        ...(!compact && !extrasOnly ? [['defects', 'Defeitos']] : []),
                        ['accessories', 'Acessórios'],
                        ['solution', 'Solução'],
                    ].map(([field, label]) => (
                        <FormField key={field} label={label} span={6}>
                            <textarea
                                rows={2}
                                value={equipment[field] ?? ''}
                                onChange={(e) => patchEquipment(index, { [field]: e.target.value })}
                                className={textareaClasses}
                            />
                        </FormField>
                    ))}
                    {(extrasOnly || !compact) && (
                        <>
                            <FormField label="Laudo" span={12}>
                                <textarea
                                    rows={2}
                                    value={equipment.report ?? ''}
                                    onChange={(e) => patchEquipment(index, { report: e.target.value })}
                                    className={textareaClasses}
                                />
                            </FormField>
                            <FormField label="Termos" span={12}>
                                <textarea
                                    rows={2}
                                    value={equipment.terms ?? ''}
                                    onChange={(e) => patchEquipment(index, { terms: e.target.value })}
                                    className={textareaClasses}
                                />
                            </FormField>
                        </>
                    )}
                </FormGrid>
        );

        if (bare) {
            return <div key={`equipment-${index}`}>{body}</div>;
        }

        return (
            <div key={`equipment-${index}`} className="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                <div className="mb-3 flex items-center justify-between gap-3">
                    <h4 className="text-sm font-semibold text-gray-800 dark:text-gray-100">
                        Equipamento {index + 1}
                    </h4>
                    {!extrasOnly && several && (
                        <SecondaryButton type="button" onClick={() => setData('equipments', (data.equipments ?? []).filter((_, i) => i !== index))}>
                            Remover
                        </SecondaryButton>
                    )}
                </div>
                {body}
            </div>
        );
    };

    const techniciansSection = (
        <div className="space-y-3">
            {(data.technician_ids ?? []).map((technicianId, index) => (
                <FormGrid key={`tech-${index}`} className="items-end">
                    <FormField label={index === 0 ? 'Técnico' : `Técnico ${index + 1}`} span={10}>
                        <EntityRelationField
                            relationKey="technician"
                            value={technicianId}
                            onChange={(val) => {
                                const next = [...(data.technician_ids ?? [])];
                                next[index] = val || '';
                                setData('technician_ids', next);
                            }}
                            options={technicians}
                        />
                    </FormField>
                    <FormField span={2}>
                        <SecondaryButton type="button" className="w-full" onClick={() => removeTechnician(index)}>
                            Remover
                        </SecondaryButton>
                    </FormField>
                </FormGrid>
            ))}
            <SecondaryButton type="button" onClick={addTechnician}>
                Adicionar técnico
            </SecondaryButton>
        </div>
    );

    const equipment = (
        <FormSection
            title="Equipamento"
            icon="screwdriver-wrench"
            collapsible={false}
            description="Uma origem só: item alugado, bem do estoque ou equipamento de terceiro. O laudo vem depois dos serviços."
        >
            <div className="space-y-4">
                {equipmentSourceSwitcher}
                {rentalContractField}
                {(data.equipments ?? []).map((item, index) => renderEquipmentBlock(index, item, { compact: true }))}
                <SecondaryButton type="button" onClick={() => setData('equipments', [...(data.equipments ?? []), emptyEquipment()])}>
                    Adicionar equipamento
                </SecondaryButton>
            </div>
        </FormSection>
    );

    const technicianNames = (data.technician_ids ?? [])
        .map((technicianId) => optionLabel(technicians, technicianId))
        .filter(Boolean);
    const statusLabel = statusOptions.find((option) => String(option.value) === String(data.status))?.label;
    const hasReport = (data.equipments ?? []).some((item) =>
        ['conditions', 'accessories', 'solution', 'report', 'terms'].some((field) => String(item?.[field] ?? '').trim() !== ''),
    );

    const details = (
        <>
            <FormDetailSection
                title="Técnicos"
                icon="user-gear"
                persistKey="service-order:technicians"
                errors={errors}
                fields={['technician_ids']}
                summary={technicianNames.length > 0 ? technicianNames.join(', ') : []}
                emptySummary="Nenhum técnico"
            >
                {techniciansSection}
            </FormDetailSection>

            <FormDetailSection
                title="Situação e prazos"
                icon="clock"
                persistKey="service-order:schedule"
                errors={errors}
                fields={['status', 'entry_at', 'due_at', 'cost_center_id']}
                summary={[
                    statusLabel,
                    data.due_at ? { label: 'Saída prevista', value: formatDateTime(data.due_at) } : null,
                    { label: 'Centro de custo', value: optionLabel(costCenters, data.cost_center_id) },
                ]}
            >
                {statusPriorityCenterFields}
            </FormDetailSection>

            <ServiceOrderFieldSection
                data={data}
                setData={setData}
                errors={errors}
                fieldActivityTypes={fieldActivityTypes}
                slaPolicyOptions={slaPolicyOptions}
            />

            <FormDetailSection
                title="Laudo"
                icon="file-lines"
                persistKey="service-order:report"
                errors={errors}
                fields={['equipments']}
                summary={hasReport ? 'Preenchido' : []}
                emptySummary="Condições, acessórios, solução e termos"
            >
                <div className="space-y-4">
                    {(data.equipments ?? []).map((item, index) => renderEquipmentBlock(index, item, { extrasOnly: true }))}
                </div>
            </FormDetailSection>
        </>
    );

    return render({ equipment, details });
}

function ServiceOrderTypePriorityFields({ data, setData, errors, maintenanceTypeOptions = [], priorityOptions = [] }) {
    return (
        <>
            <FormField label="Tipo de O.S." htmlFor="maintenance_type" span={3} error={errors.maintenance_type}>
                <Select
                    id="maintenance_type"
                    value={data.maintenance_type ?? 'corrective'}
                    onChange={(e) => setData('maintenance_type', e.target.value)}
                >
                    {maintenanceTypeOptions.map((option) => (
                        <option key={option.id} value={option.id}>{option.name}</option>
                    ))}
                </Select>
            </FormField>
            <FormField label="Prioridade" htmlFor="priority" span={3} error={errors.priority}>
                <Select id="priority" value={data.priority || 'medium'} onChange={(e) => setData('priority', e.target.value)}>
                    {priorityOptions.map((option) => (
                        <option key={option.id} value={option.id}>{option.name}</option>
                    ))}
                </Select>
            </FormField>
        </>
    );
}

function ServiceOrderTotalsSection({ data, setData, errors }) {
    return (
        <FormDetailSection
            title="Outros valores e impressão"
            icon="calculator"
            persistKey="service-order:totals"
            errors={errors}
            fields={['other_amount', 'show_total_on_print']}
            summary={[
                Number(data.other_amount || 0) > 0 ? { label: 'Outros valores', value: formatMoney(data.other_amount) } : null,
                data.show_total_on_print ? 'Total na impressão' : 'Total oculto na impressão',
            ]}
        >
            <FormGrid>
                <FormField label="Outros valores" span={4} error={errors.other_amount}>
                    <CurrencyInput value={data.other_amount ?? ''} onChange={(val) => setData('other_amount', val)} />
                </FormField>
                <FormField label="Impressão" span={8}>
                    <ToggleSwitch
                        label="Exibir valor total na impressão"
                        checked={Boolean(data.show_total_on_print)}
                        onChange={(checked) => setData('show_total_on_print', checked)}
                    />
                </FormField>
            </FormGrid>
        </FormDetailSection>
    );
}

export function ServiceOrderCreateForm(props) {
    const {
        partners,
        products,
        serviceProducts,
        paymentMethods,
        salesChannels = [],
        carriers,
        representatives,
        technicians = [],
        costCenters = [],
        branches,
        warehouses = [],
        assets = [],
        statusOptions = [],
        priorityOptions = [],
        maintenanceTypeOptions = [],
        fieldActivityTypes = [],
        slaPolicyOptions = [],
        onCancel,
        onSuccess,
        cancelHref,
        initialPartnerId = '',
    } = props;

    const mainBranch = branches.find((branch) => branch.is_main) ?? branches[0];
    const defaultWarehouse = warehouses.find((warehouse) => String(warehouse.branch_id) === String(mainBranch?.id))
        ?? warehouses[0];

    const { data, setData, post, processing, errors } = useForm({
        ...defaultServiceOrderFormData(),
        branch_id: mainBranch?.id ?? branches[0]?.id ?? '',
        warehouse_id: defaultWarehouse?.id ?? '',
        partner_id: resolveInitialPartnerId({ partners, initialPartnerId }),
        salesperson_id: representatives[0]?.id ?? '',
        technician_ids: technicians[0] ? [String(technicians[0].id)] : [],
        sales_channel_id: salesChannels[0]?.id ?? '',
    });

    const submit = (e) => {
        e.preventDefault();
        if (processing) {
            return;
        }

        // QA2-X-023: como em Vendas, a O.S. aberta fecha o overlay (o 2º clique não duplica).
        post(route('operation.service-orders.store'), {
            preserveScroll: true,
            onSuccess: onSuccess ?? onCancel,
        });
    };

    const contextProps = {
        data,
        setData,
        errors,
        technicians,
        costCenters,
        statusOptions,
        priorityOptions,
        assets,
        fieldActivityTypes,
        slaPolicyOptions,
    };

    return (
        <ServiceOrderContextSections
            {...contextProps}
            render={({ equipment, details }) => (
                <CommercialDocumentForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Abrir O.S."
                    cancelHref={cancelHref}
                    onCancel={onCancel}
                    partners={partners}
                    products={products}
                    serviceProducts={serviceProducts}
                    paymentMethods={paymentMethods}
                    salesChannels={salesChannels}
                    carriers={carriers}
                    representatives={representatives}
                    branches={branches}
                    warehouses={warehouses}
                    maintenanceTypeOptions={maintenanceTypeOptions}
                    documentType="service_order"
                    onPartnerChange={() => resetServiceOrderEquipmentContext(setData)}
                    essentialCompanion={(
                        <ServiceOrderTypePriorityFields
                            data={data}
                            setData={setData}
                            errors={errors}
                            maintenanceTypeOptions={maintenanceTypeOptions}
                            priorityOptions={priorityOptions}
                        />
                    )}
                    middleSections={equipment}
                    detailSections={details}
                    issueDetailSection={<ServiceOrderTotalsSection data={data} setData={setData} errors={errors} />}
                />
            )}
        />
    );
}

export function ServiceOrderEditForm({ record, onCancel, ...props }) {
    const metadata = record?.metadata ?? {};
    const productItems = (record?.items ?? []).filter((item) => !item.product?.is_service);
    const serviceItems = (record?.items ?? []).filter((item) => item.product?.is_service);

    const { data, setData, put, processing, errors } = useForm({
        ...defaultServiceOrderFormData(),
        branch_id: record?.branch_id ?? '',
        warehouse_id: record?.warehouse_id ?? '',
        cost_center_id: record?.cost_center_id ?? '',
        partner_id: record?.parties?.find((p) => p.role === 'customer' || p.role === 'client')?.partner_id ?? '',
        salesperson_id: record?.parties?.find((p) => p.role === 'salesperson')?.partner_id ?? '',
        technician_ids: (record?.parties ?? []).filter((p) => p.role === 'technician').map((p) => String(p.partner_id)),
        sales_channel_id: record?.sales_channel_id ?? '',
        status: record?.status ?? 'open',
        priority: record?.priority ?? '',
        maintenance_type: metadata.maintenance_type ?? 'corrective',
        entry_at: record?.entry_at ? record.entry_at.slice(0, 16) : '',
        due_at: record?.due_at ? record.due_at.slice(0, 16) : defaultServiceOrderDueLocal(),
        issue_date: record?.issue_date ?? '',
        notes: record?.notes ?? '',
        internal_notes: metadata.internal_notes ?? '',
        discount: record?.discount ?? '',
        freight_amount: record?.freight_amount ?? '',
        other_amount: record?.other_amount ?? '',
        show_total_on_print: record?.show_total_on_print ?? true,
        payment_method: metadata.payment_method ?? '',
        payment_terms: metadata.payment_terms ?? 'cash',
        installments_count: metadata.installments_count ?? 2,
        inform_delivery_address: Boolean(metadata.inform_delivery_address),
        delivery_address: metadata.delivery_address ?? '',
        equipment_source: presentedEquipmentSource(
            metadata.equipment_source ?? (metadata.rental_id ? 'rental' : 'third_party'),
            metadata.equipments,
        ),
        rental_id: metadata.rental_id ?? '',
        equipments: metadata.equipments?.length
            ? metadata.equipments.map((equipment) => ({
                ...equipment,
                rental_key: equipment.rental_key
                    || (equipment.asset_id ? `asset:${equipment.asset_id}` : '')
                    || (equipment.product_id ? `product:${equipment.product_id}` : ''),
            }))
            : [emptyEquipment()],
        field_activity_type_id: record?.field_activity_type_id ?? '',
        partner_address_id: record?.partner_address_id ?? '',
        sla_policy_id: record?.sla_policy_id ?? '',
        items: [
            ...productItems.map((item) => ({
                product_id: item.product_id,
                description: item.description,
                quantity: item.quantity,
                unit_price: item.unit_price,
                is_service: false,
            })),
            ...serviceItems.map((item) => ({
                product_id: item.product_id,
                description: item.description,
                quantity: item.quantity,
                unit_price: item.unit_price,
                is_service: true,
            })),
        ],
    });

    const submit = (e) => {
        e.preventDefault();
        put(route('operation.service-orders.update', record.id), { preserveScroll: true });
    };

    const contextProps = {
        data,
        setData,
        errors,
        technicians: props.technicians ?? [],
        costCenters: props.costCenters ?? [],
        statusOptions: props.statusOptions ?? [],
        priorityOptions: props.priorityOptions ?? [],
        assets: props.assets ?? [],
        fieldActivityTypes: props.fieldActivityTypes ?? [],
        slaPolicyOptions: props.slaPolicyOptions ?? [],
    };

    return (
        <ServiceOrderContextSections
            {...contextProps}
            render={({ equipment, details }) => (
                <CommercialDocumentForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Salvar O.S."
                    onCancel={onCancel}
                    {...props}
                    documentType="service_order"
                    documentId={record?.id}
                    attachments={record?.attachments ?? []}
                    onPartnerChange={() => resetServiceOrderEquipmentContext(setData)}
                    essentialCompanion={(
                        <ServiceOrderTypePriorityFields
                            data={data}
                            setData={setData}
                            errors={errors}
                            maintenanceTypeOptions={props.maintenanceTypeOptions ?? []}
                            priorityOptions={props.priorityOptions ?? []}
                        />
                    )}
                    middleSections={equipment}
                    detailSections={details}
                    issueDetailSection={<ServiceOrderTotalsSection data={data} setData={setData} errors={errors} />}
                />
            )}
        />
    );
}
