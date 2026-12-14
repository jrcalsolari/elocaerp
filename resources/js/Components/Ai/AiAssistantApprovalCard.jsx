import Icon from '@/Components/Icon';
import { formatCep, formatDocument, formatPhone, digitsOnly } from '@/utils/formErrors';

export function approvalLabels(pending) {
    const tool = pending?.tool ?? '';

    if (pending?.action_label) {
        return {
            title: pending.action_label,
            confirm: pending.confirm_label ?? 'Confirmar',
            message: pending.message ?? null,
        };
    }

    const map = {
        CreatePartnerTool: { title: 'Cadastrar parceiro', confirm: 'Cadastrar' },
        UpdatePartnerTool: { title: 'Alterar parceiro', confirm: 'Salvar' },
        DeletePartnerTool: { title: 'Excluir parceiro', confirm: 'Excluir' },
        create_partner: { title: 'Cadastrar parceiro', confirm: 'Cadastrar' },
        update_partner: { title: 'Alterar parceiro', confirm: 'Salvar' },
        delete_partner: { title: 'Excluir parceiro', confirm: 'Excluir' },
    };

    return map[tool] ?? { title: 'Confirmar ação', confirm: 'Confirmar' };
}

function sourceLabel(source) {
    return {
        receitaws: 'ReceitaWS',
        viacep: 'ViaCEP',
        usuario: 'Usuário',
        usuário: 'Usuário',
        tela: 'Tela',
        agente: 'Assistente',
        internet: 'Internet',
        cadastro: 'Cadastro',
    }[source] ?? source;
}

function formatBrazilianPreviewScalar(label, value) {
    if (typeof value !== 'string' && typeof value !== 'number') {
        return null;
    }

    const text = String(value);
    const normalizedLabel = String(label ?? '').toLowerCase();
    const digitCount = digitsOnly(text).length;

    // Só formata o que de fato é um número de CPF/CNPJ, telefone ou CEP: "Documento: LOC-4" é outro documento.
    if (!/^[\d\s().\/+-]+$/.test(text)) {
        return null;
    }

    if ((normalizedLabel.includes('cpf') || normalizedLabel.includes('cnpj') || normalizedLabel.includes('documento')) && [11, 14].includes(digitCount)) {
        return formatDocument(text, digitCount > 11 ? 'pj' : 'pf');
    }

    if ((normalizedLabel.includes('telefone') || normalizedLabel.includes('whatsapp')) && digitCount >= 10 && digitCount <= 13) {
        return formatPhone(text);
    }

    if (normalizedLabel.includes('cep') && digitCount === 8) {
        return formatCep(text);
    }

    return null;
}

function formatPreviewValue(value, label = '') {
    if (value === null || value === undefined) {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Sim' : 'Não';
    }

    if (typeof value === 'string') {
        return formatBrazilianPreviewScalar(label, value) ?? value;
    }

    if (Array.isArray(value)) {
        return value.map((item, index) => {
            if (typeof item === 'object' && item !== null) {
                return `#${index + 1}: ${formatPreviewValue(item)}`;
            }

            return String(item);
        }).join('\n');
    }

    if (typeof value === 'object') {
        return Object.entries(value)
            .map(([key, item]) => `${key}: ${formatPreviewValue(item)}`)
            .join('; ');
    }

    return String(value);
}

export default function AiAssistantApprovalCard({
    pendingApprovals = [],
    onConfirm,
    onReject,
    processing = false,
    variant = 'drawer',
}) {
    const pending = pendingApprovals ?? [];

    if (pending.length === 0) {
        return null;
    }

    const isVoice = variant === 'voice';
    const isBatch = pending.length > 1;
    const approval = isBatch
        ? { title: `Confirmar ${pending.length} ações`, confirm: 'Confirmar todas', message: 'Todas as ações abaixo serão executadas, na ordem.' }
        : approvalLabels(pending[0]);
    const headerMessage = approval.message || (isBatch ? null : pending[0]?.message);

    const renderPreview = (item) => {
        const preview = item?.preview ?? [];

        if (preview.length === 0) {
            return (
                <p className={`py-2 text-xs ${isVoice ? 'text-white/70' : 'text-gray-500 dark:text-gray-400'}`}>
                    O assistente não enviou o detalhe dos campos. Cancele e peça para listar os valores antes de confirmar.
                </p>
            );
        }

        return (
            <dl className={`divide-y ${isVoice ? 'divide-white/10' : 'divide-gray-100 dark:divide-gray-800'}`}>
                {preview.map((row, index) => (
                    <div key={`${row.label}-${index}`} className="grid grid-cols-[minmax(0,38%)_1fr_auto] gap-2 py-2 text-xs">
                        <dt className={isVoice ? 'font-medium text-white/60' : 'font-medium text-gray-500 dark:text-gray-400'}>
                            {row.label}
                        </dt>
                        <dd className={`whitespace-pre-wrap ${isVoice ? 'text-white' : 'text-gray-900 dark:text-gray-100'}`}>
                            {formatPreviewValue(row.value, row.label)}
                        </dd>
                        <dd className={`text-right text-[10px] uppercase tracking-wide ${isVoice ? 'text-white/40' : 'text-gray-400'}`}>
                            {sourceLabel(row.source)}
                        </dd>
                    </div>
                ))}
            </dl>
        );
    };

    return (
        <div className={`overflow-hidden rounded-2xl border shadow-sm ${
            isVoice
                ? 'border-amber-400/40 bg-slate-900/90 text-white backdrop-blur-sm'
                : 'border-amber-300/80 bg-white dark:border-amber-700 dark:bg-gray-900'
        }`}>
            <div className={`border-b px-4 py-3 ${
                isVoice
                    ? 'border-amber-400/30 bg-amber-500/10'
                    : 'border-amber-200/80 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40'
            }`}>
                <div className="flex items-center gap-2">
                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-amber-500 text-white">
                        <Icon name="clipboard-check" className="text-xs" />
                    </span>
                    <div>
                        <p className={`text-sm font-semibold ${isVoice ? 'text-amber-50' : 'text-amber-950 dark:text-amber-100'}`}>
                            {approval.title}
                        </p>
                        {headerMessage && (
                            <p className={`text-xs ${isVoice ? 'text-amber-100/80' : 'text-amber-800/80 dark:text-amber-200/80'}`}>
                                {headerMessage}
                            </p>
                        )}
                        {isVoice && (
                            <p className="mt-1 text-xs text-white/60">
                                Confirme abaixo ou diga &quot;sim&quot; / &quot;cancelar&quot;.
                            </p>
                        )}
                    </div>
                </div>
            </div>

            <div className="max-h-72 overflow-y-auto px-4 py-2">
                {isBatch
                    ? pending.map((item, index) => (
                        <section key={item.id ?? index} className={index > 0 ? `mt-2 border-t pt-2 ${isVoice ? 'border-white/10' : 'border-amber-100 dark:border-amber-900'}` : ''}>
                            <p className={`text-xs font-semibold ${isVoice ? 'text-amber-100' : 'text-amber-900 dark:text-amber-200'}`}>
                                {index + 1}. {approvalLabels(item).title}
                            </p>
                            {renderPreview(item)}
                        </section>
                    ))
                    : renderPreview(pending[0])}
            </div>

            <div className={`flex gap-2 border-t px-4 py-3 ${
                isVoice
                    ? 'border-amber-400/30 bg-black/20'
                    : 'border-amber-200/80 bg-amber-50/50 dark:border-amber-800 dark:bg-amber-950/20'
            }`}>
                <button
                    type="button"
                    onClick={onConfirm}
                    disabled={processing}
                    className="flex-1 rounded-lg bg-amber-600 px-3 py-2 text-sm font-medium text-white transition hover:bg-amber-700 disabled:opacity-50"
                >
                    {approval.confirm}
                </button>
                <button
                    type="button"
                    onClick={onReject}
                    disabled={processing}
                    className={`rounded-lg border px-3 py-2 text-sm transition disabled:opacity-50 ${
                        isVoice
                            ? 'border-white/20 bg-white/5 text-white hover:bg-white/10'
                            : 'border-amber-300 bg-white text-amber-900 hover:bg-amber-50 dark:border-amber-700 dark:bg-gray-900 dark:text-amber-100'
                    }`}
                >
                    Cancelar
                </button>
            </div>
        </div>
    );
}
