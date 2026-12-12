import { useConfirm } from '@/Components/ConfirmDialog';
import FormModalTabBar from '@/Components/Form/FormModalTabBar';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import Icon from '@/Components/Icon';
import ActionsBoard from '@/Components/Integrations/Inbound/ActionsBoard';
import CopyField from '@/Components/Integrations/Inbound/CopyField';
import DeliveryTimeline from '@/Components/Integrations/Inbound/DeliveryTimeline';
import DryRunPreview from '@/Components/Integrations/Inbound/DryRunPreview';
import MappingBoard, { computeCoverage } from '@/Components/Integrations/Inbound/MappingBoard';
import SignatureSnippets from '@/Components/Integrations/Inbound/SignatureSnippets';
import TargetPicker from '@/Components/Integrations/Inbound/TargetPicker';
import StatusBadge from '@/Components/StatusBadge';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { collectLeaves } from '@/utils/inboundMapping';
import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

const EMPTY_MAPPING = { fields: [], children: [] };

const TABS = [
    { id: 'general', label: 'Geral', icon: 'sliders' },
    { id: 'endpoint', label: 'Endpoint e segurança', icon: 'shield-halved' },
    { id: 'mapping', label: 'Mapeamento', icon: 'diagram-project' },
    { id: 'actions', label: 'Ações e condições', icon: 'code-branch' },
    { id: 'test', label: 'Testar', icon: 'flask' },
    { id: 'events', label: 'Eventos', icon: 'list-ul' },
];

function fromWebhook(webhook) {
    return {
        name: webhook.name ?? '',
        description: webhook.description ?? '',
        source_system: webhook.source_system ?? '',
        target_key: webhook.target_key ?? '',
        operation_mode: webhook.operation_mode ?? 'upsert',
        external_id_path: webhook.external_id_path ?? '',
        event_id_path: webhook.event_id_path ?? '',
        status: webhook.status ?? 'active',
        acting_user_id: webhook.acting_user_id ?? '',
        trigger_flows: Boolean(webhook.trigger_flows),
        filter_rules: webhook.filter_rules ?? { match: 'all', rules: [] },
        principal_mode: webhook.principal_mode ?? 'always',
        routes: webhook.routes ?? [],
        mapping: webhook.mapping ?? EMPTY_MAPPING,
        signature_header: webhook.signature_header ?? 'X-Signature',
        signature_algorithm: webhook.signature_algorithm ?? 'sha256',
        signature_encoding: webhook.signature_encoding ?? 'hex',
        signature_prefix: webhook.signature_prefix ?? '',
        timestamp_header: webhook.timestamp_header ?? '',
        timestamp_tolerance_seconds: webhook.timestamp_tolerance_seconds ?? 300,
        ip_allowlist: (webhook.ip_allowlist ?? []).join('\n'),
    };
}

function tabForError(key) {
    if (key.startsWith('mapping')) {
        return 'mapping';
    }
    if (key.startsWith('routes') || key.startsWith('filter_rules') || key === 'principal_mode') {
        return 'actions';
    }
    if (key.startsWith('signature') || key.startsWith('timestamp') || key.startsWith('ip_allowlist')) {
        return 'endpoint';
    }
    if (key === 'payload_json') {
        return 'test';
    }

    return 'general';
}

/**
 * Editor do webhook de entrada (modal em tela cheia): configuração, segurança, de/para, ações condicionais,
 * simulação e log ao vivo.
 */
export default function InboundWebhookEditor({ webhook, catalog, deliveries, delivery, initialTab = 'general', onClose }) {
    const { flash } = usePage().props;
    const confirm = useConfirm();
    const [tab, setTab] = useState(initialTab);
    const [sample, setSample] = useState(webhook.sample_payload ?? null);
    const [testJson, setTestJson] = useState(() => (webhook.sample_payload ? JSON.stringify(webhook.sample_payload, null, 2) : ''));
    const [testResult, setTestResult] = useState(null);
    const [testing, setTesting] = useState(false);
    const [listening, setListening] = useState(Boolean(webhook.listening_until));
    const syncAfterSave = useRef(false);
    const form = useForm(fromWebhook(webhook));

    const targets = catalog?.targets ?? [];
    const target = useMemo(() => targets.find((item) => item.key === form.data.target_key) ?? null, [targets, form.data.target_key]);
    const secret = flash?.inbound_webhook_secret?.id === webhook.id ? flash.inbound_webhook_secret.secret : null;
    const leaves = useMemo(() => collectLeaves(sample ?? {}), [sample]);

    useEffect(() => {
        if (syncAfterSave.current) {
            syncAfterSave.current = false;
            const next = fromWebhook(webhook);
            form.setDefaults(next);
            form.setData(next);
        }
        setListening(Boolean(webhook.listening_until));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [webhook]);

    useEffect(() => {
        if (flash?.inbound_webhook_test?.webhook_id === webhook.id) {
            setTestResult(flash.inbound_webhook_test);
        }
    }, [flash?.inbound_webhook_test, webhook.id]);

    useTenantChannel(`inbound-webhooks.${webhook.id}`, '.inbound-webhook.delivery.updated', (event) => {
        if (event?.delivery?.sample_captured && event.delivery.sample_payload) {
            setSample(event.delivery.sample_payload);
            setTestJson(JSON.stringify(event.delivery.sample_payload, null, 2));
            setListening(false);
            router.reload({ only: ['webhooks'], preserveUrl: true });
        }
    });

    const errorCounts = useMemo(() => {
        const counts = {};
        Object.keys(form.errors).forEach((key) => {
            const id = tabForError(key);
            counts[id] = (counts[id] ?? 0) + 1;
        });

        return counts;
    }, [form.errors]);

    const save = (options = {}) => {
        syncAfterSave.current = true;
        form.transform((data) => ({
            ...data,
            acting_user_id: data.acting_user_id || null,
            ip_allowlist: data.ip_allowlist.split(/[\n,]/).map((ip) => ip.trim()).filter(Boolean),
        }));
        form.put(route('platform.inbound-webhooks.update', webhook.id), {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                syncAfterSave.current = false;
                const first = Object.keys(errors)[0];
                if (first) {
                    setTab(tabForError(first));
                }
            },
            ...options,
        });
    };

    const changeTarget = async (key) => {
        if (key === form.data.target_key) {
            return;
        }
        const hasMapping = (form.data.mapping?.fields?.length ?? 0) + (form.data.mapping?.children?.length ?? 0) > 0;
        if (hasMapping) {
            const accepted = await confirm({
                title: 'Trocar o destino principal?',
                message: 'O de/para do destino atual será limpo, porque os campos são outros.',
                confirmLabel: 'Trocar destino',
            });
            if (!accepted) {
                return;
            }
        }
        form.setData((data) => ({ ...data, target_key: key, mapping: EMPTY_MAPPING }));
    };

    const toggleListening = () => {
        router.post(route('platform.inbound-webhooks.listen', webhook.id), listening ? { stop: true } : {}, {
            preserveScroll: true,
            preserveState: true,
            only: ['webhooks', 'flash'],
            onSuccess: () => setListening(!listening),
        });
    };

    const rotate = async (kind) => {
        const accepted = await confirm(kind === 'secret'
            ? {
                title: 'Gerar novo segredo?',
                message: `O segredo atual continua aceito por ${catalog?.secretGraceHours ?? 24}h para você atualizar o sistema de origem sem perder eventos.`,
                confirmLabel: 'Gerar segredo',
            }
            : {
                title: 'Gerar nova URL?',
                message: 'A URL atual deixa de funcionar na hora. Eventos enviados para ela serão recusados.',
                confirmLabel: 'Gerar nova URL',
            });
        if (accepted) {
            router.post(route(kind === 'secret' ? 'platform.inbound-webhooks.rotate-secret' : 'platform.inbound-webhooks.rotate-token', webhook.id), {}, { preserveScroll: true, preserveState: true });
        }
    };

    const runTest = () => {
        const post = () => {
            setTesting(true);
            router.post(route('platform.inbound-webhooks.test', webhook.id), { payload_json: testJson, save_as_sample: true }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    try {
                        setSample(JSON.parse(testJson));
                    } catch {
                        // o servidor já validou o JSON
                    }
                },
                onError: (errors) => form.setError(errors),
                onFinish: () => setTesting(false),
            });
        };

        if (form.isDirty) {
            save({ onSuccess: post });

            return;
        }

        form.clearErrors('payload_json');
        post();
    };

    const jumpToMapping = (actionKey) => setTab(actionKey === 'principal' ? 'mapping' : 'actions');

    const coverage = computeCoverage(target, form.data.mapping);

    const footer = (
        <div className="flex w-full items-center gap-3">
            {form.isDirty ? (
                <span className="inline-flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-300">
                    <span className="h-2 w-2 rounded-full bg-amber-400" />
                    Alterações não salvas
                </span>
            ) : form.recentlySuccessful ? (
                <span className="inline-flex items-center gap-1.5 text-xs text-emerald-600">
                    <Icon name="check" />
                    Salvo
                </span>
            ) : null}
            <div className="ml-auto flex items-center gap-2">
                <button type="button" onClick={onClose} className="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800">
                    Fechar
                </button>
                <button
                    type="button"
                    onClick={() => save()}
                    disabled={form.processing || !form.isDirty}
                    className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-50"
                >
                    <Icon name={form.processing ? 'spinner' : 'floppy-disk'} className={form.processing ? 'animate-spin' : ''} />
                    Salvar
                </button>
            </div>
        </div>
    );

    return (
        <FormModalLayout
            onClose={onClose}
            title={
                <div className="flex items-center gap-2">
                    <h1 className="truncate text-base font-semibold text-gray-900 dark:text-gray-100">{form.data.name || 'Webhook de entrada'}</h1>
                    <StatusBadge value={webhook.status} entityType="inbound_webhook" />
                </div>
            }
            subtitle={`${target?.label ?? '—'} · ${webhook.source_system}${form.data.routes.length ? ` · +${form.data.routes.length} ${form.data.routes.length === 1 ? 'ação' : 'ações'}` : ''}`}
            icon="tower-broadcast"
            zIndex={220}
            mainClassName="w-full max-w-none"
            actions={footer}
        >
            <FormModalTabBar>
                <nav className="-mb-px flex gap-1 overflow-x-auto">
                    {TABS.map((item) => (
                        <button
                            key={item.id}
                            type="button"
                            onClick={() => setTab(item.id)}
                            className={`inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition ${
                                tab === item.id ? 'border-indigo-500 text-indigo-700 dark:text-indigo-300' : 'border-transparent text-gray-500 hover:text-gray-800 dark:hover:text-gray-200'
                            }`}
                        >
                            <Icon name={item.icon} />
                            {item.label}
                            {errorCounts[item.id] ? (
                                <span className="rounded-full bg-rose-500 px-1.5 text-[10px] font-bold text-white">{errorCounts[item.id]}</span>
                            ) : item.id === 'mapping' && coverage.total > 0 && coverage.done < coverage.total ? (
                                <span className="rounded-full bg-amber-100 px-1.5 text-[10px] font-semibold text-amber-800">{coverage.done}/{coverage.total}</span>
                            ) : item.id === 'actions' && form.data.routes.length > 0 ? (
                                <span className="rounded-full bg-violet-100 px-1.5 text-[10px] font-semibold text-violet-700">{form.data.routes.length}</span>
                            ) : null}
                        </button>
                    ))}
                </nav>
            </FormModalTabBar>

            {secret && (
                <div className="mb-4 rounded-2xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                    <p className="flex items-center gap-2 text-sm font-semibold text-amber-900 dark:text-amber-100">
                        <Icon name="key" />
                        Copie o segredo agora: ele não será exibido de novo
                    </p>
                    <div className="mt-2 max-w-3xl">
                        <CopyField value={secret} tone="highlight" masked />
                    </div>
                </div>
            )}

            {tab === 'general' && (
                <GeneralTab form={form} catalog={catalog} target={target} leaves={leaves} onTargetChange={changeTarget} />
            )}

            {tab === 'endpoint' && (
                <EndpointTab form={form} webhook={webhook} catalog={catalog} onRotate={rotate} />
            )}

            {tab === 'mapping' && (
                form.data.principal_mode === 'never' ? (
                    <div className="mx-auto mt-10 max-w-md text-center">
                        <Icon name="power-off" className="text-3xl text-gray-300" />
                        <p className="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">Destino principal desligado</p>
                        <p className="mt-1 text-xs text-gray-500">Só as ações condicionais gravam. Configure o de/para de cada uma em Ações e condições.</p>
                        <button type="button" onClick={() => setTab('actions')} className="mt-3 text-sm font-medium text-indigo-600 hover:underline">Ir para Ações e condições</button>
                    </div>
                ) : (
                    <MappingBoard
                        target={target}
                        mapping={form.data.mapping}
                        onChange={(mapping) => form.setData('mapping', mapping)}
                        samplePayload={sample}
                        catalog={catalog}
                        errors={form.errors}
                        onCapture={toggleListening}
                        listening={listening}
                    />
                )
            )}

            {tab === 'actions' && (
                <ActionsBoard form={form} catalog={catalog} samplePayload={sample} errors={form.errors} onCapture={toggleListening} listening={listening} />
            )}

            {tab === 'test' && (
                <div className="grid min-h-0 flex-1 gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                    <section className="flex min-h-[420px] flex-col rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-950">
                        <header className="mb-2 flex items-center gap-2">
                            <h3 className="text-sm font-semibold text-gray-900 dark:text-white">Payload de teste</h3>
                            {sample && (
                                <button type="button" onClick={() => setTestJson(JSON.stringify(sample, null, 2))} className="ml-auto text-xs font-medium text-indigo-600 hover:underline">
                                    Usar a amostra
                                </button>
                            )}
                        </header>
                        <textarea
                            value={testJson}
                            onChange={(event) => setTestJson(event.target.value)}
                            spellCheck={false}
                            placeholder='{"event_name": "order.paid", "id": "123", ...}'
                            className={`min-h-[320px] flex-1 rounded-xl border bg-gray-950 p-3 font-mono text-xs leading-relaxed text-gray-100 focus:ring-2 focus:ring-indigo-500/30 ${form.errors.payload_json ? 'border-rose-400' : 'border-gray-800'}`}
                        />
                        {form.errors.payload_json && <p className="mt-1 text-xs text-rose-600">{form.errors.payload_json}</p>}
                        <button
                            type="button"
                            onClick={runTest}
                            disabled={testing || !testJson.trim()}
                            className="mt-3 inline-flex items-center justify-center gap-2 rounded-lg bg-violet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-violet-500 disabled:opacity-50"
                        >
                            <Icon name={testing ? 'spinner' : 'flask'} className={testing ? 'animate-spin' : ''} />
                            {form.isDirty ? 'Salvar e simular' : 'Simular'}
                        </button>
                        <p className="mt-2 text-[11px] text-gray-500">A simulação mapeia e valida tudo, mas não grava nada nem dispara efeitos (estoque, NF-e, e-mails).</p>
                    </section>
                    <section className="min-h-[420px] overflow-y-auto">
                        {testResult ? (
                            <DryRunPreview result={testResult} onJumpToMapping={jumpToMapping} />
                        ) : (
                            <div className="flex h-full flex-col items-center justify-center rounded-2xl border border-dashed border-gray-200 px-6 text-center dark:border-gray-800">
                                <Icon name="flask" className="text-3xl text-violet-200 dark:text-violet-900" />
                                <p className="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">Veja antes de ativar</p>
                                <p className="mt-1 max-w-sm text-xs text-gray-500">Cole um JSON ou use a amostra capturada para ver quais ações rodariam, o que cada uma criaria ou atualizaria e os erros por campo.</p>
                            </div>
                        )}
                    </section>
                </div>
            )}

            {tab === 'events' && <DeliveryTimeline webhookId={webhook.id} deliveries={deliveries} delivery={delivery} />}
        </FormModalLayout>
    );
}

function Field({ label, hint = null, error = null, children, className = '' }) {
    return (
        <label className={`block ${className}`}>
            <span className="text-sm font-medium text-gray-700 dark:text-gray-200">{label}</span>
            <div className="mt-1">{children}</div>
            {error ? <p className="mt-1 text-xs text-rose-600">{error}</p> : hint ? <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{hint}</p> : null}
        </label>
    );
}

const inputClass = 'w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100';

function PathInput({ value, onChange, leaves, placeholder }) {
    const id = `paths-${placeholder}`;

    return (
        <>
            <input list={id} value={value} onChange={(event) => onChange(event.target.value)} placeholder={placeholder} className={`${inputClass} font-mono`} />
            <datalist id={id}>
                {leaves.map((leaf) => (
                    <option key={leaf.path} value={leaf.path} />
                ))}
            </datalist>
        </>
    );
}

function Card({ icon, title, subtitle = null, children, className = '' }) {
    return (
        <section className={`rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-950 ${className}`}>
            <header className="mb-4">
                <h3 className="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-white">
                    <Icon name={icon} className="text-indigo-500" />
                    {title}
                </h3>
                {subtitle && <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{subtitle}</p>}
            </header>
            {children}
        </section>
    );
}

function GeneralTab({ form, catalog, target, leaves, onTargetChange }) {
    return (
        <div className="grid w-full gap-5 pb-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <div className="flex min-w-0 flex-col gap-5">
                <Card icon="id-card" title="Identificação">
                    <div className="grid gap-4 md:grid-cols-2">
                        <Field label="Nome" error={form.errors.name}>
                            <input value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Sistema de origem" error={form.errors.source_system} hint="Webhooks do mesmo sistema compartilham o vínculo de IDs.">
                            <input value={form.data.source_system} onChange={(event) => form.setData('source_system', event.target.value)} className={inputClass} />
                        </Field>
                        <Field label="Descrição" className="md:col-span-2">
                            <textarea rows={2} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} placeholder="Para que serve esta integração" className={inputClass} />
                        </Field>
                    </div>
                </Card>

                <Card icon="crosshairs" title="Destino principal" subtitle="O que o evento cria ou atualiza. Para alimentar outras entidades conforme o evento, use a aba Ações e condições.">
                    <TargetPicker targets={catalog?.targets ?? []} value={form.data.target_key} onChange={onTargetChange} />
                    {form.errors.target_key && <p className="mt-1 text-xs text-rose-600">{form.errors.target_key}</p>}
                </Card>
            </div>

            <div className="flex min-w-0 flex-col gap-5">
                <Card icon="arrows-rotate" title="Quando o mesmo registro chegar de novo">
                    <div className="space-y-2">
                        {(catalog?.operationModes ?? []).map((mode) => (
                            <button
                                key={mode.value}
                                type="button"
                                onClick={() => form.setData('operation_mode', mode.value)}
                                className={`flex w-full items-start gap-3 rounded-xl border p-3 text-left transition ${form.data.operation_mode === mode.value ? 'border-indigo-400 bg-indigo-50 ring-2 ring-indigo-500/20 dark:bg-indigo-950/40' : 'border-gray-200 hover:border-indigo-200 dark:border-gray-700'}`}
                            >
                                <Icon name={form.data.operation_mode === mode.value ? 'circle-dot' : 'circle'} className={`mt-0.5 ${form.data.operation_mode === mode.value ? 'text-indigo-600' : 'text-gray-300'}`} />
                                <span>
                                    <span className="block text-sm font-semibold text-gray-900 dark:text-white">{mode.label}</span>
                                    <span className="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{mode.description}</span>
                                </span>
                            </button>
                        ))}
                    </div>
                    <div className="mt-4">
                        <Field label="Caminho do ID externo" error={form.errors.external_id_path} hint={`ID do registro no sistema de origem; é ele que faz o segundo evento atualizar ${target ? `o(a) ${target.label.toLowerCase()}` : 'o registro'} em vez de criar outro.`}>
                            <PathInput value={form.data.external_id_path} onChange={(value) => form.setData('external_id_path', value)} leaves={leaves} placeholder="$.id" />
                        </Field>
                    </div>
                </Card>

                <Card icon="sliders" title="Execução">
                    <div className="space-y-4">
                        <ToggleSwitch
                            checked={form.data.status === 'active'}
                            onChange={(checked) => form.setData('status', checked ? 'active' : 'paused')}
                            label="Webhook ativo"
                            description="Pausado, a URL responde 423 e nada é processado."
                        />
                        <Field label="Caminho do ID do evento" error={form.errors.event_id_path} hint="Evita processar o mesmo evento duas vezes. Vazio: usa o hash do corpo.">
                            <PathInput value={form.data.event_id_path} onChange={(value) => form.setData('event_id_path', value)} leaves={leaves} placeholder="$.event_id" />
                        </Field>
                        <Field label="Usuário executor" error={form.errors.acting_user_id} hint="As gravações usam as permissões deste usuário.">
                            <select value={form.data.acting_user_id ?? ''} onChange={(event) => form.setData('acting_user_id', event.target.value)} className={inputClass}>
                                <option value="">Quem criou o webhook</option>
                                {(catalog?.actingUsers ?? []).map((user) => (
                                    <option key={user.value} value={user.value}>{user.label}</option>
                                ))}
                            </select>
                        </Field>
                        <ToggleSwitch
                            checked={form.data.trigger_flows}
                            onChange={(checked) => form.setData('trigger_flows', checked)}
                            label="Disparar fluxos da Central de agentes"
                            description="Depois de processar, aciona fluxos com gatilho “Webhook de entrada processado/falhou”, com o payload e os registros gravados."
                        />
                    </div>
                </Card>
            </div>
        </div>
    );
}

function EndpointTab({ form, webhook, catalog, onRotate }) {
    return (
        <div className="grid w-full gap-5 pb-6 xl:grid-cols-2">
            <div className="space-y-5">
                <section className="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-950">
                    <h3 className="mb-3 flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-white">
                        <Icon name="link" className="text-indigo-500" />
                        URL de recebimento
                    </h3>
                    <CopyField value={webhook.receive_url} />
                    <p className="mt-2 text-xs text-gray-500">Envie <code className="font-mono">POST</code> com corpo JSON. Respostas: 202 aceito · 200 duplicado · 401 assinatura · 423 pausado.</p>
                    <div className="mt-4 flex flex-wrap items-center gap-3">
                        <div className="min-w-0 flex-1">
                            <p className="text-xs font-medium text-gray-600 dark:text-gray-300">Segredo HMAC</p>
                            <p className="font-mono text-sm text-gray-800 dark:text-gray-100">{webhook.secret_hint}</p>
                            {webhook.has_previous_secret && (
                                <p className="text-[11px] text-amber-700 dark:text-amber-300">
                                    Segredo anterior aceito até {new Date(webhook.previous_secret_expires_at).toLocaleString('pt-BR')}
                                </p>
                            )}
                        </div>
                        <button type="button" onClick={() => onRotate('secret')} className="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium text-gray-700 ring-1 ring-gray-200 hover:text-indigo-700 dark:text-gray-200 dark:ring-gray-700">
                            <Icon name="key" />
                            Gerar novo segredo
                        </button>
                        <button type="button" onClick={() => onRotate('token')} className="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50 dark:text-rose-300 dark:ring-rose-900">
                            <Icon name="arrows-rotate" />
                            Gerar nova URL
                        </button>
                    </div>
                </section>

                <section className="rounded-2xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-950">
                    <h3 className="mb-3 flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-white">
                        <Icon name="shield-halved" className="text-indigo-500" />
                        Assinatura
                    </h3>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Header da assinatura" error={form.errors.signature_header}>
                            <input value={form.data.signature_header} onChange={(event) => form.setData('signature_header', event.target.value)} className={`${inputClass} font-mono`} />
                        </Field>
                        <Field label="Prefixo" error={form.errors.signature_prefix} hint="Removido antes de comparar (ex.: sha256=).">
                            <input value={form.data.signature_prefix} onChange={(event) => form.setData('signature_prefix', event.target.value)} className={`${inputClass} font-mono`} />
                        </Field>
                        <Field label="Algoritmo">
                            <select value={form.data.signature_algorithm} onChange={(event) => form.setData('signature_algorithm', event.target.value)} className={inputClass}>
                                {(catalog?.signatureAlgorithms ?? []).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                            </select>
                        </Field>
                        <Field label="Codificação">
                            <select value={form.data.signature_encoding} onChange={(event) => form.setData('signature_encoding', event.target.value)} className={inputClass}>
                                {(catalog?.signatureEncodings ?? []).map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                            </select>
                        </Field>
                        <Field label="Header do timestamp (anti-replay)" error={form.errors.timestamp_header} hint="Se preenchido, assina “timestamp.corpo”.">
                            <input value={form.data.timestamp_header} onChange={(event) => form.setData('timestamp_header', event.target.value)} placeholder="X-Timestamp" className={`${inputClass} font-mono`} />
                        </Field>
                        <Field label="Tolerância (segundos)" error={form.errors.timestamp_tolerance_seconds}>
                            <input type="number" min={30} max={86400} value={form.data.timestamp_tolerance_seconds} onChange={(event) => form.setData('timestamp_tolerance_seconds', event.target.value)} disabled={!form.data.timestamp_header} className={inputClass} />
                        </Field>
                        <Field label="IPs autorizados" className="sm:col-span-2" error={Object.entries(form.errors).find(([key]) => key.startsWith('ip_allowlist'))?.[1]} hint="Um por linha (IP ou CIDR). Vazio aceita qualquer origem.">
                            <textarea rows={3} value={form.data.ip_allowlist} onChange={(event) => form.setData('ip_allowlist', event.target.value)} placeholder="203.0.113.10&#10;198.51.100.0/24" className={`${inputClass} font-mono`} />
                        </Field>
                    </div>
                </section>
            </div>

            <section>
                <h3 className="mb-2 text-sm font-semibold text-gray-900 dark:text-white">Como o sistema de origem assina</h3>
                <SignatureSnippets
                    url={webhook.receive_url}
                    header={form.data.signature_header || 'X-Signature'}
                    algorithm={form.data.signature_algorithm}
                    encoding={form.data.signature_encoding}
                    prefix={form.data.signature_prefix}
                    timestampHeader={form.data.timestamp_header}
                />
                <p className="mt-2 text-xs text-gray-500">A assinatura é o HMAC do corpo bruto, exatamente como enviado.</p>
            </section>
        </div>
    );
}
