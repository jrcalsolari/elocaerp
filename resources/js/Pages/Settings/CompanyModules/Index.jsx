import AppShell from '@/Layouts/AppShell';
import FormSection from '@/Components/FormSection';
import PrimaryButton from '@/Components/PrimaryButton';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import TextInput from '@/Components/TextInput';
import FormField from '@/Components/Form/FormField';
import BranchCertificateTab from '@/Pages/Branches/Partials/BranchCertificateTab';
import { expandEnabledModules } from '@/config/companyModules';
import { Head, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';

function flattenCatalog(catalog, enabledSet) {
    return catalog.map((card) => {
        if (card.children?.length) {
            return {
                ...card,
                children: card.children.map((child) => ({
                    ...child,
                    checked: enabledSet.has(child.key),
                })),
            };
        }

        return { ...card, checked: enabledSet.has(card.key) };
    });
}

function collectModules(cards) {
    const keys = new Set();

    for (const card of cards) {
        if (card.children?.length) {
            for (const child of card.children) {
                if (child.checked) {
                    keys.add(child.key);
                }
            }
        } else if (card.checked) {
            keys.add(card.key);
        }
    }

    return [...keys];
}

export default function Index({
    catalog = [],
    enabledModules = [],
    hasWarehouse = false,
    certificateConfigured = false,
    mainBranchId = null,
    municipalRegistration = '',
}) {
    const enabledSet = useMemo(() => new Set(expandEnabledModules(enabledModules)), [enabledModules]);
    const [cards, setCards] = useState(() => flattenCatalog(catalog, enabledSet));

    const form = useForm({
        modules: [...enabledSet],
        warehouse_name: hasWarehouse ? '' : 'Depósito principal',
        municipal_registration: municipalRegistration ?? '',
        csc: '',
        csc_id: '',
    });

    const selected = collectModules(cards);
    const needsWarehouse = !hasWarehouse && selected.some((key) => ['sales', 'rentals', 'purchases', 'stock'].includes(key));
    const needsFiscal = selected.some((key) => ['nfe', 'nfce', 'nfse'].includes(key)) && !certificateConfigured;

    const toggleCard = (cardKey, childKey = null) => {
        setCards((current) =>
            current.map((card) => {
                if (card.key !== cardKey) {
                    return card;
                }

                if (childKey && card.children) {
                    return {
                        ...card,
                        children: card.children.map((child) =>
                            child.key === childKey ? { ...child, checked: !child.checked } : child,
                        ),
                    };
                }

                return { ...card, checked: !card.checked };
            }),
        );
    };

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            modules: collectModules(cards),
        }));

        form.put(route('settings.company-modules.update'));
    };

    return (
        <AppShell header="O que usamos aqui">
            <Head title="O que usamos aqui" />
            <form onSubmit={submit} className="mx-auto max-w-4xl space-y-6 p-4">
                <FormSection
                    title="Funcionalidades ativas"
                    description="Ligue ou desligue áreas do menu conforme sua empresa crescer. Nada do que já foi lançado é apagado."
                >
                    <ul className="grid gap-3 sm:grid-cols-2">
                        {cards.map((card) => (
                            <li key={card.key} className="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                                {!card.children ? (
                                    <ToggleSwitch
                                        checked={Boolean(card.checked)}
                                        onChange={() => toggleCard(card.key)}
                                        label={card.label}
                                        description={card.description}
                                    />
                                ) : (
                                    <div className="space-y-3">
                                        <div>
                                            <p className="font-medium text-gray-900 dark:text-gray-100">{card.label}</p>
                                            <p className="text-sm text-gray-500 dark:text-gray-400">{card.description}</p>
                                        </div>
                                        <ul className="space-y-2">
                                            {card.children.map((child) => (
                                                <li key={child.key}>
                                                    <ToggleSwitch
                                                        checked={Boolean(child.checked)}
                                                        onChange={() => toggleCard(card.key, child.key)}
                                                        label={child.label}
                                                    />
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                </FormSection>

                {needsWarehouse && (
                    <FormSection title="Depósito" description="Precisamos de um local de estoque para estas funções.">
                        <FormField label="Nome do depósito" error={form.errors.warehouse_name}>
                            <TextInput
                                value={form.data.warehouse_name}
                                onChange={(e) => form.setData('warehouse_name', e.target.value)}
                                className="w-full max-w-md"
                            />
                        </FormField>
                    </FormSection>
                )}

                {needsFiscal && mainBranchId && (
                    <FormSection title="Notas fiscais" description="Certificado e dados complementares para emitir documentos.">
                        {selected.includes('nfse') && (
                            <FormField label="Inscrição municipal" className="mb-4" error={form.errors.municipal_registration}>
                                <TextInput
                                    value={form.data.municipal_registration}
                                    onChange={(e) => form.setData('municipal_registration', e.target.value)}
                                    className="w-full max-w-md"
                                />
                            </FormField>
                        )}
                        <BranchCertificateTab branchId={mainBranchId} certificateInfo={{ configured: certificateConfigured }} />
                    </FormSection>
                )}

                <PrimaryButton type="submit" disabled={form.processing}>
                    Salvar
                </PrimaryButton>
            </form>
        </AppShell>
    );
}