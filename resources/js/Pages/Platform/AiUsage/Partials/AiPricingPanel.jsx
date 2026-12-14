import InputError from '@/Components/InputError';
import { useForm } from '@inertiajs/react';

const EMPTY = {
    provider: 'openai',
    model: '',
    operation: 'text',
    min_context_tokens: '',
    input_per_mtok_usd: '',
    cached_input_per_mtok_usd: '',
    cache_write_per_mtok_usd: '',
    output_per_mtok_usd: '',
    per_unit_usd: '',
    unit_type: '',
    effective_from: new Date().toISOString().slice(0, 10),
    source_url: '',
};

function Field({ label, name, form, type = 'text', placeholder, step }) {
    return (
        <label className="text-xs font-medium text-gray-600 dark:text-gray-300">
            {label}
            <input
                type={type}
                step={step}
                value={form.data[name]}
                placeholder={placeholder}
                onChange={(event) => form.setData(name, event.target.value)}
                className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
            />
            <InputError message={form.errors[name]} className="mt-1" />
        </label>
    );
}

export default function AiPricingPanel({ pricings = [], operations = [] }) {
    const form = useForm(EMPTY);

    const submit = (event) => {
        event.preventDefault();
        form.post(route('platform.ai-usage.pricings.store'), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <div className="space-y-4">
            <p className="text-sm text-gray-600 dark:text-gray-400">
                Preços em US$ por 1 milhão de tokens (tier Standard). Um preço novo encerra a vigência do anterior do mesmo modelo; o custo já
                gravado nas chamadas passadas não muda. Modelo terminado em <code>*</code> vale como prefixo (ex.: <code>gpt-5.4-mini*</code>).
            </p>

            <div className="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
                <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                    <thead className="bg-gray-50 text-xs text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <tr>
                            <th className="px-3 py-2 text-left">Provedor / modelo</th>
                            <th className="px-3 py-2 text-left">Operação</th>
                            <th className="px-3 py-2 text-right">Contexto ≥</th>
                            <th className="px-3 py-2 text-right">Entrada</th>
                            <th className="px-3 py-2 text-right">Cache</th>
                            <th className="px-3 py-2 text-right">Escrita cache</th>
                            <th className="px-3 py-2 text-right">Saída</th>
                            <th className="px-3 py-2 text-right">Por unidade</th>
                            <th className="px-3 py-2 text-left">Vigência</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                        {pricings.map((pricing) => (
                            <tr key={pricing.id} className={pricing.effective_to ? 'text-gray-400' : ''}>
                                <td className="px-3 py-1.5">
                                    {pricing.source_url ? (
                                        <a href={pricing.source_url} target="_blank" rel="noreferrer" className="hover:underline">
                                            {pricing.provider}/{pricing.model}
                                        </a>
                                    ) : (
                                        `${pricing.provider}/${pricing.model}`
                                    )}
                                </td>
                                <td className="px-3 py-1.5">{pricing.operation_label}</td>
                                <td className="px-3 py-1.5 text-right tabular-nums">{pricing.min_context_tokens ? pricing.min_context_tokens.toLocaleString('pt-BR') : '—'}</td>
                                <td className="px-3 py-1.5 text-right tabular-nums">{pricing.input_per_mtok_usd}</td>
                                <td className="px-3 py-1.5 text-right tabular-nums">{pricing.cached_input_per_mtok_usd ?? '—'}</td>
                                <td className="px-3 py-1.5 text-right tabular-nums">{pricing.cache_write_per_mtok_usd ?? '—'}</td>
                                <td className="px-3 py-1.5 text-right tabular-nums">{pricing.output_per_mtok_usd}</td>
                                <td className="px-3 py-1.5 text-right tabular-nums">{pricing.per_unit_usd ? `${pricing.per_unit_usd} / ${pricing.unit_type}` : '—'}</td>
                                <td className="px-3 py-1.5 whitespace-nowrap">
                                    {pricing.effective_from} → {pricing.effective_to ?? 'vigente'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <form onSubmit={submit} className="space-y-3 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <h3 className="text-sm font-semibold">Cadastrar preço</h3>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Field label="Provedor" name="provider" form={form} />
                    <Field label="Modelo" name="model" form={form} placeholder="gpt-5.4-mini*" />
                    <label className="text-xs font-medium text-gray-600 dark:text-gray-300">
                        Operação
                        <select
                            value={form.data.operation}
                            onChange={(event) => form.setData('operation', event.target.value)}
                            className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                        >
                            {operations.map((operation) => (
                                <option key={operation.value} value={operation.value}>
                                    {operation.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.operation} className="mt-1" />
                    </label>
                    <Field label="Vigente desde" name="effective_from" form={form} type="date" />
                    <Field label="Entrada (US$/1M)" name="input_per_mtok_usd" form={form} type="number" step="any" />
                    <Field label="Entrada do cache (US$/1M)" name="cached_input_per_mtok_usd" form={form} type="number" step="any" />
                    <Field label="Saída (US$/1M)" name="output_per_mtok_usd" form={form} type="number" step="any" />
                    <Field label="Contexto mínimo (tokens)" name="min_context_tokens" form={form} type="number" placeholder="0 = padrão" />
                </div>
                <details className="text-sm">
                    <summary className="cursor-pointer text-gray-600 dark:text-gray-300">Mais opções</summary>
                    <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <Field label="Escrita em cache (US$/1M)" name="cache_write_per_mtok_usd" form={form} type="number" step="any" />
                        <Field label="Por unidade (US$)" name="per_unit_usd" form={form} type="number" step="any" />
                        <Field label="Unidade" name="unit_type" form={form} placeholder="characters" />
                        <Field label="Fonte (URL oficial)" name="source_url" form={form} type="url" />
                    </div>
                </details>
                <button type="submit" disabled={form.processing} className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white disabled:opacity-50">
                    Salvar preço
                </button>
            </form>
        </div>
    );
}
