import Icon from '@/Components/Icon';
import { openCommercialDocument, commercialDocumentLinkLabel } from '@/utils/commercialDocumentLink';
import { commercialOriginLabel } from '@/utils/financialTitleDisplay';

export default function FinancialTitleRelatedLinks({
    commercialDocument,
    relatedDocuments = [],
    onOpenCommercialDocument,
    className = '',
}) {
    const links = relatedDocuments.length > 0
        ? relatedDocuments
        : commercialDocument
            ? [{
                id: commercialDocument.id,
                number: commercialDocument.number,
                type: commercialDocument.type,
                label: null,
            }]
            : [];

    if (links.length === 0) {
        return <span className="text-gray-400">Manual</span>;
    }

    const openDocument = (document) => {
        if (onOpenCommercialDocument) {
            onOpenCommercialDocument(document);
            return;
        }

        openCommercialDocument(document);
    };

    return (
        <div className={`flex flex-col gap-1 ${className}`.trim()}>
            {links.map((document) => (
                <button
                    key={`${document.type}-${document.id}`}
                    type="button"
                    title={document.label ?? 'Abrir documento relacionado'}
                    className="inline-flex items-center gap-1.5 text-left text-indigo-600 hover:text-indigo-800 dark:text-indigo-400"
                    onClick={() => openDocument(document)}
                >
                    <Icon name="arrow-up-right-from-square" className="size-3.5 shrink-0 opacity-70" />
                    {document.label ?? commercialOriginLabel(document) ?? commercialDocumentLinkLabel(document) ?? document.number ?? 'Documento'}
                </button>
            ))}
        </div>
    );
}
