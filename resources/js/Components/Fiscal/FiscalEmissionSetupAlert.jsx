import FormAlert from '@/Components/Form/FormAlert';
import PrimaryButton from '@/Components/PrimaryButton';
import { resolveTabMeta } from '@/config/routeTabs';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { filterFiscalSetupGaps, formatFiscalSetupDocumentTypes } from '@/utils/fiscalEmissionSetup';
import { usePage } from '@inertiajs/react';

/**
 * `readiness` (opcional): pendências da filial do documento (QA2-COM-056); sem ele, vale a filial principal.
 *
 * @param {{ documentType?: string | null, className?: string, title?: string, readiness?: object | null }} props
 */
export default function FiscalEmissionSetupAlert({ documentType = null, className = '', title, readiness: documentReadiness }) {
    const pageReadiness = usePage().props.fiscalEmissionReadiness;
    const readiness = documentReadiness !== undefined ? documentReadiness : pageReadiness;
    const { openTab } = useWorkspaceTabs();
    const gaps = filterFiscalSetupGaps(readiness, documentType);

    if (!gaps.length) {
        return null;
    }

    const canConfigure = readiness?.can_configure !== false;

    const openConfiguration = (actionRoute) => {
        const routeName = actionRoute || 'settings.company-modules.index';
        const meta = resolveTabMeta(routeName);

        openTab({
            route: routeName,
            title: meta.title,
            icon: meta.icon,
        });
    };

    const heading = title ?? 'Antes de transmitir à SEFAZ';

    return (
        <FormAlert tone="warning" className={className}>
            <p className="font-semibold">{heading}</p>
            <ul className="mt-2 space-y-3">
                {gaps.map((gap) => (
                    <li key={gap.code}>
                        <p>{gap.message}</p>
                        {gap.document_types?.length > 0 && (
                            <p className="mt-0.5 text-xs opacity-90">
                                Necessário para: {formatFiscalSetupDocumentTypes(gap.document_types)}
                            </p>
                        )}
                        {canConfigure && gap.action_route && (
                            <PrimaryButton
                                type="button"
                                className="mt-2 !py-1.5 !text-xs"
                                onClick={() => openConfiguration(gap.action_route)}
                            >
                                {gap.action_label ?? 'Configurar'}
                            </PrimaryButton>
                        )}
                    </li>
                ))}
            </ul>
            {!canConfigure && (
                <p className="mt-2 text-xs opacity-90">Peça ao administrador da empresa para concluir essa configuração.</p>
            )}
        </FormAlert>
    );
}
