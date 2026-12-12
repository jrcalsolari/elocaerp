import InputLabel from '@/Components/InputLabel';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import axios from 'axios';
import { formatMoney } from '@/utils/money';
import { useState } from 'react';

export default function SimulatorForm({
    taxGroups = [],
    operationNatures = [],
    branches = [],
    products = [],
    brazilianStates = [],
    defaultTaxGroupId = '',
    scenarios = [],
}) {
    const [form, setForm] = useState({
        base_amount: '1000',
        tax_group_id: defaultTaxGroupId || '',
        branch_id: '',
        operation_nature_id: '',
        destination_state: 'SP',
        ind_final: false,
        ind_ie_dest: '9',
        is_goods_sale: false,
        product_id: '',
        scenario: '',
        is_shipment: false,
        lines: null,
    });
    const [result, setResult] = useState(null);
    const [loading, setLoading] = useState(false);

    const runSimulation = async (e) => {
        e.preventDefault();
        setLoading(true);
        try {
            const payload = {
                base_amount: form.base_amount,
                tax_group_id: form.tax_group_id || null,
                branch_id: form.branch_id || null,
                operation_nature_id: form.operation_nature_id || null,
                destination_state: form.destination_state,
                product_id: form.product_id || null,
                scenario: form.scenario || null,
                is_shipment: form.is_shipment,
                ind_final: form.ind_final,
                ind_ie_dest: Number(form.ind_ie_dest),
                lines: form.is_goods_sale
                    ? [{ type: 'goods', amount: Number(form.base_amount) }]
                    : form.lines,
            };
            const { data } = await axios.post(route('fiscal.simulator.run'), payload);
            setResult(data);
        } finally {
            setLoading(false);
        }
    };

    const money = (value) => formatMoney(value ?? 0);
    const formatRate = (value) => {
        const number = Number(value ?? 0);

        if (Number.isNaN(number)) {
            return '0,00';
        }

        return number.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    return (
        <>
            {scenarios.length > 0 && (
                <div className="mb-4 flex flex-wrap gap-2">
                    {scenarios.map((scenario) => (
                        <button
                            key={scenario.id}
                            type="button"
                            className={`rounded-full border px-3 py-1 text-xs ${form.scenario === scenario.id ? 'border-indigo-500 bg-indigo-50 text-indigo-700 dark:border-indigo-400 dark:bg-indigo-950 dark:text-indigo-200' : 'border-gray-300 dark:border-gray-600'}`}
                            onClick={() => setForm({
                                ...form,
                                scenario: scenario.id,
                                base_amount: String(scenario.payload?.base_amount ?? form.base_amount),
                                destination_state: scenario.payload?.destination_state ?? form.destination_state,
                                is_shipment: Boolean(scenario.payload?.is_shipment),
                                lines: scenario.payload?.lines ?? null,
                            })}
                        >
                            {scenario.label}
                        </button>
                    ))}
                </div>
            )}
            <form onSubmit={runSimulation} className="mb-6 grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel value="Valor base (R$)" />
                    <TextInput
                        type="number"
                        step="0.01"
                        className="mt-1 block w-full"
                        value={form.base_amount}
                        onChange={(e) => setForm({ ...form, base_amount: e.target.value })}
                        required
                    />
                </div>
                <div>
                    <InputLabel value="UF destino" />
                    <select
                        value={form.destination_state}
                        onChange={(e) => setForm({ ...form, destination_state: e.target.value })}
                        className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                    >
                        {brazilianStates.map((state) => (
                            <option key={state.code} value={state.code}>{state.label}</option>
                        ))}
                    </select>
                </div>
                <div>
                    <InputLabel value="Grupo tributário" />
                    <select
                        value={form.tax_group_id}
                        onChange={(e) => setForm({ ...form, tax_group_id: e.target.value })}
                        className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                    >
                        <option value="">Automático</option>
                        {taxGroups.map((group) => (
                            <option key={group.id} value={group.id}>{group.name}</option>
                        ))}
                    </select>
                </div>
                <div>
                    <InputLabel value="Filial emitente" />
                    <select
                        value={form.branch_id}
                        onChange={(e) => setForm({ ...form, branch_id: e.target.value })}
                        className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                    >
                        <option value="">Filial principal</option>
                        {branches.map((branch) => (
                            <option key={branch.id} value={branch.id}>{branch.name}</option>
                        ))}
                    </select>
                </div>
                <div>
                    <InputLabel value="Natureza de operação" />
                    <select
                        value={form.operation_nature_id}
                        onChange={(e) => setForm({ ...form, operation_nature_id: e.target.value })}
                        className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                    >
                        <option value="">Nenhum(a)</option>
                        {operationNatures.map((nature) => (
                            <option key={nature.id} value={nature.id}>{nature.name}</option>
                        ))}
                    </select>
                </div>
                <div className="sm:col-span-2">
                    <InputLabel value="Produto (opcional)" />
                    <select
                        value={form.product_id}
                        onChange={(e) => setForm({ ...form, product_id: e.target.value })}
                        className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                    >
                        <option value="">Nenhum(a)</option>
                        {products.map((product) => (
                            <option key={product.id} value={product.id}>{product.name}</option>
                        ))}
                    </select>
                </div>
                <div className="sm:col-span-2">
                    <ToggleGroup>
                        <ToggleOption
                            label="Consumidor final"
                            description="Aplica DIFAL quando cabível"
                            checked={Boolean(form.ind_final)}
                            onChange={(checked) => setForm({ ...form, ind_final: checked })}
                        />
                        <ToggleOption
                            label="Venda de mercadoria"
                            description="Operação de bens (goods)"
                            checked={Boolean(form.is_goods_sale)}
                            onChange={(checked) => setForm({ ...form, is_goods_sale: checked })}
                        />
                    </ToggleGroup>
                </div>
                <div>
                    <InputLabel value="indIEDest" />
                    <select value={form.ind_ie_dest} onChange={(e) => setForm({ ...form, ind_ie_dest: e.target.value })} className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800">
                        <option value="1">1 - Contribuinte ICMS</option>
                        <option value="2">2 - Isento</option>
                        <option value="9">9 - Não contribuinte</option>
                    </select>
                </div>
                <div className="sm:col-span-2">
                    <PrimaryButton disabled={loading}>{loading ? 'Calculando…' : 'Simular'}</PrimaryButton>
                </div>
            </form>

            {result && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <h2 className="text-sm font-semibold uppercase text-gray-500">Legado (ICMS/IPI/PIS/COFINS)</h2>
                        <dl className="mt-3 space-y-2 text-sm">
                            <div className="flex justify-between"><dt>ICMS ({formatRate(result.legacy.icms.rate)}%)</dt><dd>{money(result.legacy.icms.amount)}</dd></div>
                            <div className="flex justify-between"><dt>IPI ({formatRate(result.legacy.ipi.rate)}%)</dt><dd>{money(result.legacy.ipi.amount)}</dd></div>
                            <div className="flex justify-between"><dt>PIS ({formatRate(result.legacy.pis.rate)}%)</dt><dd>{money(result.legacy.pis.amount)}</dd></div>
                            <div className="flex justify-between"><dt>COFINS ({formatRate(result.legacy.cofins.rate)}%)</dt><dd>{money(result.legacy.cofins.amount)}</dd></div>
                            <div className="flex justify-between border-t pt-2 font-semibold"><dt>Total legado</dt><dd>{money(result.legacy.total)}</dd></div>
                        </dl>
                    </div>
                    <div className="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <h2 className="text-sm font-semibold uppercase text-gray-500">Reforma (IBS/CBS)</h2>
                        <dl className="mt-3 space-y-2 text-sm">
                            <div className="flex justify-between"><dt>CBS ({formatRate(result.reform.cbs.rate)}%)</dt><dd>{money(result.reform.cbs.amount)}</dd></div>
                            <div className="flex justify-between"><dt>IBS Estadual ({formatRate(result.reform.ibs_state.rate)}%)</dt><dd>{money(result.reform.ibs_state.amount)}</dd></div>
                            <div className="flex justify-between"><dt>IBS Municipal ({formatRate(result.reform.ibs_municipal.rate)}%)</dt><dd>{money(result.reform.ibs_municipal.amount)}</dd></div>
                            <div className="flex justify-between border-t pt-2 font-semibold"><dt>Total reforma</dt><dd>{money(result.reform.total)}</dd></div>
                        </dl>
                        <p className="mt-3 text-xs text-gray-500">{result.informative_note}</p>
                        {result.reform?.skip_das && (
                            <p className="mt-2 text-xs text-amber-700 dark:text-amber-300">SN 2026: IBS/CBS não entram no DAS (LC 214 art. 348 III c).</p>
                        )}
                    </div>
                    <div className="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900 lg:col-span-2">
                        <h2 className="text-sm font-semibold uppercase text-gray-500">Retenções e classificação</h2>
                        <dl className="mt-3 space-y-2 text-sm">
                            <div className="flex justify-between"><dt>cTribNac</dt><dd>{result.c_trib_nac ?? '—'}</dd></div>
                            <div className="flex justify-between"><dt>CFOP</dt><dd>{result.cfop ?? '—'}</dd></div>
                            <div className="flex justify-between"><dt>Retido</dt><dd>{money(result.withholding_amount)}</dd></div>
                            {result.legacy?.icms?.goods?.difal?.applicable && (
                                <div className="flex justify-between"><dt>DIFAL UF destino</dt><dd>{money(result.legacy.icms.goods.difal.vICMSUFDest)}</dd></div>
                            )}
                            <div className="flex justify-between font-semibold"><dt>Líquido</dt><dd>{money(result.net_amount)}</dd></div>
                        </dl>
                    </div>
                </div>
            )}
        </>
    );
}
