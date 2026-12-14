import Icon from '@/Components/Icon';
import Modal from '@/Components/Modal';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import { useEffect, useState } from 'react';

/** Diálogo da transição: pede só o que falta (comentário, campos obrigatórios) e confirma. */
export default function StatusTransitionDialog({ option, current, show, onClose, onConfirm, processing = false, errors = {} }) {
    const [comment, setComment] = useState('');
    const [fields, setFields] = useState({});

    useEffect(() => {
        if (show) {
            setComment('');
            setFields({});
        }
    }, [show, option?.to?.id]);

    if (!option) {
        return null;
    }

    const missing = option.missing_fields ?? [];
    const commentMissing = option.requires_comment && comment.trim() === '';
    const fieldsMissing = missing.some((field) => String(fields[field.key] ?? '').trim() === '');
    const generalError = errors.to ?? errors.comment ?? errors.record_id ?? Object.values(errors).find((value) => typeof value === 'string');

    const submit = (event) => {
        event.preventDefault();

        if (commentMissing || fieldsMissing) {
            return;
        }

        onConfirm?.({ comment, fields });
    };

    return (
        <Modal show={show} onClose={onClose} maxWidth="lg" usePortal zIndex={260}>
            <form onSubmit={submit} className="space-y-4 p-6">
                <div>
                    <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{option.label}</h2>
                    <p className="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-500">
                        {current && <StatusBadge label={current.label} color={current.color} icon={current.icon} />}
                        <Icon name="arrow-right" />
                        <StatusBadge label={option.to.label} color={option.to.color} icon={option.to.icon} />
                    </p>
                </div>

                {option.requires_confirmation && (
                    <p className="flex items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                        <Icon name="triangle-exclamation" className="mt-0.5" />
                        Confirme a mudança: ela pode gerar efeitos no sistema (estoque, financeiro, fiscal) conforme a situação de destino.
                    </p>
                )}

                {missing.length > 0 && (
                    <div className="space-y-3">
                        <p className="text-sm font-medium text-gray-700 dark:text-gray-200">Preencha para continuar</p>
                        {missing.map((field) => (
                            <label key={field.key} className="block text-sm">
                                <span className="text-gray-600 dark:text-gray-300">{field.label} <span className="text-indigo-500">*</span></span>
                                <TextInput
                                    className="mt-1 block w-full"
                                    value={fields[field.key] ?? ''}
                                    onChange={(event) => setFields((current) => ({ ...current, [field.key]: event.target.value }))}
                                    hasError={Boolean(errors[`fields.${field.key}`])}
                                />
                                {errors[`fields.${field.key}`] && <span className="mt-1 block text-xs text-red-600">{errors[`fields.${field.key}`]}</span>}
                            </label>
                        ))}
                    </div>
                )}

                <label className="block text-sm">
                    <span className="text-gray-600 dark:text-gray-300">
                        Comentário {option.requires_comment ? <span className="text-indigo-500">*</span> : <span className="text-gray-400">(opcional)</span>}
                    </span>
                    <textarea
                        rows={3}
                        autoFocus={option.requires_comment}
                        value={comment}
                        maxLength={2000}
                        onChange={(event) => setComment(event.target.value)}
                        className="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-900"
                        placeholder="Explique o motivo (fica no histórico do registro)"
                    />
                </label>

                {generalError && <p className="text-sm text-red-600">{generalError}</p>}

                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="rounded-lg px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800">
                        Voltar
                    </button>
                    <button
                        type="submit"
                        disabled={processing || commentMissing || fieldsMissing}
                        className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 disabled:opacity-40"
                    >
                        {processing ? 'Salvando…' : option.label}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
