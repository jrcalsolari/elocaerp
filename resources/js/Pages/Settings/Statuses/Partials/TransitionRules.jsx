import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import TextInput from '@/Components/TextInput';

/** Regras de uma transição: nome da ação, permissão, comentário, confirmação, campos e condição. */
export default function TransitionRules({ edge, onChange, fieldOptions = [], permissionOptions = [], error = null }) {
    const fields = edge.required_fields ?? [];

    return (
        <div className="mt-3 space-y-3 rounded-lg bg-gray-50 p-3 dark:bg-gray-800/60">
            <FormGrid>
                <FormField label="Nome da ação" span={6} hint="Texto do botão. Vazio = nome da situação de destino.">
                    <TextInput className="block w-full" maxLength={100} value={edge.label ?? ''} onChange={(event) => onChange({ label: event.target.value })} />
                </FormField>
                <FormField label="Permissão exigida" span={6}>
                    <Select className="block w-full" value={edge.required_permission ?? ''} onChange={(event) => onChange({ required_permission: event.target.value || null })}>
                        <option value="">Mesma permissão de alterar o registro</option>
                        {permissionOptions.map((option) => (
                            <option key={option.value} value={option.value}>{option.label}</option>
                        ))}
                    </Select>
                </FormField>
            </FormGrid>
            <div className="grid gap-3 sm:grid-cols-2">
                <ToggleSwitch label="Exigir comentário" description="O usuário explica o motivo ao executar." checked={Boolean(edge.requires_comment)} onChange={(checked) => onChange({ requires_comment: checked })} />
                <ToggleSwitch label="Pedir confirmação" description="Mostra um aviso antes de executar." checked={Boolean(edge.requires_confirmation)} onChange={(checked) => onChange({ requires_confirmation: checked })} />
            </div>
            {fieldOptions.length > 0 && (
                <FormField label="Campos obrigatórios" span={12} hint="Se estiverem vazios, o diálogo da transição pede o preenchimento.">
                    <div className="flex flex-wrap gap-1.5">
                        {fieldOptions.map((option) => {
                            const selected = fields.includes(option.value);

                            return (
                                <button
                                    key={option.value}
                                    type="button"
                                    aria-pressed={selected}
                                    onClick={() => onChange({ required_fields: selected ? fields.filter((item) => item !== option.value) : [...fields, option.value] })}
                                    className={`rounded-full border px-2.5 py-1 text-xs transition ${
                                        selected ? 'border-indigo-500 bg-indigo-600 text-white' : 'border-gray-300 text-gray-600 hover:border-indigo-300 dark:border-gray-600 dark:text-gray-300'
                                    }`}
                                >
                                    {option.label}
                                </button>
                            );
                        })}
                    </div>
                </FormField>
            )}
            <FormField label="Condição (TQL)" span={12} error={error} hint="Opcional. A ação só aparece quando o registro atende à condição, ex.: total > 10000.">
                <TextInput className="block w-full font-mono text-xs" maxLength={1000} value={edge.condition_tql ?? ''} onChange={(event) => onChange({ condition_tql: event.target.value })} />
            </FormField>
        </div>
    );
}
