import Icon from '@/Components/Icon';
import { useEffect, useRef, useState } from 'react';

export default function InvestigateTargets({ options, onPick, disabled }) {
    const [question, setQuestion] = useState('');
    const inputRef = useRef(null);
    const targets = options?.targets ?? [];
    const placeholder = options?.placeholder ?? 'Por que…?';
    const icon = options?.icon ?? 'magnifying-glass';
    const submitLabel = options?.submit_label ?? 'Investigar';
    const canSubmit = question.trim().length >= 5 && ! disabled;

    useEffect(() => {
        inputRef.current?.focus();
    }, []);

    const submit = (event) => {
        event.preventDefault();

        if (canSubmit) {
            onPick({ question: question.trim() });
        }
    };

    return (
        <div className="p-1.5">
            <form onSubmit={submit} className="flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-2.5 py-1.5 focus-within:border-violet-400 focus-within:ring-4 focus-within:ring-violet-500/10 dark:border-gray-700 dark:bg-gray-900">
                <Icon name={icon} className="text-xs text-violet-500" />
                <input
                    ref={inputRef}
                    type="text"
                    value={question}
                    maxLength={500}
                    onChange={(event) => setQuestion(event.target.value)}
                    placeholder={placeholder}
                    className="min-w-0 flex-1 border-0 bg-transparent p-0 py-1 text-sm text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 dark:text-gray-100"
                />
                <button
                    type="submit"
                    disabled={! canSubmit}
                    aria-label={submitLabel}
                    className="flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-br from-violet-500 to-fuchsia-600 text-white transition disabled:from-gray-200 disabled:to-gray-200 disabled:text-gray-400 dark:disabled:from-gray-700 dark:disabled:to-gray-700"
                >
                    <Icon name="arrow-up" className="text-[10px]" />
                </button>
            </form>
            {targets.length > 0 && (
                <>
                    <p className="px-1.5 pb-1 pt-2.5 text-[10px] font-semibold uppercase tracking-wider text-gray-400">Sugestões para esta tela</p>
                    <ul className="space-y-0.5">
                        {targets.map((target) => (
                            <li key={target}>
                                <button
                                    type="button"
                                    disabled={disabled}
                                    onClick={() => onPick({ question: target })}
                                    className="group flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-sm text-gray-700 transition hover:bg-violet-50 focus:bg-violet-50 focus:outline-none disabled:opacity-50 dark:text-gray-200 dark:hover:bg-violet-950/30 dark:focus:bg-violet-950/30"
                                >
                                    <Icon name="circle-question" className="text-xs text-violet-400" />
                                    <span className="flex-1">{target}</span>
                                    <Icon name="arrow-right" className="text-[10px] text-gray-300 opacity-0 transition group-hover:opacity-100" />
                                </button>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </div>
    );
}
