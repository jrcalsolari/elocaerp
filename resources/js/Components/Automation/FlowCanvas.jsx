import Icon from '@/Components/Icon';
import { resolveFlowNode } from '@/config/automationLabels';

const accentRing = {
    amber: 'ring-amber-200/80 dark:ring-amber-800',
    sky: 'ring-sky-200/80 dark:ring-sky-800',
    indigo: 'ring-indigo-200/80 dark:ring-indigo-800',
    violet: 'ring-violet-200/80 dark:ring-violet-800',
    emerald: 'ring-emerald-200/80 dark:ring-emerald-800',
};

const accentIcon = {
    amber: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-200',
    sky: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-200',
    indigo: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200',
    violet: 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-200',
    emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200',
};

export default function FlowCanvas({ flowGraph, agent, automation, title = 'Fluxo' }) {
    const nodes = flowGraph?.nodes ?? [];
    const context = { agent, automation };

    return (
        <div className="relative flex min-h-[480px] flex-col overflow-hidden rounded-3xl border border-gray-200/80 bg-white shadow-lg shadow-indigo-100/30 dark:border-gray-700 dark:bg-gray-900 dark:shadow-none">
            <div
                className="pointer-events-none absolute inset-0 opacity-[0.55] dark:opacity-30"
                style={{
                    backgroundImage: 'radial-gradient(circle at 1px 1px, rgb(148 163 184 / 0.38) 1px, transparent 0)',
                    backgroundSize: '22px 22px',
                }}
                aria-hidden
            />
            <header className="relative border-b border-gray-200/70 bg-white/90 px-5 py-4 backdrop-blur-sm dark:border-gray-700 dark:bg-gray-900/90">
                <FlowHeader title={title} automation={automation} nodeCount={nodes.length} />
            </header>
            <div className="relative flex flex-1 flex-col items-center px-6 py-8">
                {nodes.length === 0 ? (
                    <FlowEmpty />
                ) : (
                    <div className="flex w-full max-w-lg flex-col items-stretch">
                        {nodes.map((node, index) => (
                            <div key={node.id} className="flex flex-col items-stretch">
                                <FlowNode node={node} context={context} />
                                {index < nodes.length - 1 && <FlowArrow />}
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}

function FlowHeader({ title, automation, nodeCount }) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 className="text-base font-semibold text-gray-900 dark:text-white">{title}</h3>
                <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    {nodeCount} {nodeCount === 1 ? 'bloco' : 'blocos'}
                </p>
            </div>
            {automation && (
                <span
                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ${
                        automation.enabled
                            ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-200 dark:ring-emerald-800'
                            : 'bg-gray-100 text-gray-600 ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700'
                    }`}
                >
                    <span
                        className={`h-1.5 w-1.5 rounded-full ${automation.enabled ? 'bg-emerald-500' : 'bg-gray-400'}`}
                    />
                    {automation.enabled ? 'Fluxo ligado' : 'Fluxo desligado'}
                </span>
            )}
        </div>
    );
}

function FlowEmpty() {
    return (
        <div className="m-auto flex max-w-md flex-col items-center text-center">
            <Icon name="diagram-project" className="h-10 w-10 text-gray-300 dark:text-gray-600" />
            <p className="mt-3 text-sm font-medium text-gray-700 dark:text-gray-200">Sem blocos ainda</p>
            <p className="mt-1 max-w-sm text-center text-xs text-gray-500 dark:text-gray-400">
                Ao criar um agente, o fluxo Quando → Se → Agente aparece aqui automaticamente.
            </p>
        </div>
    );
}

function FlowNode({ node, context }) {
    const resolved = resolveFlowNode(node, context);

    return (
        <article
            className={`flex gap-4 rounded-2xl bg-white/95 p-4 shadow-md ring-1 backdrop-blur-sm dark:bg-gray-900/95 ${accentRing[resolved.accent]}`}
        >
            <span
                className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ${accentIcon[resolved.accent]}`}
            >
                <Icon name={resolved.icon} className="h-5 w-5" />
            </span>
            <FlowNodeText resolved={resolved} nodeType={node.type} />
        </article>
    );
}

function FlowNodeText({ resolved, nodeType }) {
    return (
        <div className="min-w-0 flex-1 text-left">
            <p className="text-xs font-medium text-gray-500 dark:text-gray-400">{resolved.label}</p>
            <p className="mt-0.5 text-sm font-semibold text-gray-900 dark:text-white">{resolved.title}</p>
            {resolved.subtitle && (
                <p className="mt-1 text-sm leading-snug text-gray-600 dark:text-gray-300">{resolved.subtitle}</p>
            )}
            {nodeType === 'agent' && (
                <p className="mt-2 text-xs text-gray-400 dark:text-gray-500">
                    Conexões externas podem ser encadeadas depois deste passo.
                </p>
            )}
        </div>
    );
}

function FlowArrow() {
    return (
        <div className="flex justify-center py-1" aria-hidden>
            <svg width="28" height="36" viewBox="0 0 28 36" className="text-indigo-300 dark:text-indigo-600">
                <path
                    d="M14 0 C14 12 14 14 14 22 M14 22 L8 16 M14 22 L20 16"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                    strokeLinecap="round"
                />
            </svg>
        </div>
    );
}
