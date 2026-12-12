import FormActions from '@/Components/Form/FormActions';
import FormAlert from '@/Components/Form/FormAlert';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import { codedOptionLabel } from '@/config/formClasses';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export default function InterstateRateForm({
    brazilianStates = [],
    record = null,
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        origin_state: '',
        dest_state: '',
        rate_percent: '',
        active: true,
    });

    useEffect(() => {
        form.setData({
            origin_state: record?.origin_state ?? '',
            dest_state: record?.dest_state ?? '',
            rate_percent: record?.rate_percent ?? '',
            active: record?.active ?? true,
        });
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();

        if (isEdit) {
            form.put(route('fiscal.interstate-rates.update', record.id), {
                preserveScroll: true,
                onSuccess: () => onSuccess?.(),
            });
            return;
        }

        form.post(route('fiscal.interstate-rates.store'), {
            preserveScroll: true,
            onSuccess: () => onSuccess?.(),
        });
    };

    return (
        <form id="interstate-rate-form" onSubmit={submit} className="space-y-5">
            <FormAlert tone="info">
                Origem é a UF da filial emitente; destino é a UF do destinatário. O motor fiscal usa este par no DIFAL/ICMS interestadual.
            </FormAlert>
            <FormGrid>
                <FormField label="UF origem" required span={6} error={getFieldError(form.errors, 'origin_state')}>
                    <Select
                        value={form.data.origin_state ?? ''}
                        onChange={(e) => form.setData('origin_state', e.target.value)}
                        className="block w-full"
                        allowEmpty
                        required
                        hasError={Boolean(getFieldError(form.errors, 'origin_state'))}
                    >
                        {brazilianStates.map((state) => (
                            <option key={state.code} value={state.code}>
                                {codedOptionLabel(state.code, state.label)}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="UF destino" required span={6} error={getFieldError(form.errors, 'dest_state')}>
                    <Select
                        value={form.data.dest_state ?? ''}
                        onChange={(e) => form.setData('dest_state', e.target.value)}
                        className="block w-full"
                        allowEmpty
                        required
                        hasError={Boolean(getFieldError(form.errors, 'dest_state'))}
                    >
                        {brazilianStates.map((state) => (
                            <option key={`dest-${state.code}`} value={state.code}>
                                {codedOptionLabel(state.code, state.label)}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Alíquota (%)" required span={6} error={getFieldError(form.errors, 'rate_percent')}>
                    <TextInput
                        type="number"
                        step="0.01"
                        min="0"
                        max="100"
                        className="block w-full"
                        value={form.data.rate_percent}
                        onChange={(e) => form.setData('rate_percent', e.target.value)}
                        hasError={Boolean(getFieldError(form.errors, 'rate_percent'))}
                    />
                </FormField>
            </FormGrid>
            <ToggleGroup title="Situação" description="Pares inativos não entram no cálculo do DIFAL.">
                <ToggleOption
                    label="Ativo"
                    description="Disponível para o motor fiscal."
                    checked={form.data.active}
                    onChange={(checked) => form.setData('active', checked)}
                />
            </ToggleGroup>
            <FormActions formId="interstate-rate-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
