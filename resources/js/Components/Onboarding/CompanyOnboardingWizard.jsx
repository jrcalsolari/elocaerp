import ProductPromoFlowStep from '@/Components/Onboarding/ProductPromoFlowStep';
import ProductPromoMarketingHero from '@/Components/Onboarding/ProductPromoMarketingHero';
import {
    IntentCard,
    IntentSummary,
    OnboardingFooter,
    OnboardingMobileProgress,
    OnboardingRail,
    OnboardingSection,
    OnboardingStepHeader,
    onboardingStepKeys,
} from '@/Components/Onboarding/OnboardingWizardChrome';
import BranchCertificateTab from '@/Pages/Branches/Partials/BranchCertificateTab';
import {
    clearMandatoryPromoTourSession,
    isMandatoryPromoTourSession,
    mandatoryPromoActiveRoute,
    markPromoFlowPrimed,
    setMandatoryPromoTourSession,
} from '@/config/onboardingMandatoryPromo';
import { markProductTourSeen } from '@/config/onboardingProductTours';
import { queueGiaIntro } from '@/config/cockpitVoice';
import { clearQueuedProductTourStart, queueProductTourStart } from '@/utils/productTourAutostart';
import { marketingForRoute } from '@/config/productPromoMarketing';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import MaskedInput from '@/Components/Form/MaskedInput';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { resolveTabMeta } from '@/config/routeTabs';
import { useCepLookup } from '@/hooks/useCepLookup';
import { formatCep, MASKS } from '@/utils/formErrors';
import { destroyTour } from '@/tours/engine';
import { router, useForm, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

const REGIME_OPTIONS = [
    { value: 'simples_nacional', label: 'Simples Nacional', hint: 'Guia única (DAS), comum em ME e EPP' },
    { value: 'lucro_presumido', label: 'Lucro presumido', hint: 'Base de cálculo presumida por atividade' },
    { value: 'lucro_real', label: 'Lucro real', hint: 'Tributação sobre o lucro apurado' },
];

const FISCAL_DOCUMENTS = [
    { key: 'nfe', label: 'NF-e', icon: 'file-lines' },
    { key: 'nfce', label: 'NFC-e (cupom)', icon: 'receipt' },
    { key: 'nfse', label: 'NFS-e (serviços)', icon: 'file-signature' },
];

const WAREHOUSE_BENEFITS = [
    { icon: 'arrow-right-to-bracket', title: 'Entradas e saídas', text: 'Compras, vendas e devoluções atualizam o saldo sozinhas.' },
    { icon: 'calendar-check', title: 'Reservas', text: 'Itens reservados para contratos e pedidos não são vendidos duas vezes.' },
    { icon: 'code-branch', title: 'Mais depósitos depois', text: 'Filiais, obras ou veículos podem virar depósitos quando precisar.' },
];

const ONBOARDING_STATUS_COMPLETED = 'completed';

const DEFAULT_PROMO_ROUTES = ['construtor.index', 'automation.agents.index', 'platform.activation.index'];

function needsFiscal(modules) {
    return modules.some((key) => ['nfe', 'nfce', 'nfse'].includes(key));
}

function PromoStepHeader({ routes, index }) {
    const total = routes.length;

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-400">
                    Diferenciais com IA · {index + 1} de {total}
                </p>
                <p className="text-xs text-gray-500 dark:text-gray-400">Conclua para liberar o próximo</p>
            </div>
            <ol className="grid gap-2" style={{ gridTemplateColumns: `repeat(${total}, minmax(0, 1fr))` }}>
                {routes.map((routeName, dotIndex) => {
                    const entry = marketingForRoute(routeName);
                    const done = dotIndex < index;
                    const current = dotIndex === index;

                    return (
                        <li
                            key={routeName}
                            aria-current={current ? 'step' : undefined}
                            className={`flex items-center gap-2 rounded-lg border px-2.5 py-2 text-xs transition ${
                                current
                                    ? 'border-indigo-300 bg-indigo-50 font-semibold text-indigo-800 shadow-sm dark:border-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-200'
                                    : done
                                      ? 'border-emerald-200 bg-emerald-50/60 text-emerald-800 dark:border-emerald-900/50 dark:bg-emerald-950/20 dark:text-emerald-300'
                                      : 'border-gray-200 text-gray-400 dark:border-gray-700 dark:text-gray-500'
                            }`}
                        >
                            <i
                                className={`fa-solid fa-${done ? 'circle-check' : entry?.icon ?? 'star'} shrink-0`}
                                aria-hidden
                            />
                            <span className="truncate">{entry?.headline ?? routeName}</span>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}

function flattenCatalogSelection(catalog, selectedKeys) {
    const set = new Set(selectedKeys);

    return catalog.map((card) => {
        if (card.children?.length) {
            return {
                ...card,
                children: card.children.map((child) => ({
                    ...child,
                    checked: set.has(child.key),
                })),
            };
        }

        return { ...card, checked: set.has(card.key) };
    });
}

function collectModulesFromCatalog(catalogCards) {
    const keys = new Set();

    for (const card of catalogCards) {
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

export default function CompanyOnboardingWizard() {
    const page = usePage();
    const { openTab } = useWorkspaceTabs();
    const onboarding = page.props.onboarding ?? {};
    const tenantProfile = page.props.tenantProfile ?? {};
    const companyModules = page.props.companyModules ?? {};
    const address = tenantProfile.address ?? {};

    const [hiddenForProductTour, setHiddenForProductTour] = useState(
        () => typeof window !== 'undefined' && isMandatoryPromoTourSession(),
    );
    const [promoLaunching, setPromoLaunching] = useState(false);
    const [promoPresentationPhase, setPromoPresentationPhase] = useState('intro');
    const autoPromoLaunchedForIndexRef = useRef(-1);
    const { lookup: lookupCep, loading: cepLoading } = useCepLookup();

    const selectedModules = companyModules.enabled ?? [];
    const catalogCards = useMemo(
        () => flattenCatalogSelection(onboarding.catalog ?? [], selectedModules),
        [onboarding.catalog, selectedModules],
    );

    const [intentCards, setIntentCards] = useState(catalogCards);

    useEffect(() => {
        setIntentCards(catalogCards);
    }, [catalogCards]);

    useEffect(() => {
        destroyTour();
    }, []);

    const finishMandatoryPromoTour = useCallback(() => {
        const activeRoute = mandatoryPromoActiveRoute();

        if (!activeRoute) {
            clearMandatoryPromoTourSession();
            setHiddenForProductTour(false);
            setPromoLaunching(false);
            router.reload({ only: ['onboarding', 'flash'] });

            return;
        }

        router.post(
            route('onboarding.promo.complete'),
            { route: activeRoute },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    markProductTourSeen(activeRoute);
                    clearMandatoryPromoTourSession();
                    setHiddenForProductTour(false);
                    setPromoLaunching(false);
                    autoPromoLaunchedForIndexRef.current = -1;

                    if (page?.props?.onboarding?.status === ONBOARDING_STATUS_COMPLETED) {
                        queueGiaIntro();
                        openTab({ route: 'cockpit.index' });

                        return;
                    }

                    router.reload({ only: ['onboarding', 'flash'] });
                },
            },
        );
    }, [openTab]);

    useEffect(() => {
        const onTourClosed = () => {
            if (!mandatoryPromoActiveRoute()) {
                return;
            }

            finishMandatoryPromoTour();
        };

        window.addEventListener('gestaohub:tour-closed', onTourClosed);

        return () => window.removeEventListener('gestaohub:tour-closed', onTourClosed);
    }, [finishMandatoryPromoTour]);

    const memberIntro = onboarding.memberIntro === true;
    const step = memberIntro ? 'promo' : (onboarding.mainBranchId ? onboarding.step ?? 'intents' : 'branch');
    const promoIndex = onboarding.promoIndex ?? 0;
    const promoRoutes = onboarding.promoRoutes ?? DEFAULT_PROMO_ROUTES;
    const currentPromoRoute = promoRoutes[promoIndex] ?? null;
    const currentMarketing = marketingForRoute(currentPromoRoute);
    const promoTotal = promoRoutes.length;

    useEffect(() => {
        if (step === 'promo') {
            setPromoPresentationPhase('intro');
        }
    }, [step, promoIndex]);

    const exploreCurrentPromo = useCallback(() => {
        if (!currentPromoRoute) {
            return;
        }

        markPromoFlowPrimed(currentPromoRoute);
        setMandatoryPromoTourSession(currentPromoRoute);
        setHiddenForProductTour(true);
        setPromoLaunching(true);

        queueProductTourStart(currentPromoRoute);

        router.post(
            route('onboarding.promo.explore'),
            { route: currentPromoRoute },
            {
                preserveScroll: true,
                onSuccess: () => {
                    const meta = resolveTabMeta(currentPromoRoute);
                    openTab({ route: currentPromoRoute, title: meta.title, icon: meta.icon });
                },
                onError: () => {
                    clearQueuedProductTourStart();
                    clearMandatoryPromoTourSession();
                    setHiddenForProductTour(false);
                    setPromoLaunching(false);
                    autoPromoLaunchedForIndexRef.current = -1;
                },
            },
        );
    }, [currentPromoRoute, openTab]);

    const startMandatoryPromoTour = useCallback(() => {
        if (promoLaunching || hiddenForProductTour) {
            return;
        }

        if (autoPromoLaunchedForIndexRef.current === promoIndex) {
            return;
        }

        autoPromoLaunchedForIndexRef.current = promoIndex;
        exploreCurrentPromo();
    }, [exploreCurrentPromo, hiddenForProductTour, promoIndex, promoLaunching]);

    const branchForm = useForm({
        name: tenantProfile.name ?? '',
        trade_name: tenantProfile.trade_name ?? '',
        business_regime: '',
        state_registration_exempt: false,
        state_registration: '',
        address: {
            zip_code: address.zip_code ?? '',
            street: address.street ?? '',
            number: address.number ?? '',
            complement: address.complement ?? '',
            neighborhood: address.neighborhood ?? '',
            city: address.city ?? '',
            state: address.state ?? '',
            ibge_code: address.ibge_code ?? '',
        },
    });

    const warehouseForm = useForm({ name: 'Depósito principal' });

    const fiscalForm = useForm({
        municipal_registration: '',
        csc: '',
        csc_id: '',
    });

    const reloadOnboarding = () => {
        router.reload({ only: ['onboarding', 'companyModules', 'flash'] });
    };

    const submitBranch = (event) => {
        event.preventDefault();

        branchForm.post(route('onboarding.branch.store'), {
            preserveScroll: true,
            onSuccess: reloadOnboarding,
        });
    };

    const submitIntents = (event) => {
        event.preventDefault();

        const modules = collectModulesFromCatalog(intentCards);

        router.post(
            route('onboarding.modules.sync'),
            { modules },
            {
                preserveScroll: true,
                onSuccess: reloadOnboarding,
            },
        );
    };

    const submitWarehouse = (event) => {
        event.preventDefault();

        warehouseForm.post(route('onboarding.warehouse.store'), {
            preserveScroll: true,
            onSuccess: reloadOnboarding,
        });
    };

    const submitFiscalMeta = (event) => {
        event?.preventDefault();

        fiscalForm.post(route('onboarding.fiscal.store'), {
            preserveScroll: true,
            onSuccess: reloadOnboarding,
        });
    };

    const skipFiscalSetup = () => {
        router.post(route('onboarding.fiscal.skip'), {}, {
            preserveScroll: true,
            onSuccess: reloadOnboarding,
        });
    };

    const deferWizard = () => {
        router.post(
            route('onboarding.defer'),
            { step },
            {
                preserveScroll: true,
                onSuccess: () => router.reload({ only: ['onboarding'] }),
            },
        );
    };

    const toggleIntentCard = (cardKey, childKey = null) => {
        setIntentCards((current) =>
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

    const liveModules = step === 'intents' ? collectModulesFromCatalog(intentCards) : selectedModules;
    const stepKeys = onboardingStepKeys(liveModules);
    const fiscalDocuments = FISCAL_DOCUMENTS.filter((document) => selectedModules.includes(document.key));

    if (hiddenForProductTour) {
        return null;
    }

    const updateAddress = (field, value) => branchForm.setData('address', { ...branchForm.data.address, [field]: value });

    return (
        <div className="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/70 p-0 backdrop-blur-md sm:p-4">
            <div className="flex h-full w-full max-w-6xl overflow-hidden bg-white shadow-2xl ring-1 ring-black/5 dark:bg-gray-950 dark:ring-white/10 sm:h-[min(92vh,880px)] sm:rounded-3xl">
                {!memberIntro && <OnboardingRail stepKeys={stepKeys} currentStep={step} companyName={tenantProfile.trade_name || tenantProfile.name} />}

                <div className="flex min-w-0 flex-1 flex-col">
                    {!memberIntro && <OnboardingMobileProgress stepKeys={stepKeys} currentStep={step} />}

                    {step === 'branch' && (
                        <form onSubmit={submitBranch} className="flex min-h-0 flex-1 flex-col">
                            <div className="min-h-0 flex-1 space-y-6 overflow-y-auto px-6 py-7 sm:px-8">
                                <OnboardingStepHeader
                                    eyebrow="Bem-vindo ao Gestão Hub"
                                    icon="building"
                                    title="Vamos começar pela sua empresa"
                                    description="Esses dados vão para notas, contratos e documentos. Use as informações da matriz; outras filiais podem ser cadastradas depois."
                                />

                                <OnboardingSection
                                    title="Identificação"
                                    icon="id-card"
                                    aside={
                                        <span className="rounded-full bg-gray-100 px-2.5 py-1 font-mono text-[11px] text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                            CNPJ {tenantProfile.document ?? '—'}
                                        </span>
                                    }
                                >
                                    <div className="space-y-4">
                                        <FormGrid columns={2}>
                                            <FormField label="Razão social / nome" required error={branchForm.errors.name}>
                                                <TextInput
                                                    value={branchForm.data.name}
                                                    onChange={(e) => branchForm.setData('name', e.target.value)}
                                                    className="w-full"
                                                />
                                            </FormField>
                                            <FormField label="Nome fantasia" error={branchForm.errors.trade_name}>
                                                <TextInput
                                                    value={branchForm.data.trade_name}
                                                    onChange={(e) => branchForm.setData('trade_name', e.target.value)}
                                                    className="w-full"
                                                />
                                            </FormField>
                                        </FormGrid>

                                        <FormField label="Regime tributário" required error={branchForm.errors.business_regime}>
                                            <div className="grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label="Regime tributário">
                                                {REGIME_OPTIONS.map((option) => {
                                                    const selected = branchForm.data.business_regime === option.value;

                                                    return (
                                                        <button
                                                            key={option.value}
                                                            type="button"
                                                            role="radio"
                                                            aria-checked={selected}
                                                            onClick={() => branchForm.setData('business_regime', option.value)}
                                                            className={`rounded-xl border px-3.5 py-3 text-left transition ${
                                                                selected
                                                                    ? 'border-indigo-500 bg-indigo-50 ring-1 ring-indigo-500 dark:border-indigo-400 dark:bg-indigo-950/40 dark:ring-indigo-400'
                                                                    : 'border-gray-200 hover:border-gray-300 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800/60'
                                                            }`}
                                                        >
                                                            <span className="flex items-center justify-between gap-2 text-sm font-medium text-gray-900 dark:text-gray-100">
                                                                {option.label}
                                                                {selected && <i className="fa-solid fa-circle-check text-indigo-600 dark:text-indigo-400" aria-hidden />}
                                                            </span>
                                                            <span className="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{option.hint}</span>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </FormField>

                                        <div className="grid items-end gap-4 sm:grid-cols-2">
                                            <ToggleSwitch
                                                checked={branchForm.data.state_registration_exempt}
                                                onChange={(value) => branchForm.setData('state_registration_exempt', value)}
                                                label="Isento de inscrição estadual"
                                            />
                                            {!branchForm.data.state_registration_exempt && (
                                                <FormField label="Inscrição estadual" error={branchForm.errors.state_registration}>
                                                    <TextInput
                                                        value={branchForm.data.state_registration}
                                                        onChange={(e) => branchForm.setData('state_registration', e.target.value)}
                                                        className="w-full"
                                                    />
                                                </FormField>
                                            )}
                                        </div>
                                    </div>
                                </OnboardingSection>

                                <OnboardingSection
                                    title="Endereço fiscal"
                                    icon="location-dot"
                                    aside={
                                        <span className="text-[11px] text-gray-500 dark:text-gray-400">
                                            {cepLoading ? (
                                                <>
                                                    <i className="fa-solid fa-spinner fa-spin mr-1" aria-hidden />
                                                    Buscando CEP…
                                                </>
                                            ) : (
                                                'Preenchemos o endereço a partir do CEP'
                                            )}
                                        </span>
                                    }
                                >
                                    <div className="space-y-4">
                                        <FormGrid columns={3}>
                                            <FormField label="CEP" error={branchForm.errors['address.zip_code']}>
                                                <MaskedInput
                                                    mask={MASKS.cep}
                                                    value={branchForm.data.address.zip_code}
                                                    onChange={(value) => updateAddress('zip_code', value)}
                                                    onBlur={async () => {
                                                        const result = await lookupCep(branchForm.data.address.zip_code);
                                                        if (!result) {
                                                            return;
                                                        }
                                                        branchForm.setData('address', {
                                                            ...branchForm.data.address,
                                                            street: result.street ?? branchForm.data.address.street,
                                                            neighborhood: result.neighborhood ?? branchForm.data.address.neighborhood,
                                                            city: result.city ?? branchForm.data.address.city,
                                                            state: result.state ?? branchForm.data.address.state,
                                                            ibge_code: result.ibge_code ?? branchForm.data.address.ibge_code,
                                                        });
                                                    }}
                                                    disabled={cepLoading}
                                                />
                                            </FormField>
                                            <FormField label="Cidade" className="col-span-2">
                                                <TextInput
                                                    value={branchForm.data.address.city}
                                                    onChange={(e) => updateAddress('city', e.target.value)}
                                                    className="w-full"
                                                />
                                            </FormField>
                                        </FormGrid>
                                        <FormGrid columns={3}>
                                            <FormField label="Logradouro" className="col-span-2">
                                                <TextInput
                                                    value={branchForm.data.address.street}
                                                    onChange={(e) => updateAddress('street', e.target.value)}
                                                    className="w-full"
                                                />
                                            </FormField>
                                            <FormField label="Número">
                                                <TextInput
                                                    value={branchForm.data.address.number}
                                                    onChange={(e) => updateAddress('number', e.target.value)}
                                                    className="w-full"
                                                />
                                            </FormField>
                                        </FormGrid>
                                        {(branchForm.data.address.neighborhood || branchForm.data.address.state) && (
                                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                                <i className="fa-solid fa-map-pin mr-1.5" aria-hidden />
                                                {[branchForm.data.address.neighborhood, branchForm.data.address.state, formatCep(branchForm.data.address.zip_code)]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        )}
                                    </div>
                                </OnboardingSection>
                            </div>
                            <OnboardingFooter>
                                <p className="text-xs text-gray-500 dark:text-gray-400">
                                    <i className="fa-solid fa-lock mr-1.5" aria-hidden />
                                    Dados usados só nos seus documentos.
                                </p>
                                <PrimaryButton type="submit" className="justify-center" disabled={branchForm.processing}>
                                    Salvar e continuar
                                    <i className="fa-solid fa-arrow-right ml-2" aria-hidden />
                                </PrimaryButton>
                            </OnboardingFooter>
                        </form>
                    )}

                    {step === 'intents' && (
                        <form onSubmit={submitIntents} className="flex min-h-0 flex-1 flex-col">
                            <div className="min-h-0 flex-1 space-y-6 overflow-y-auto px-6 py-7 sm:px-8">
                                <OnboardingStepHeader
                                    eyebrow="Monte o seu Gestão Hub"
                                    icon="layer-group"
                                    title="O que a sua empresa faz?"
                                    description="Marque tudo o que se aplica. O menu, os painéis, os relatórios e os agentes de IA mostram só o que você usa, e você pode mudar isso quando quiser."
                                />
                                <ul className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                                    {intentCards.map((card) => (
                                        <li key={card.key}>
                                            <IntentCard card={card} onToggle={toggleIntentCard} />
                                        </li>
                                    ))}
                                </ul>
                                <IntentSummary modules={liveModules} moduleRoles={onboarding.moduleRoles ?? []} />
                            </div>
                            <OnboardingFooter>
                                <SecondaryButton type="button" className="justify-center" onClick={deferWizard}>
                                    Continuar depois
                                </SecondaryButton>
                                <PrimaryButton type="submit" className="justify-center" disabled={liveModules.length === 0}>
                                    Montar meu sistema
                                    <i className="fa-solid fa-arrow-right ml-2" aria-hidden />
                                </PrimaryButton>
                            </OnboardingFooter>
                        </form>
                    )}

                    {step === 'warehouse' && (
                        <form onSubmit={submitWarehouse} className="flex min-h-0 flex-1 flex-col">
                            <div className="min-h-0 flex-1 space-y-6 overflow-y-auto px-6 py-7 sm:px-8">
                                <OnboardingStepHeader
                                    eyebrow="Estoque"
                                    icon="warehouse"
                                    title="Onde ficam os seus itens?"
                                    description="Precisamos de um depósito principal para dar entrada, reservar e movimentar produtos e equipamentos."
                                />
                                <OnboardingSection title="Depósito principal" icon="boxes-stacked">
                                    <FormField label="Nome do depósito" required error={warehouseForm.errors.name}>
                                        <TextInput
                                            value={warehouseForm.data.name}
                                            onChange={(e) => warehouseForm.setData('name', e.target.value)}
                                            className="w-full"
                                        />
                                    </FormField>
                                </OnboardingSection>
                                <ul className="grid gap-3 sm:grid-cols-3">
                                    {WAREHOUSE_BENEFITS.map((benefit) => (
                                        <li
                                            key={benefit.title}
                                            className="rounded-2xl border border-gray-200 bg-gray-50/60 p-4 dark:border-gray-800 dark:bg-gray-900/40"
                                        >
                                            <i className={`fa-solid fa-${benefit.icon} text-indigo-500`} aria-hidden />
                                            <p className="mt-2 text-sm font-medium text-gray-900 dark:text-gray-100">{benefit.title}</p>
                                            <p className="mt-0.5 text-xs leading-relaxed text-gray-500 dark:text-gray-400">{benefit.text}</p>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <OnboardingFooter>
                                <SecondaryButton type="button" className="justify-center" onClick={deferWizard}>
                                    Continuar depois
                                </SecondaryButton>
                                <PrimaryButton type="submit" className="justify-center" disabled={warehouseForm.processing}>
                                    Criar depósito e continuar
                                    <i className="fa-solid fa-arrow-right ml-2" aria-hidden />
                                </PrimaryButton>
                            </OnboardingFooter>
                        </form>
                    )}

                    {step === 'fiscal' && needsFiscal(selectedModules) && (
                        <div className="flex min-h-0 flex-1 flex-col">
                            <div className="min-h-0 flex-1 space-y-6 overflow-y-auto px-6 py-7 sm:px-8">
                                <OnboardingStepHeader
                                    eyebrow="Notas fiscais · opcional"
                                    icon="file-invoice"
                                    title="Deixe a emissão fiscal pronta"
                                    description="Pode pular sem problema: você já usa o sistema sem isso. Nas telas de emissão mostramos o que falta, com um atalho para configurar."
                                />
                                {fiscalDocuments.length > 0 && (
                                    <ul className="flex flex-wrap gap-2">
                                        {fiscalDocuments.map((document) => (
                                            <li
                                                key={document.key}
                                                className="flex items-center gap-2 rounded-full bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-700 ring-1 ring-rose-100 dark:bg-rose-950/30 dark:text-rose-300 dark:ring-rose-900/50"
                                            >
                                                <i className={`fa-solid fa-${document.icon}`} aria-hidden />
                                                {document.label}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {(selectedModules.includes('nfse') || selectedModules.includes('nfce')) && (
                                    <OnboardingSection title="Dados para emissão" icon="sliders">
                                        <div className="space-y-4">
                                            {selectedModules.includes('nfse') && (
                                                <FormField label="Inscrição municipal" error={fiscalForm.errors.municipal_registration}>
                                                    <TextInput
                                                        value={fiscalForm.data.municipal_registration}
                                                        onChange={(e) => fiscalForm.setData('municipal_registration', e.target.value)}
                                                        className="w-full"
                                                    />
                                                </FormField>
                                            )}
                                            {selectedModules.includes('nfce') && (
                                                <FormGrid columns={2}>
                                                    <FormField label="CSC (cupom)" error={fiscalForm.errors.csc}>
                                                        <TextInput
                                                            value={fiscalForm.data.csc}
                                                            onChange={(e) => fiscalForm.setData('csc', e.target.value)}
                                                            className="w-full"
                                                        />
                                                    </FormField>
                                                    <FormField label="ID do CSC" error={fiscalForm.errors.csc_id}>
                                                        <TextInput
                                                            value={fiscalForm.data.csc_id}
                                                            onChange={(e) => fiscalForm.setData('csc_id', e.target.value)}
                                                            className="w-full"
                                                        />
                                                    </FormField>
                                                </FormGrid>
                                            )}
                                        </div>
                                    </OnboardingSection>
                                )}
                                {onboarding.mainBranchId && (
                                    <OnboardingSection title="Certificado digital A1" icon="certificate">
                                        <BranchCertificateTab branchId={onboarding.mainBranchId} certificateInfo={{ configured: false }} />
                                    </OnboardingSection>
                                )}
                            </div>
                            <OnboardingFooter>
                                <SecondaryButton type="button" className="justify-center" onClick={skipFiscalSetup}>
                                    Configurar depois
                                </SecondaryButton>
                                <PrimaryButton type="button" className="justify-center" onClick={submitFiscalMeta} disabled={fiscalForm.processing}>
                                    Salvar e continuar
                                    <i className="fa-solid fa-arrow-right ml-2" aria-hidden />
                                </PrimaryButton>
                            </OnboardingFooter>
                        </div>
                    )}

                    {step === 'promo' && currentPromoRoute && currentMarketing && (
                        <div className="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-7 sm:px-8">
                            <OnboardingStepHeader
                                eyebrow={memberIntro ? `Boas-vindas à ${tenantProfile.trade_name || tenantProfile.name}` : 'Empresa configurada · agora o melhor'}
                                icon="wand-magic-sparkles"
                                title={memberIntro ? 'Antes de começar, conheça a IA que trabalha pela empresa' : 'Conheça a IA que trabalha pela sua empresa'}
                                description="Três recursos que fazem o Gestão Hub ir além de um ERP: telas sob medida, automação 24/7 e implantação acelerada."
                            />
                            <PromoStepHeader routes={promoRoutes} index={promoIndex} />
                            {promoPresentationPhase === 'intro' ? (
                                <ProductPromoMarketingHero
                                    marketing={currentMarketing}
                                    promoTotal={promoTotal}
                                    onContinueToFlow={() => setPromoPresentationPhase('flow')}
                                />
                            ) : (
                                <ProductPromoFlowStep
                                    marketing={currentMarketing}
                                    launching={promoLaunching}
                                    onBack={() => setPromoPresentationPhase('intro')}
                                    onStartTour={startMandatoryPromoTour}
                                />
                            )}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
