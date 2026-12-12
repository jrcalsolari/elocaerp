import AppShell from '@/Layouts/AppShell';
import { Head, useForm } from '@inertiajs/react';

export default function Import() {
    const form = useForm({ file: null });

    return (
        <AppShell header="Importar PMOC / plano">
            <Head title="Importar PMOC" />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(route('field.pmoc.import.store'), { forceFormData: true });
                }}
                className="mx-auto max-w-lg space-y-4 p-4"
            >
                <div className="space-y-2 text-sm text-gray-600 dark:text-gray-300">
                    <p>A primeira linha é o cabeçalho e não entra na importação. As colunas, nesta ordem:</p>
                    <ol className="list-decimal space-y-1 pl-5">
                        <li>Nome do plano</li>
                        <li>Identificador do cliente, se houver</li>
                        <li>Identificador do tipo de atividade, se houver</li>
                        <li>Intervalo em dias</li>
                        <li>Próxima execução, no formato AAAA-MM-DD</li>
                    </ol>
                </div>
                <label htmlFor="pmoc-file" className="block text-sm font-medium text-gray-800 dark:text-gray-100">
                    Arquivo CSV
                </label>
                <input id="pmoc-file" type="file" accept=".csv,text/csv" onChange={(e) => form.setData('file', e.target.files[0])} />
                {form.errors.file && <p className="text-sm text-red-600">{form.errors.file}</p>}
                <button type="submit" className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white" disabled={form.processing}>Importar</button>
            </form>
        </AppShell>
    );
}
