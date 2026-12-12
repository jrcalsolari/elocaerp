import FilterBuilder from '@/Components/Filters/FilterBuilder';
import FilterPanelWithPresets from '@/Components/Filters/FilterPanelWithPresets';
import Icon from '@/Components/Icon';
import ListMoreActionsMenu from '@/Components/ListMoreActionsMenu';
import ListPageToolbar from '@/Components/ListPageToolbar';
import { ICONS } from '@/config/icons';
import useToolbarFit from '@/hooks/useToolbarFit';
import { useCallback, useRef, useState } from 'react';

/**
 * Barra de ferramentas padrão das listagens.
 * Esquerda: busca (ícone no campo, Enter ou ao sair) + filtrar
 * Direita: Tabela/Kanban + Colunas + "Mais ações" + ação principal (ex.: Novo).
 *
 * Tudo que não é a ação principal vai para o menu "Mais ações" (prop moreActions, itens de dados), junto
 * com a exportação: a barra nunca vira uma fileira de botões.
 *
 * Em telas estreitas a barra se ajusta sozinha (useToolbarFit): primeiro os botões secundários viram só ícone,
 * depois busca e ações vão para linhas separadas e, no limite, até o botão principal fica só com ícone.
 */
export default function ListPageHeader({
    search = '',
    onSearchChange,
    onApply,
    searchPlaceholder = 'Buscar...',
    showSearch = true,
    tqlSchema = null,
    fieldLabels = {},
    tql = '',
    onTqlChange,
    columns = null,
    storageKey = null,
    exportHref = null,
    exportConfig = null,
    importConfig = null,
    exportFilters = {},
    onColumnsChange,
    actions = null,
    moreActions = null,
    bulkActions = null,
    leading = null,
    viewToggle = null,
    loading = false,
    hideColumnPicker = false,
    filterPresetKey = null,
    filterSnapshot = {},
    useFilterPresets = false,
}) {
    const hasFilters = showSearch || tqlSchema;
    const hasLeading = Boolean(leading);
    const hasColumnState = Boolean(columns?.length && storageKey);
    const hasMoreMenu = Boolean(moreActions?.some(Boolean) || exportHref || exportConfig?.route || importConfig || exportConfig?.import);
    const hasRight = hasColumnState || hasMoreMenu || actions || bulkActions || viewToggle;
    const [columnPreferences, setColumnPreferences] = useState(null);
    const [visibleColumnKeys, setVisibleColumnKeys] = useState([]);
    const handleColumnsChange = useCallback((keys) => {
        setVisibleColumnKeys(keys);
        onColumnsChange?.(keys);
    }, [onColumnsChange]);
    const submittedSearchRef = useRef(search);
    const rootRef = useRef(null);
    const actionsRef = useRef(null);

    useToolbarFit(rootRef, actionsRef);
    const searchAriaLabel = searchPlaceholder && searchPlaceholder !== 'Buscar...'
        ? searchPlaceholder
        : 'Buscar na listagem';

    const applyAll = (snapshot = null) => {
        submittedSearchRef.current = search;
        onApply?.(snapshot);
    };

    const commitSearch = () => {
        if (search === submittedSearchRef.current) {
            return;
        }

        applyAll();
    };

    return (
        <div ref={rootRef} className="list-header flex items-center justify-between gap-2" data-list-header data-fit="row">
            {hasFilters || hasLeading ? (
                <div className="list-header__filters flex flex-1 items-center gap-2" data-list-filters>
                    {leading}
                    {showSearch && (
                        <div className="relative w-full min-w-[12rem] max-w-md" data-tour="tour-search">
                            <input
                                type="search"
                                value={search}
                                onChange={(e) => onSearchChange?.(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        applyAll();
                                    }
                                }}
                                onBlur={(e) => {
                                    if (e.relatedTarget?.closest('[data-list-filters]')) {
                                        return;
                                    }

                                    commitSearch();
                                }}
                                placeholder={searchPlaceholder}
                                aria-label={searchAriaLabel}
                                disabled={loading}
                                className="w-full rounded-md border-gray-300 py-1.5 pr-9 text-sm shadow-sm [-webkit-appearance:none] dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 disabled:opacity-60 [&::-webkit-search-cancel-button]:hidden [&::-webkit-search-decoration]:hidden"
                            />
                            <button
                                type="button"
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={applyAll}
                                disabled={loading}
                                className="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-gray-400 transition hover:text-indigo-600 disabled:cursor-not-allowed dark:hover:text-indigo-400"
                                aria-label={loading ? 'Carregando' : 'Executar busca'}
                                title={loading ? 'Carregando' : 'Executar busca'}
                            >
                                {loading ? (
                                    <i className="fa-solid fa-spinner fa-spin text-indigo-500" aria-hidden />
                                ) : (
                                    <Icon name={ICONS.search} />
                                )}
                            </button>
                        </div>
                    )}
                    {tqlSchema && (
                        <div data-tour="tour-filters">
                            {useFilterPresets && filterPresetKey ? (
                                <FilterPanelWithPresets
                                    schema={tqlSchema}
                                    fieldLabels={fieldLabels}
                                    value={tql}
                                    onChange={onTqlChange}
                                    onApply={(snapshot) => {
                                        if (snapshot && typeof snapshot === 'object') {
                                            onTqlChange?.(snapshot.tql ?? tql);
                                        }
                                        applyAll(snapshot);
                                    }}
                                    presetKey={filterPresetKey}
                                    filterSnapshot={filterSnapshot}
                                />
                            ) : (
                                <FilterBuilder
                                    value={tql}
                                    schema={tqlSchema}
                                    fieldLabels={fieldLabels}
                                    onChange={onTqlChange}
                                    onApply={applyAll}
                                />
                            )}
                        </div>
                    )}
                </div>
            ) : (
                <div className="list-header__spacer flex-1" />
            )}

            {hasRight && (
                <div ref={actionsRef} className="list-header__actions flex shrink-0 items-center gap-2" data-list-actions>
                    {viewToggle}
                    {bulkActions ? <div data-tour="tour-bulk">{bulkActions}</div> : null}
                    {hasColumnState && (
                        <ListPageToolbar
                            storageKey={storageKey}
                            columns={columns}
                            showColumns={!hideColumnPicker}
                            onColumnsChange={handleColumnsChange}
                            onPreferencesChange={setColumnPreferences}
                        />
                    )}
                    {hasMoreMenu && (
                        <ListMoreActionsMenu
                            items={moreActions ?? []}
                            exportConfig={exportConfig}
                            importConfig={importConfig}
                            exportHref={exportHref}
                            exportFilters={exportFilters}
                            visibleColumnKeys={visibleColumnKeys}
                            tableColumns={columns ?? []}
                            columnOrder={columnPreferences?.order ?? null}
                        />
                    )}
                    {actions ? (
                        <div className="flex min-w-0 flex-wrap items-center justify-end gap-2" data-tour="tour-create">
                            {actions}
                        </div>
                    ) : null}
                </div>
            )}
        </div>
    );
}
