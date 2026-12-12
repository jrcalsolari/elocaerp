import Icon from '@/Components/Icon';
import SecondaryButton from '@/Components/SecondaryButton';
import ToolbarDropdown from '@/Components/ToolbarDropdown';
import { ICONS } from '@/config/icons';
import { resolveTabMeta } from '@/config/routeTabs';
import { useOptionalWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';

/**
 * Item de um menu de ações (listagens e telas de detalhe).
 *
 * @typedef {object} ActionMenuItem
 * @property {string} key
 * @property {string} label
 * @property {string} [icon]
 * @property {string} [iconClass]
 * @property {string} [section] Agrupa itens sob um título (ex.: "Ir para", "Documentos").
 * @property {string} [route] Nome da rota: abre como aba do workspace.
 * @property {Function} [onClick]
 * @property {boolean} [disabled]
 * @property {string} [hint] Dica mostrada quando o item está desabilitado.
 * @property {boolean} [danger] Ação destrutiva: vai para o fim do menu, em vermelho.
 */

function itemClassName(disabled, danger) {
    if (disabled) {
        return 'flex w-full cursor-not-allowed items-center gap-2.5 px-3 py-2 text-left text-sm text-gray-400 dark:text-gray-500';
    }

    const tone = danger
        ? 'text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40'
        : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800';

    return `flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm ${tone}`;
}

/**
 * Agrupa os itens por seção, na ordem em que aparecem; ações destrutivas sem seção ficam por último.
 *
 * @param {ActionMenuItem[]} items
 * @returns {{ title: string, items: ActionMenuItem[] }[]}
 */
export function groupActionSections(items) {
    const sections = [];
    const dangerItems = [];

    (items ?? []).filter(Boolean).forEach((item) => {
        if (item.danger && !item.section) {
            dangerItems.push(item);

            return;
        }

        const title = item.section ?? '';
        let section = sections.find((entry) => entry.title === title);

        if (!section) {
            section = { title, items: [] };
            sections.push(section);
        }

        section.items.push(item);
    });

    if (dangerItems.length) {
        sections.push({ title: '', items: dangerItems });
    }

    return sections;
}

/**
 * Um botão com a lista de ações agrupadas em seções. Itens com `route` abrem como aba do workspace.
 */
export default function ActionMenu({
    items = [],
    label = 'Mais ações',
    icon = ICONS.more,
    align = 'right',
    triggerClassName = '!px-3 !py-1.5',
    triggerProps = {},
}) {
    const workspace = useOptionalWorkspaceTabs();
    const sections = groupActionSections(items);

    if (sections.length === 0) {
        return null;
    }

    const run = (item, close) => {
        if (item.disabled) {
            return;
        }

        close();

        if (item.route) {
            const meta = resolveTabMeta(item.route);

            if (workspace) {
                workspace.openTab({ route: item.route, title: meta?.title ?? item.label, icon: meta?.icon ?? item.icon });
            } else {
                window.location.assign(route(item.route));
            }

            return;
        }

        item.onClick?.();
    };

    return (
        <ToolbarDropdown
            align={align}
            trigger={(
                <SecondaryButton
                    type="button"
                    icon={icon}
                    className={triggerClassName}
                    aria-haspopup="menu"
                    {...triggerProps}
                >
                    {label}
                </SecondaryButton>
            )}
            menuClassName="max-h-[70vh] min-w-[15rem] overflow-y-auto"
        >
            {(close) => (
                <div role="menu" aria-label={label}>
                    {sections.map((section, index) => (
                        <div
                            key={section.title || `section-${index}`}
                            role="group"
                            aria-label={section.title || undefined}
                            className={index > 0 ? 'mt-1 border-t border-gray-100 pt-1 dark:border-gray-800' : undefined}
                        >
                            {section.title ? (
                                <p className="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">
                                    {section.title}
                                </p>
                            ) : null}
                            {section.items.map((item) => (
                                /* O span leva a dica: botão desabilitado não dispara hover em todos os navegadores. */
                                <span key={item.key} title={item.disabled ? item.hint : undefined} className="block w-full">
                                    <button
                                        type="button"
                                        role="menuitem"
                                        disabled={item.disabled}
                                        className={itemClassName(item.disabled, item.danger)}
                                        onClick={() => run(item, close)}
                                    >
                                        {item.icon ? (
                                            <Icon
                                                name={item.icon}
                                                className={`w-4 shrink-0 text-center ${item.danger && !item.disabled ? '' : (item.iconClass ?? 'text-gray-400')}`}
                                            />
                                        ) : null}
                                        <span className="min-w-0 flex-1 truncate">{item.label}</span>
                                        {item.route ? <Icon name="chevron-right" className="shrink-0 text-[10px] text-gray-300 dark:text-gray-600" /> : null}
                                    </button>
                                </span>
                            ))}
                        </div>
                    ))}
                </div>
            )}
        </ToolbarDropdown>
    );
}
