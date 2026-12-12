import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowEmpty,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    themeFromStatus,
} from '@/Components/RecordShow';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { commercialDocumentTypeLabels } from '@/config/constants';
import { formatMoney } from '@/utils/money';
import { formatDate } from '@/utils/datetime';

export default function ContractShowPanel({ contract, template, generatedStub, templates }) {
    const { open: openPrintPreview } = usePrintPreview();
    const typeLabel = commercialDocumentTypeLabels[contract.type] ?? contract.type;
    const period = `${formatDate(contract.start_date)} — ${formatDate(contract.end_date)}`;

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(contract.status)}
                eyebrow="Contrato"
                eyebrowIcon="file-contract"
                title={contract.number || 'Contrato'}
                subtitle={contract.customer?.partner?.name ?? contract.customer?.name ?? null}
                badge={contract.status ? <StatusBadge entityType="rental" value={contract.status} size="lg" /> : null}
                amount={contract.total != null ? formatMoney(contract.total) : null}
                amountLabel="Total"
                amountHint={period}
                facts={[
                    { label: 'Tipo', icon: 'tag', value: typeLabel ?? '—' },
                    { label: 'Início', icon: 'calendar', value: formatDate(contract.start_date) },
                    { label: 'Fim', icon: 'calendar-check', value: formatDate(contract.end_date) },
                    { label: 'Modelo', icon: 'scroll', value: template?.name ?? 'Nenhum' },
                ]}
                actions={[
                    {
                        key: 'print',
                        label: 'Imprimir contrato',
                        icon: 'print',
                        variant: 'primary',
                        onClick: () => openPrintPreview(absoluteRoute('fiscal.contracts.print', contract.id), 'Contrato'),
                    },
                ]}
            />

            <ShowLayout
                aside={(
                    <ShowSection title="Dados do contrato" icon="file-lines">
                        <ShowFieldGrid columns={1}>
                            <ShowDetailField label="Tipo" icon="tag" value={typeLabel} />
                            <ShowDetailField
                                label="Situação"
                                icon="flag"
                                value={contract.status ? <StatusBadge entityType="rental" value={contract.status} /> : null}
                            />
                            <ShowDetailField label="Vigência" icon="calendar" value={period} />
                        </ShowFieldGrid>
                    </ShowSection>
                )}
            >
                <ShowSection
                    title="Cláusulas do modelo"
                    icon="scroll"
                    description={templates?.length > 0 ? `${templates.length} modelo(s) disponível(is)` : null}
                >
                    {template ? (
                        <div className="space-y-3">
                            <p className="text-sm text-gray-600 dark:text-gray-400">
                                Modelo: <strong className="text-gray-900 dark:text-gray-100">{template.name}</strong>
                            </p>
                            <pre className="max-h-[28rem] overflow-auto whitespace-pre-wrap rounded-xl border border-gray-100 bg-gray-50 p-4 font-sans text-sm leading-relaxed text-gray-800 dark:border-gray-800 dark:bg-gray-800/50 dark:text-gray-200">
                                {generatedStub}
                            </pre>
                        </div>
                    ) : (
                        <ShowEmpty
                            icon="scroll"
                            title="Nenhum modelo de contrato ativo"
                            description="Cadastre em Modelos de contrato para gerar as cláusulas."
                        />
                    )}
                </ShowSection>
            </ShowLayout>
        </div>
    );
}
