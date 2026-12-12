import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { formatDateTime } from '@/utils/datetime';
import { Head, useForm } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels'];

export default function PublicLinks({ items, filters, tqlSchema, fieldLabels }) {
    const form = useForm({ purpose: 'tracking', commercial_document_id: '' });
    const rows = items?.data ?? [];

    const purposeLabels = {
        tracking: 'Tracking O.S.',
        service_request: 'Solicitação de serviço',
        signature: 'Assinatura',
        quotation: 'Orçamento',
    };

    const columns = useMemo(() => [
        { key: 'purpose', label: 'Finalidade', sortable: true, render: (row) => purposeLabels[row.purpose] ?? row.purpose },
        {
            key: 'token',
            label: 'Token',
            defaultVisible: false,
            render: (row) => row.token ?? '—',
        },
        {
            key: 'url',
            label: 'URL',
            render: (row) => (
                <a href={row.url} className="break-all text-indigo-600 hover:underline" target="_blank" rel="noreferrer">{row.url}</a>
            ),
        },
        { key: 'expires_at', label: 'Expira em', sortable: true, render: (row) => formatDateTime(row.expires_at) },
        {
            key: 'created_at',
            label: 'Gerado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
    ], []);

    return (
        <>
            <Head title="Links públicos" />
            <ModuleListPage
                title="Links públicos (portal / tracking)"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-public-links-v2"
                topContent={(
                    <form onSubmit={(e) => { e.preventDefault(); form.post(route('field.settings.public-links.store')); }} className="mx-4 mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <FormField label="Finalidade" htmlFor="purpose">
                            <Select id="purpose" value={form.data.purpose} onChange={(e) => form.setData('purpose', e.target.value)}>
                                <option value="tracking">Tracking O.S.</option>
                                <option value="service_request">Solicitação de serviço</option>
                                <option value="signature">Assinatura</option>
                                <option value="quotation">Orçamento</option>
                            </Select>
                        </FormField>
                        <FormField label="UUID da O.S. (opcional)" htmlFor="commercial_document_id">
                            <TextInput id="commercial_document_id" className="min-w-[280px]" value={form.data.commercial_document_id} onChange={(e) => form.setData('commercial_document_id', e.target.value)} />
                        </FormField>
                        <button type="submit" className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white" disabled={form.processing}>Gerar link</button>
                        {form.errors.commercial_document_id && (
                            <p className="w-full text-sm text-red-600">{form.errors.commercial_document_id}</p>
                        )}
                    </form>
                )}
            />
            <SpecListAssistant
                route="field.settings.public-links"
                entityType="field_public_link"
                title="Assistente de links públicos"
                subtitle="Links do portal de campo por finalidade e validade"
                suggestions={['Quais links públicos já venceram?', 'Quantos links de acompanhamento de O.S. existem?', 'Links que vencem esta semana']}
                emptyHint="Pergunte sobre finalidade e validade dos links; criar e revogar é feito na tela."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
            />
        </>
    );
}
