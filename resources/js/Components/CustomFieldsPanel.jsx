import FormField from '@/Components/Form/FormField';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormGrid from '@/Components/Form/FormGrid';
import TextInput from '@/Components/TextInput';
import { textareaClasses } from '@/config/formClasses';

const SPAN_BY_TYPE = {
    number: 3,
    currency: 3,
    date: 4,
    boolean: null,
    textarea: 12,
    text: 6,
};

export default function CustomFieldsPanel({ definitions = [], values = {}, onChange, errors = {} }) {
    if (!definitions.length) {
        return (
            <p className="text-sm text-gray-500">
                Nenhum campo extra configurado. Configure em Configurações → Campos extras.
            </p>
        );
    }

    const setValue = (key, value) => {
        onChange({ ...values, [key]: value });
    };

    return (
        <FormGrid>
            {definitions.map((field) => {
                const fieldKey = `custom_fields.${field.key}`;
                const error = errors[fieldKey] || errors[`custom_fields.${field.key}`];
                const span = SPAN_BY_TYPE[field.type] ?? 6;

                if (field.type === 'boolean') {
                    return (
                        <div key={field.id} className="col-span-12 sm:col-span-6 lg:col-span-4">
                            <ToggleSwitch
                                label={field.label}
                                checked={Boolean(values[field.key])}
                                onChange={(checked) => setValue(field.key, checked)}
                            />
                        </div>
                    );
                }

                if (field.type === 'textarea') {
                    return (
                        <FormField key={field.id} label={field.label} htmlFor={fieldKey} span={12} error={error}>
                            <textarea
                                id={fieldKey}
                                rows={3}
                                value={values[field.key] ?? ''}
                                onChange={(e) => setValue(field.key, e.target.value)}
                                className={textareaClasses}
                            />
                        </FormField>
                    );
                }

                const inputType = field.type === 'number' || field.type === 'currency' ? 'number' : field.type === 'date' ? 'date' : 'text';

                return (
                    <FormField key={field.id} label={field.label} htmlFor={fieldKey} span={span} error={error}>
                        <TextInput
                            id={fieldKey}
                            type={inputType}
                            step={field.type === 'currency' ? '0.01' : undefined}
                            className="block w-full"
                            value={values[field.key] ?? ''}
                            onChange={(e) => setValue(field.key, e.target.value)}
                        />
                    </FormField>
                );
            })}
        </FormGrid>
    );
}
