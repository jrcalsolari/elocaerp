import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { router } from '@inertiajs/react';

export default function FieldDispatchToolbar({
    filters = {},
    technicians = [],
    reloadOnly = ['visits'],
    mode = 'range',
    onLoadingChange,
}) {
    const apply = (patch) => {
        onLoadingChange?.(true);
        const payload = { ...filters, ...patch };
        if (mode === 'calendar') {
            delete payload.date_from;
            delete payload.date_to;
        }

        router.get(window.location.pathname, payload, {
            preserveState: true,
            preserveScroll: true,
            only: reloadOnly,
            onFinish: () => onLoadingChange?.(false),
        });
    };

    return (
        <div className="flex flex-wrap items-end gap-4 rounded-xl border border-gray-200/80 bg-white/80 px-4 py-3 shadow-sm dark:border-gray-700/80 dark:bg-gray-900/40">
            {mode === 'range' && (
                <>
                    <FormField label="De" htmlFor="dispatch-date-from" className="min-w-[10rem]">
                        <TextInput
                            id="dispatch-date-from"
                            type="date"
                            className="block w-full"
                            value={filters.date_from ?? ''}
                            onChange={(e) => apply({ date_from: e.target.value || undefined, page: undefined })}
                        />
                    </FormField>
                    <FormField label="Até" htmlFor="dispatch-date-to" className="min-w-[10rem]">
                        <TextInput
                            id="dispatch-date-to"
                            type="date"
                            className="block w-full"
                            value={filters.date_to ?? ''}
                            onChange={(e) => apply({ date_to: e.target.value || undefined, page: undefined })}
                        />
                    </FormField>
                </>
            )}
            <FormField label="Colaborador" htmlFor="dispatch-technician" className="min-w-[14rem]">
                <Select
                    id="dispatch-technician"
                    value={filters.technician_id ?? ''}
                    onChange={(e) => apply({ technician_id: e.target.value || undefined, page: undefined })}
                >
                    <option value="">Todos</option>
                    {technicians.map((tech) => (
                        <option key={tech.id} value={tech.id}>{tech.name}</option>
                    ))}
                </Select>
            </FormField>
        </div>
    );
}
