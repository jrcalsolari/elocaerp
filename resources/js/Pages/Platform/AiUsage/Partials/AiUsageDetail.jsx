import { formatBrl, formatTokens, formatUsd } from '@/Pages/Platform/AiUsage/aiUsageFormat';
import { formatDateTime } from '@/utils/datetime';
import { useState } from 'react';

function Row({ label, children }) {
    return (
        <div className="flex justify-between gap-4 py-1 text-sm">
            <span className="text-gray-500 dark:text-gray-400">{label}</span>
            <span className="text-right font-medium tabular-nums text-gray-900 dark:text-gray-100">{children}</span>
        </div>
    );
}

function TextBlock({ title, text, defaultOpen = false }) {
    const [open, setOpen] = useState(defaultOpen);

    if (text == null || text === '') {
        return null;
    }

    const content = typeof text === 'string' ? text : JSON.stringify(text, null, 2);

    return (
        <div className="rounded-lg border border-gray-200 dark:border-gray-700">
            <button
                type="button"
                onClick={() => setOpen(!open)}
                className="flex w-full items-center justify-between px-3 py-2 text-left text-sm font-semibold"
            >
                <span>{title}</span>
                <span className="text-xs font-normal text-gray-500">
                    {formatTokens(content.length)} caracteres · {open ? 'ocultar' : 'mostrar'}
                </span>
            </button>
            {open ? (
                <pre className="max-h-96 overflow-auto whitespace-pre-wrap break-words border-t border-gray-200 bg-gray-50 p-3 text-xs dark:border-gray-700 dark:bg-gray-950">
                    {content}
                </pre>
            ) : null}
        </div>
    );
}

export default function AiUsageDetail({ event, loading, onClose, onOpenEvent }) {
    if (loading || !event) {
        return <div className="p-8 text-center text-sm text-gray-500">{loading ? 'Carregando chamada…' : 'Chamada não encontrada.'}</div>;
    }

    const payload = event.payload;

    return (
        <div className="max-h-[85vh] space-y-4 overflow-y-auto p-6">
            <div className="flex items-start justify-between gap-4">
                <div>
                    <h2 className="text-lg font-semibold">
                        {event.source_label} · {event.agent}
                    </h2>
                    <p className="text-sm text-gray-500">
                        {formatDateTime(event.created_at)} · {event.tenant_name} · {event.user_name}
                    </p>
                </div>
                <button type="button" onClick={onClose} className="text-sm text-gray-500 hover:text-gray-800 dark:hover:text-gray-200">
                    Fechar
                </button>
            </div>

            <div className="grid gap-4 md:grid-cols-2">
                <div className="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <h3 className="mb-1 text-sm font-semibold">Origem</h3>
                    <Row label="Funcionalidade">{event.source_label}</Row>
                    <Row label="Tela / assistente">{event.screen_key ?? '—'}</Row>
                    <Row label="Rota">{event.route_name ?? '—'}</Row>
                    <Row label="Duração">{formatTokens(event.duration_ms)} ms · {event.steps} passo(s)</Row>
                    {event.context
                        ? Object.entries(event.context).map(([key, value]) => (
                            <Row key={key} label={key}>{typeof value === 'object' ? JSON.stringify(value) : String(value)}</Row>
                        ))
                        : null}
                    {event.error_message ? <p className="mt-2 text-sm text-rose-600">{event.error_class}: {event.error_message}</p> : null}
                </div>
                <div className="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <h3 className="mb-1 text-sm font-semibold">Tokens e custo</h3>
                    <Row label="Modelo">{event.provider}/{event.model}{event.requested_model && event.requested_model !== event.model ? ` (pedido: ${event.requested_model})` : ''}</Row>
                    <Row label="Entrada sem cache">{formatTokens(event.input_tokens)}</Row>
                    <Row label="Entrada do cache">{formatTokens(event.cached_input_tokens)}</Row>
                    <Row label="Gravado em cache">{formatTokens(event.cache_write_input_tokens)}</Row>
                    <Row label="Saída (com raciocínio)">{formatTokens(event.output_tokens)}</Row>
                    <Row label="Raciocínio">{formatTokens(event.reasoning_tokens)}</Row>
                    {event.billable_units ? <Row label={`Unidades (${event.unit_type})`}>{event.billable_units}</Row> : null}
                    <Row label="Custo">{event.pricing_missing ? 'sem preço cadastrado' : formatUsd(event.cost_usd)}</Row>
                    <Row label="Cotação USD→BRL">{event.usd_brl_rate ?? '—'}{event.rate_fallback ? ' (reserva)' : ' (PTAX)'}</Row>
                    <Row label="Custo em reais">{formatBrl(event.cost_brl)}</Row>
                    {event.pricing ? (
                        <p className="mt-2 text-xs text-gray-500">
                            Preço aplicado: {event.pricing.model} — entrada US$ {event.pricing.input_per_mtok_usd}, cache US$ {event.pricing.cached_input_per_mtok_usd ?? event.pricing.input_per_mtok_usd},
                            saída US$ {event.pricing.output_per_mtok_usd} por 1M tokens{event.pricing.per_unit_usd ? `, US$ ${event.pricing.per_unit_usd}/unidade` : ''} (vigente desde {event.pricing.effective_from}).
                        </p>
                    ) : null}
                </div>
            </div>

            {(event.children ?? []).length > 0 ? (
                <div className="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <h3 className="mb-2 text-sm font-semibold">Subagentes desta chamada</h3>
                    <ul className="space-y-1 text-sm">
                        {event.children.map((child) => (
                            <li key={child.id}>
                                <button type="button" onClick={() => onOpenEvent(child.id)} className="text-indigo-600 hover:underline dark:text-indigo-400">
                                    {child.agent} · {child.model} · {formatTokens(child.total_tokens)} tokens · {formatUsd(child.cost_usd)}
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            ) : null}

            {payload?.purged_at ? (
                <p className="rounded-lg bg-gray-100 p-3 text-sm text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                    Os textos desta chamada foram apagados pela política de retenção em {formatDateTime(payload.purged_at)}.
                </p>
            ) : null}

            {payload && !payload.purged_at ? (
                <div className="space-y-2">
                    <TextBlock title="Entrada (mensagem do turno)" text={payload.input_text} defaultOpen />
                    <TextBlock title="Saída (resposta do modelo)" text={payload.output_text} defaultOpen />
                    <TextBlock title="Passos e ferramentas" text={payload.tool_calls} />
                    <TextBlock title="Histórico enviado" text={payload.history} />
                    <TextBlock title="Instruções de sistema" text={payload.instructions} />
                </div>
            ) : null}
            {!payload ? <p className="text-sm text-gray-500">Esta chamada não tem textos guardados.</p> : null}
        </div>
    );
}
