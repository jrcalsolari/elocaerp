import SecondaryButton from '@/Components/SecondaryButton';
import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import Checkbox from '@/Components/Checkbox';
import { ICONS } from '@/config/icons';

export const FIELD_QUESTION_TYPES = [
    { value: 'text', label: 'Texto curto' },
    { value: 'textarea', label: 'Texto longo' },
    { value: 'number', label: 'Número' },
    { value: 'money', label: 'Monetário' },
    { value: 'date', label: 'Data' },
    { value: 'datetime', label: 'Data e hora' },
    { value: 'time', label: 'Hora' },
    { value: 'cpf_cnpj', label: 'CPF / CNPJ' },
    { value: 'select', label: 'Lista (escolha única)' },
    { value: 'boolean', label: 'Sim / Não' },
    { value: 'photo', label: 'Foto' },
    { value: 'signature', label: 'Assinatura' },
];

function slugifyFieldKey(value) {
    const base = value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 80);

    return base || `campo_${Date.now()}`;
}

function newEmptyField() {
    return {
        clientId: crypto.randomUUID(),
        key: '',
        label: '',
        type: 'text',
        required: false,
        keyLocked: false,
    };
}

/** @param {Array<{ key?: string, label?: string, type?: string, required?: boolean }>|null|undefined} schema */
export function schemaToEditorFields(schema) {
    const items = Array.isArray(schema) && schema.length > 0 ? schema : [{ key: 'notes', type: 'text', label: 'Observações', required: false }];

    return items.map((field, index) => ({
        clientId: `field-${index}-${field.key ?? index}`,
        key: field.key ?? '',
        label: field.label ?? '',
        type: field.type ?? 'text',
        required: Boolean(field.required),
        keyLocked: Boolean(field.key),
        options: Array.isArray(field.options) ? field.options : [],
    }));
}

/** @param {ReturnType<typeof schemaToEditorFields>} fields */
export function editorFieldsToSchema(fields) {
    const usedKeys = new Set();

    return fields.map((field) => {
        let key = field.keyLocked && field.key ? field.key : slugifyFieldKey(field.label || field.key || 'campo');
        let suffix = 2;
        while (usedKeys.has(key)) {
            key = `${slugifyFieldKey(field.label || 'campo')}_${suffix}`;
            suffix += 1;
        }
        usedKeys.add(key);

        const row = {
            key,
            label: field.label.trim(),
            type: field.type,
            required: field.required,
        };
        if (field.type === 'select' && field.options?.length) {
            row.options = field.options;
        }

        return row;
    });
}

export default function FormTemplateSchemaEditor({ fields, onChange, error }) {
    const updateField = (clientId, patch) => {
        onChange(fields.map((row) => (row.clientId === clientId ? { ...row, ...patch } : row)));
    };

    const removeField = (clientId) => {
        onChange(fields.filter((row) => row.clientId !== clientId));
    };

    const addField = () => {
        onChange([...fields, newEmptyField()]);
    };

    const moveField = (index, direction) => {
        const next = [...fields];
        const target = index + direction;
        if (target < 0 || target >= next.length) {
            return;
        }
        [next[index], next[target]] = [next[target], next[index]];
        onChange(next);
    };

    return (
        <div className="space-y-3">
            <div className="flex items-center justify-between gap-2">
                <p className="text-sm text-gray-600 dark:text-gray-400">
                    Defina as perguntas que o técnico preenche no app durante a visita.
                </p>
                <SecondaryButton type="button" icon={ICONS.create} onClick={addField}>
                    Pergunta
                </SecondaryButton>
            </div>

            {error ? <p className="text-sm text-red-600 dark:text-red-400">{error}</p> : null}

            {fields.length === 0 ? (
                <p className="rounded-md border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500 dark:border-gray-600">
                    Nenhuma pergunta. Clique em &quot;Pergunta&quot; para começar.
                </p>
            ) : (
                <ul className="space-y-3">
                    {fields.map((field, index) => (
                        <li
                            key={field.clientId}
                            className="rounded-lg border border-gray-200 bg-gray-50/80 p-3 dark:border-gray-700 dark:bg-gray-900/40"
                        >
                            <div className="mb-2 flex items-center justify-between gap-2">
                                <span className="text-xs font-medium uppercase tracking-wide text-gray-500">
                                    Pergunta {index + 1}
                                </span>
                                <div className="flex items-center gap-1">
                                    <SecondaryButton
                                        type="button"
                                        icon="arrow-up"
                                        className="!px-2"
                                        disabled={index === 0}
                                        onClick={() => moveField(index, -1)}
                                        aria-label="Mover para cima"
                                    />
                                    <SecondaryButton
                                        type="button"
                                        icon="arrow-down"
                                        className="!px-2"
                                        disabled={index === fields.length - 1}
                                        onClick={() => moveField(index, 1)}
                                        aria-label="Mover para baixo"
                                    />
                                    <SecondaryButton
                                        type="button"
                                        icon={ICONS.trash}
                                        className="!px-2"
                                        onClick={() => removeField(field.clientId)}
                                        aria-label="Remover pergunta"
                                    />
                                </div>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-12">
                                <FormField label="Enunciado" htmlFor={`label-${field.clientId}`} span={12} className="sm:col-span-7">
                                    <TextInput
                                        id={`label-${field.clientId}`}
                                        className="block w-full"
                                        value={field.label}
                                        onChange={(e) => updateField(field.clientId, { label: e.target.value })}
                                        placeholder="Ex.: Equipamento instalado corretamente?"
                                        required
                                    />
                                </FormField>
                                <FormField label="Tipo de resposta" htmlFor={`type-${field.clientId}`} span={12} className="sm:col-span-5">
                                    <Select
                                        id={`type-${field.clientId}`}
                                        value={field.type}
                                        onChange={(e) => updateField(field.clientId, { type: e.target.value })}
                                    >
                                        {FIELD_QUESTION_TYPES.map((opt) => (
                                            <option key={opt.value} value={opt.value}>{opt.label}</option>
                                        ))}
                                    </Select>
                                </FormField>
                                {field.type === 'select' ? (
                                    <FormField label="Opções (uma por linha)" htmlFor={`opts-${field.clientId}`} span={12}>
                                        <textarea
                                            id={`opts-${field.clientId}`}
                                            className="block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900"
                                            rows={3}
                                            value={(field.options ?? []).join('\n')}
                                            onChange={(e) =>
                                                updateField(field.clientId, {
                                                    options: e.target.value
                                                        .split('\n')
                                                        .map((line) => line.trim())
                                                        .filter(Boolean),
                                                })
                                            }
                                        />
                                    </FormField>
                                ) : null}
                                <div className="sm:col-span-12">
                                    <label className="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                        <Checkbox
                                            checked={field.required}
                                            onChange={(e) => updateField(field.clientId, { required: e.target.checked })}
                                        />
                                        Obrigatória
                                    </label>
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
