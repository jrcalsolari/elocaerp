import AutomationSchedulePicker from '@/Components/Automation/AutomationSchedulePicker';
import FormModalFooter from '@/Components/Form/FormModalFooter';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { normalizeTriggerConfig } from '@/config/automationSchedule';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const initialTrigger = normalizeTriggerConfig({
    events: [],
    interval_minutes: null,
    schedule: {
        mode: 'simple',
        poll_minutes: null,
        daily_times: [],
        weekly: null,
        hourly_minute: null,
        cron: null,
    },
});

const FORM_ID = 'flow-create-wizard';

const STEPS = [
    {
        id: 'name',
        label: 'Nome',
        title: 'Como chamar este fluxo?',
        subtitle: 'Um nome claro ajuda a achar o fluxo na lista depois.',
    },
    {
        id: 'events',
        label: 'Eventos',
        title: 'Quando acontece?',
        subtitle:
            'Marque os eventos que disparam o fluxo na hora. Varredura e horários você ajusta depois em Editar gatilho.',
    },
];

function FlowCreateStepper({ steps, currentIndex, maxReached, onStepClick }) {
    return (
        <nav aria-label="Etapas do novo fluxo" className="mb-5">
            <ol className="flex items-center gap-1 sm:gap-2">
                {steps.map((step, index) => {
                    const isCurrent = index === currentIndex;
                    const isCompleted = index < currentIndex;
                    const isClickable = index <= maxReached && index !== currentIndex;

                    return (
                        <li key={step.id} className="flex min-w-0 flex-1 items-center">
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
                                <span className="truncate text-[11px] font-medium">{step.label}</span>
                            </button>
                            {index < steps.length - 1 && (
                                <i
                                    className={`fa-solid fa-chevron-right mx-0.5 shrink-0 text-[10px] ${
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
                    style={{ width: `${((currentIndex + 1) / steps.length) * 100}%` }}
                />
            </div>
        </nav>
    );
}

export default function FlowCreateModal({ show, onClose }) {
    const [step, setStep] = useState(0);
    const [maxReached, setMaxReached] = useState(0);

    const form = useForm({
        name: '',
        enabled: false,
        trigger_config: initialTrigger,
    });

    const currentStep = STEPS[step] ?? STEPS[0];

    useEffect(() => {
        if (!show) {
            setStep(0);
            setMaxReached(0);
            form.reset();
            form.setData('trigger_config', initialTrigger);
        }
    }, [show]);

    const canAdvanceFromName = useMemo(() => form.data.name.trim().length > 0, [form.data.name]);

    const goNext = () => {
        if (step === 0 && !canAdvanceFromName) {
            return;
        }

        const next = Math.min(step + 1, STEPS.length - 1);
        setStep(next);
        setMaxReached((prev) => Math.max(prev, next));
    };

    const goBack = () => {
        setStep((s) => Math.max(0, s - 1));
    };

    const submit = (e) => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            trigger_config: normalizeTriggerConfig(data.trigger_config),
        }));
        form.post(route('automation.flows.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                form.setData('trigger_config', initialTrigger);
                setStep(0);
                setMaxReached(0);
                onClose();
            },
        });
    };

    if (!show) {
        return null;
    }

    const isLastStep = step === STEPS.length - 1;

    return (
        <FormModalLayout
            onClose={onClose}
            title="Novo fluxo"
            subtitle={`Etapa ${step + 1} de ${STEPS.length} · ${currentStep.title}`}
            icon="diagram-project"
            zIndex={220}
        >
            <form id={FORM_ID} onSubmit={submit} className="flex flex-col gap-4">
                <FlowCreateStepper
                    steps={STEPS}
                    currentIndex={step}
                    maxReached={maxReached}
                    onStepClick={(index) => {
                        if (index === 0 || canAdvanceFromName) {
                            setStep(index);
                        }
                    }}
                />

                <div className="rounded-xl border border-gray-100 bg-gray-50/60 px-4 py-3 dark:border-gray-800 dark:bg-gray-900/40">
                    <h2 className="text-sm font-semibold text-gray-900 dark:text-white">{currentStep.title}</h2>
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{currentStep.subtitle}</p>
                </div>

                {step === 0 && (
                    <div>
                        <InputLabel value="Nome do fluxo" />
                        <TextInput
                            className="mt-1 w-full"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            hasError={Boolean(form.errors.name)}
                            autoFocus
                            placeholder="Ex.: Avisar financeiro quando parceiro mudar"
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    goNext();
                                }
                            }}
                        />
                        <InputError message={form.errors.name} className="mt-1" />
                    </div>
                )}

                {step === 1 && (
                    <AutomationSchedulePicker
                        value={form.data.trigger_config}
                        onChange={(next) => form.setData('trigger_config', next)}
                        errors={form.errors}
                        variant="plain"
                        showHeading={false}
                        visibleTabs={['events']}
                    />
                )}

                <FormModalFooter>
                    <div className="flex w-full flex-wrap items-center justify-between gap-3">
                        <div className="flex shrink-0">
                            {step === 0 ? (
                                <SecondaryButton type="button" onClick={onClose}>
                                    Cancelar
                                </SecondaryButton>
                            ) : (
                                <SecondaryButton type="button" onClick={goBack}>
                                    Voltar
                                </SecondaryButton>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center justify-end gap-2">
                            {isLastStep ? (
                                <PrimaryButton type="submit" form={FORM_ID} disabled={form.processing}>
                                    {form.processing ? 'Criando…' : 'Criar fluxo'}
                                </PrimaryButton>
                            ) : (
                                <PrimaryButton
                                    type="button"
                                    onClick={goNext}
                                    disabled={step === 0 && !canAdvanceFromName}
                                >
                                    Continuar
                                </PrimaryButton>
                            )}
                        </div>
                    </div>
                </FormModalFooter>
            </form>
        </FormModalLayout>
    );
}