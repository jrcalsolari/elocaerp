/** Identidade visual de cada ferramenta (gradiente do ícone). Ferramenta nova sem entrada usa o padrão. */
const ACCENTS = {
    blind_spot_analysis: 'from-sky-500 to-indigo-600 shadow-indigo-500/30',
    money_finder: 'from-emerald-500 to-teal-600 shadow-emerald-500/30',
    investigate: 'from-violet-500 to-fuchsia-600 shadow-violet-500/30',
    decision_simulator: 'from-amber-500 to-orange-600 shadow-amber-500/30',
    recommend: 'from-yellow-400 to-amber-500 shadow-amber-500/30',
    audit: 'from-slate-500 to-slate-700 shadow-slate-500/30',
    explain_history: 'from-cyan-500 to-blue-600 shadow-cyan-500/30',
    create_tool: 'from-fuchsia-500 to-purple-600 shadow-fuchsia-500/30',
    delegate_to_agent: 'from-violet-600 to-indigo-700 shadow-violet-500/30',
    prevent_recurrence: 'from-emerald-600 to-green-700 shadow-emerald-500/30',
};

export function toolAccent(key) {
    return ACCENTS[key] ?? 'from-indigo-500 to-violet-600 shadow-violet-500/30';
}

export function normalizeSearch(value) {
    return String(value ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
}
