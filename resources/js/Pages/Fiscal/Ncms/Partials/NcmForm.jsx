import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { useNcmLookup } from '@/hooks/useNcmLookup';
import { relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { formatNcmCode, normalizeNcmCode } from '@/utils/ncm';
import { useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

const toDateInput = (value) => (value ? String(value).slice(0, 10) : '');

export default function NcmForm({ record = null, relationKey = 'ncm', onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);
    const { lookup, loading, lookupError } = useNcmLookup();
    const lastLookupCode = useRef('');

    const form = useForm({
        code: '',
        description: '',
        start_date: '',
        end_date: '',
        act_type: '',
        act_number: '',
        act_year: '',
    });

    useEffect(() => {
        form.setData({
            code: record?.code ?? '',
            description: record?.description ?? '',
            start_date: toDateInput(record?.start_date),
            end_date: toDateInput(record?.end_date),
            act_type: record?.act_type ?? '',
            act_number: record?.act_number ?? '',
            act_year: record?.act_year ?? '',
        });
        form.clearErrors();
        lastLookupCode.current = record?.code ?? '';
    }, [record?.id]);

    const applyRemoteData = (remote) => {
        if (!remote) {
            return;
        }

        form.setData((current) => ({
            ...current,
            code: remote.code ?? current.code,
            description: remote.description ?? current.description,
            start_date: toDateInput(remote.start_date) || current.start_date,
            end_date: toDateInput(remote.end_date) || current.end_date,
            act_type: remote.act_type ?? current.act_type,
            act_number: remote.act_number ?? current.act_number,
            act_year: remote.act_year ?? current.act_year,
        }));
    };

    const handleCodeBlur = async () => {
        const normalized = normalizeNcmCode(form.data.code);

        if (normalized === '' || normalized === lastLookupCode.current) {
            return;
        }

        lastLookupCode.current = normalized;
        form.setData('code', normalized);

        const remote = await lookup(normalized);
        applyRemoteData(remote);
    };

    const submit = (e) => {
        e.preventDefault();

        form.transform((data) => ({
            ...data,
            code: normalizeNcmCode(data.code),
            _relation_entity: relationKey,
            _relation_modal: Boolean(relationKey),
        }));

        if (isEdit) {
            form.put(route('fiscal.ncms.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('fiscal.ncms.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    return (
        <form id="ncm-form" onSubmit={submit} className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField label="Código NCM" required error={getFieldError(form.errors, 'code')}>
                    <div className="relative">
                        <TextInput
                            className={`block w-full${loading ? ' pr-8' : ''}`}
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value)}
                            onBlur={handleCodeBlur}
                            placeholder="33051000"
                            maxLength={10}
                            hasError={Boolean(getFieldError(form.errors, 'code'))}
                            aria-busy={loading}
                        />
                        {loading && (
                            <span className="pointer-events-none absolute inset-y-0 right-2 flex items-center text-indigo-600" aria-hidden>
                                <i className="fa-solid fa-spinner fa-spin" />
                            </span>
                        )}
                    </div>
                    {lookupError && !loading && <p className="mt-1 text-xs text-amber-600">{lookupError}</p>}
                    {form.data.code && normalizeNcmCode(form.data.code) !== '' && (
                        <p className="mt-1 text-xs text-gray-500">{formatNcmCode(form.data.code)}</p>
                    )}
                </FormField>
                <FormField label="Início vigência" error={getFieldError(form.errors, 'start_date')}>
                    <TextInput
                        type="date"
                        className="block w-full"
                        value={form.data.start_date ?? ''}
                        onChange={(e) => form.setData('start_date', e.target.value)}
                    />
                </FormField>
                <FormField label="Fim vigência" error={getFieldError(form.errors, 'end_date')} span={2}>
                    <TextInput
                        type="date"
                        className="block w-full"
                        value={form.data.end_date ?? ''}
                        onChange={(e) => form.setData('end_date', e.target.value)}
                    />
                </FormField>
            </div>
            <FormField label="Descrição" required error={getFieldError(form.errors, 'description')}>
                <TextInput
                    className="block w-full"
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'description'))}
                />
            </FormField>
            <div className="grid gap-4 sm:grid-cols-3">
                <FormField label="Tipo ato" error={getFieldError(form.errors, 'act_type')}>
                    <TextInput className="block w-full" value={form.data.act_type} onChange={(e) => form.setData('act_type', e.target.value)} />
                </FormField>
                <FormField label="Número ato" error={getFieldError(form.errors, 'act_number')}>
                    <TextInput className="block w-full" value={form.data.act_number} onChange={(e) => form.setData('act_number', e.target.value)} />
                </FormField>
                <FormField label="Ano ato" error={getFieldError(form.errors, 'act_year')}>
                    <TextInput className="block w-full" value={form.data.act_year} onChange={(e) => form.setData('act_year', e.target.value)} />
                </FormField>
            </div>
            <FormActions formId="ncm-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
