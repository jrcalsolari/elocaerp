import Icon from '@/Components/Icon';
import { useState } from 'react';

const TOOL_ICONS = {
    ViewFileTool: 'file-lines',
    ListPageFilesTool: 'folder-open',
    SearchFilesTool: 'magnifying-glass',
    LineReplaceTool: 'pen',
    WriteFileTool: 'file-circle-plus',
    DeleteFileTool: 'trash',
    CheckPageTool: 'circle-check',
    ListComponentsTool: 'cubes',
    GetComponentDocsTool: 'book',
    GetBuilderGuideTool: 'book-open',
    ManageExtTableTool: 'database',
    ReadPreviewErrorsTool: 'bug',
    ProposePlanTool: 'list-check',
    InvestigateDataTool: 'chart-simple',
    SearchApiCatalogTool: 'plug',
    InspectApiEndpointTool: 'plug',
    SampleApiEndpointTool: 'plug',
};

/**
 * Linha do tempo do que o agente fez (ao vivo durante a geração; recolhida depois).
 */
export default function AgentSteps({ steps = [], live = false }) {
    const [open, setOpen] = useState(false);

    if (!steps.length) {
        return null;
    }

    const visible = live ? steps.slice(-6) : steps;

    if (!live && !open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="mt-2 inline-flex items-center gap-1 text-[11px] text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
            >
                <Icon name="list-ul" />
                {steps.length} passo(s) executado(s)
            </button>
        );
    }

    return (
        <ol className="mt-2 space-y-1 border-l border-gray-200 pl-3 dark:border-gray-700">
            {visible.map((step, index) => {
                const isCurrent = live && index === visible.length - 1;

                return (
                    <li key={`${step.label}-${index}`} className={`flex items-center gap-2 text-[11px] ${isCurrent ? 'text-indigo-700 dark:text-indigo-300' : 'text-gray-500 dark:text-gray-400'}`}>
                        <Icon name={isCurrent ? 'spinner' : (TOOL_ICONS[step.tool] ?? 'check')} className={isCurrent ? 'fa-spin' : ''} />
                        <span className="truncate">{step.label}</span>
                    </li>
                );
            })}
            {!live && (
                <li>
                    <button type="button" onClick={() => setOpen(false)} className="text-[11px] text-gray-400 hover:text-gray-600">
                        recolher
                    </button>
                </li>
            )}
        </ol>
    );
}
