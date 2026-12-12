import RelatedRecordsPanel from '@/Components/RelatedRecords/RelatedRecordsPanel';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useEffect, useMemo, useRef } from 'react';

export default function RelatedRecordsTabSection({
    activeTab,
    relatedTabs = [],
    relatedTabProps = {},
    listReloadExtras = {},
    tabParam = 'tab',
    reloadOnly = ['modalProps', 'relatedModalProps'],
    relatedModalProps = null,
    showModalZIndex = 280,
}) {
    const tabMeta = useMemo(
        () => relatedTabs.find((tab) => tab.id === activeTab) ?? null,
        [activeTab, relatedTabs],
    );

    const items = relatedTabProps[`${activeTab}Items`];
    const filters = relatedTabProps[`${activeTab}Filters`] ?? {};
    const tqlSchema = relatedTabProps[`${activeTab}TqlSchema`] ?? [];
    const fieldLabels = relatedTabProps[`${activeTab}FieldLabels`] ?? {};
    const showType = relatedTabProps[`${activeTab}Show`];
    const profile = relatedTabProps[`${activeTab}Profile`];

    const onlyProps = useMemo(
        () => [
            ...reloadOnly,
            `${activeTab}Items`,
            `${activeTab}Filters`,
            `${activeTab}TqlSchema`,
            `${activeTab}FieldLabels`,
            `${activeTab}Show`,
            `${activeTab}Profile`,
        ],
        [activeTab, reloadOnly],
    );

    const requestKey = `${activeTab}|${JSON.stringify(listReloadExtras ?? {})}`;
    const requestedKeyRef = useRef(null);

    useEffect(() => {
        if (!tabMeta) {
            return;
        }

        if (items) {
            requestedKeyRef.current = requestKey;
            return;
        }

        if (requestedKeyRef.current === requestKey) {
            return;
        }

        requestedKeyRef.current = requestKey;

        reloadListData(
            {
                ...listReloadExtras,
                [tabParam]: activeTab,
                search: '',
                tql: '',
            },
            onlyProps,
        );
    }, [activeTab, items, listReloadExtras, onlyProps, requestKey, tabMeta, tabParam]);

    if (!tabMeta) {
        return null;
    }

    return (
        <RelatedRecordsPanel
            tabId={activeTab}
            title={tabMeta.label}
            icon={tabMeta.icon}
            items={items}
            filters={filters}
            tqlSchema={tqlSchema}
            fieldLabels={fieldLabels}
            profile={profile}
            showType={showType}
            listReloadExtras={listReloadExtras}
            tabParam={tabParam}
            reloadOnly={reloadOnly}
            relatedModalProps={relatedModalProps}
            storageKey={`related-${activeTab}`}
            showModalZIndex={showModalZIndex}
        />
    );
}
