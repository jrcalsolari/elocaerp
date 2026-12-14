import Icon from '@/Components/Icon';
import { useEffect, useMemo, useRef, useState } from 'react';

/** Ícones (Font Awesome solid) sugeridos para situações, com termos de busca em pt-BR. */
export const STATUS_ICONS = [
    ['circle', 'círculo padrão'],
    ['circle-dot', 'aberto ponto'],
    ['pen', 'rascunho editando digitação'],
    ['hourglass-half', 'aguardando pendente espera'],
    ['clock', 'prazo tempo aguardando'],
    ['pause', 'pausado parado'],
    ['play', 'em andamento iniciado'],
    ['spinner', 'processando andamento'],
    ['gears', 'produção processando'],
    ['screwdriver-wrench', 'manutenção serviço técnico'],
    ['user-clock', 'aguardando cliente'],
    ['user-check', 'aprovado cliente'],
    ['user-shield', 'crédito análise'],
    ['magnifying-glass', 'análise revisão'],
    ['clipboard-check', 'conferido checklist vistoria'],
    ['clipboard-list', 'lista separação'],
    ['box', 'separação estoque pacote'],
    ['boxes-stacked', 'estoque reservado'],
    ['dolly', 'separando carga'],
    ['truck', 'enviado transporte entrega'],
    ['truck-fast', 'em rota expedido'],
    ['location-dot', 'no local visita'],
    ['house-circle-check', 'entregue instalado'],
    ['rotate-left', 'devolução retorno'],
    ['arrows-rotate', 'renovação recorrente'],
    ['file-invoice-dollar', 'faturado fatura nota'],
    ['file-signature', 'contrato assinado'],
    ['receipt', 'recibo pago'],
    ['money-bill-wave', 'pagamento financeiro'],
    ['hand-holding-dollar', 'cobrança recebimento'],
    ['credit-card', 'cartão pagamento'],
    ['sack-dollar', 'quitado recebido'],
    ['scale-balanced', 'negociação jurídico'],
    ['handshake', 'negociação acordo fechado'],
    ['comments', 'conversa atendimento'],
    ['headset', 'suporte chamado atendimento'],
    ['envelope', 'enviado e-mail proposta'],
    ['paper-plane', 'enviado proposta'],
    ['thumbs-up', 'aprovado aceito'],
    ['thumbs-down', 'recusado reprovado'],
    ['check', 'concluído ok'],
    ['check-double', 'finalizado confirmado'],
    ['circle-check', 'concluído aprovado'],
    ['flag-checkered', 'finalizado encerrado'],
    ['lock', 'bloqueado fechado'],
    ['lock-open', 'liberado desbloqueado'],
    ['ban', 'cancelado bloqueado'],
    ['xmark', 'cancelado recusado'],
    ['circle-xmark', 'cancelado erro'],
    ['triangle-exclamation', 'atenção problema'],
    ['circle-exclamation', 'pendência alerta'],
    ['bug', 'erro defeito'],
    ['fire', 'urgente prioridade'],
    ['bolt', 'rápido urgente'],
    ['star', 'destaque favorito'],
    ['flag', 'marcado sinalizado'],
    ['bookmark', 'salvo reservado'],
    ['calendar-check', 'agendado confirmado'],
    ['calendar-days', 'agendado data'],
    ['archive', 'arquivado'],
    ['trash', 'descartado'],
    ['eye', 'em revisão visualizado'],
    ['eye-slash', 'oculto'],
    ['inbox', 'recebido entrada novo'],
    ['plus', 'novo'],
];

export default function IconPicker({ value, onChange, color = null, suggestions = [] }) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const containerRef = useRef(null);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const close = (event) => {
            if (containerRef.current && !containerRef.current.contains(event.target)) {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', close);

        return () => document.removeEventListener('mousedown', close);
    }, [open]);

    const icons = useMemo(() => {
        const term = query.trim().toLowerCase();
        const list = term === ''
            ? STATUS_ICONS
            : STATUS_ICONS.filter(([name, keywords]) => name.includes(term) || keywords.includes(term));

        const suggested = suggestions.filter((name) => list.some(([icon]) => icon === name));

        return [...suggested, ...list.map(([name]) => name).filter((name) => !suggested.includes(name))];
    }, [query, suggestions]);

    const select = (name) => {
        onChange?.(name);
        setOpen(false);
        setQuery('');
    };

    return (
        <div ref={containerRef} className="relative">
            <div className="flex items-center gap-2">
                <button
                    type="button"
                    onClick={() => setOpen((current) => !current)}
                    aria-haspopup="dialog"
                    aria-expanded={open}
                    className="inline-flex h-11 flex-1 items-center gap-3 rounded-lg border border-gray-300 bg-white px-3 text-left text-sm text-gray-700 shadow-sm transition hover:border-indigo-300 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200"
                >
                    <span
                        className="flex h-7 w-7 items-center justify-center rounded-md bg-gray-100 dark:bg-gray-800"
                        style={color ? { color } : undefined}
                    >
                        <Icon name={value || 'circle'} />
                    </span>
                    <span className="flex-1 truncate">{value ? value.replaceAll('-', ' ') : 'Sem ícone'}</span>
                    <Icon name="chevron-down" className="text-xs text-gray-400" />
                </button>
                {value && (
                    <button
                        type="button"
                        onClick={() => onChange?.(null)}
                        className="h-11 rounded-lg px-2 text-xs text-gray-500 hover:text-red-600"
                        title="Remover ícone"
                        aria-label="Remover ícone"
                    >
                        <Icon name="xmark" />
                    </button>
                )}
            </div>

            {open && (
                <div role="dialog" aria-label="Escolher ícone" className="absolute left-0 right-0 z-30 mt-2 rounded-xl border border-gray-200 bg-white p-3 shadow-xl dark:border-gray-700 dark:bg-gray-900">
                    <input
                        autoFocus
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key === 'Escape') {
                                setOpen(false);
                            }
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                if (icons[0]) {
                                    select(icons[0]);
                                }
                            }
                        }}
                        placeholder="Buscar ícone (ex.: pago, entrega, bloqueado)"
                        className="mb-3 block w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                    />
                    <div className="grid max-h-56 grid-cols-8 gap-1.5 overflow-y-auto sm:grid-cols-10">
                        {icons.map((name) => (
                            <button
                                key={name}
                                type="button"
                                title={name.replaceAll('-', ' ')}
                                aria-label={name.replaceAll('-', ' ')}
                                aria-pressed={value === name}
                                onClick={() => select(name)}
                                className={`flex h-9 items-center justify-center rounded-lg text-sm transition ${
                                    value === name
                                        ? 'bg-indigo-600 text-white'
                                        : 'text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 dark:text-gray-300 dark:hover:bg-indigo-950/50'
                                }`}
                            >
                                <Icon name={name} />
                            </button>
                        ))}
                        {icons.length === 0 && (
                            <p className="col-span-full py-4 text-center text-xs text-gray-500">Nenhum ícone encontrado.</p>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
