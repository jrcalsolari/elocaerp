import ProductPromoIllustration from '@/Components/Onboarding/ProductPromoIllustration';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';

const ACCENT_STEP = {
    violet: 'bg-violet-600 text-white',
    fuchsia: 'bg-fuchsia-600 text-white',
    sky: 'bg-sky-600 text-white',
};

const ACCENT_SOFT = {
    violet: 'border-violet-200 bg-violet-50/70 text-violet-900 dark:border-violet-900/50 dark:bg-violet-950/30 dark:text-violet-100',
    fuchsia: 'border-fuchsia-200 bg-fuchsia-50/70 text-fuchsia-900 dark:border-fuchsia-900/50 dark:bg-fuchsia-950/30 dark:text-fuchsia-100',
    sky: 'border-sky-200 bg-sky-50/70 text-sky-900 dark:border-sky-900/50 dark:bg-sky-950/30 dark:text-sky-100',
};

/**
 * Segunda etapa da apresentação promo: demonstração animada, passo a passo, exemplos reais e garantias.
 *
 * @param {{
 *   marketing: import('@/config/productPromoMarketing').ProductPromoMarketing,
 *   launching?: boolean,
 *   onBack: () => void,
 *   onStartTour: () => void,
 * }} props
 */
export default function ProductPromoFlowStep({ marketing, launching = false, onBack, onStartTour }) {
    const accent = marketing.accent ?? 'violet';
    const minutes = marketing.estimatedTourMinutes ?? 2;

    return (
        <article className="overflow-hidden rounded-2xl border border-gray-200 shadow-xl dark:border-gray-700">
            <div className="space-y-5 bg-white p-4 dark:bg-gray-900 sm:p-6">
                <header>
                    <p className="text-xs font-bold uppercase tracking-widest text-indigo-600 dark:text-indigo-300">
                        Veja em ação
                    </p>
                    <h3 className="mt-1 text-xl font-bold tracking-tight text-gray-900 dark:text-white sm:text-2xl">
                        {marketing.headline} na prática
                    </h3>
                    <p className="mt-1 max-w-2xl text-sm leading-relaxed text-gray-600 dark:text-gray-300">{marketing.pitch}</p>
                </header>

                <ProductPromoIllustration marketing={marketing} />

                {marketing.howItWorks?.length > 0 && (
                    <section aria-label="Como funciona">
                        <p className="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            Como funciona em {marketing.howItWorks.length} passos
                        </p>
                        <ol className="mt-2.5 grid gap-3 sm:grid-cols-4">
                            {marketing.howItWorks.map((howStep, index) => (
                                <li key={howStep.title} className="relative rounded-xl border border-gray-200 p-3 dark:border-gray-700">
                                    <div className="flex items-center gap-2">
                                        <span
                                            className={`flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-bold ${ACCENT_STEP[accent]}`}
                                        >
                                            {index + 1}
                                        </span>
                                        <i className={`fa-solid fa-${howStep.icon} text-gray-400`} aria-hidden />
                                    </div>
                                    <p className="mt-2 text-sm font-semibold text-gray-900 dark:text-white">{howStep.title}</p>
                                    <p className="mt-0.5 text-xs leading-relaxed text-gray-600 dark:text-gray-400">{howStep.text}</p>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}

                <div className="grid gap-3 sm:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
                    {marketing.examples?.items?.length > 0 && (
                        <section className={`rounded-xl border p-4 ${ACCENT_SOFT[accent]}`} aria-label={marketing.examples.title}>
                            <p className="text-xs font-bold uppercase tracking-wide opacity-80">
                                <i className="fa-solid fa-lightbulb mr-1.5" aria-hidden />
                                {marketing.examples.title}
                            </p>
                            <ul className="mt-2.5 space-y-1.5">
                                {marketing.examples.items.map((item) => (
                                    <li key={item} className="flex gap-2 text-sm">
                                        <i className="fa-solid fa-angle-right mt-1 text-xs opacity-60" aria-hidden />
                                        <span>{item}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {marketing.trust?.length > 0 && (
                        <section
                            className="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-700 dark:bg-gray-800/40"
                            aria-label="Você no controle"
                        >
                            <p className="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                                <i className="fa-solid fa-shield-halved mr-1.5 text-emerald-500" aria-hidden />
                                Você no controle
                            </p>
                            <ul className="mt-2.5 space-y-2">
                                {marketing.trust.map((line) => (
                                    <li key={line} className="flex gap-2 text-sm text-gray-700 dark:text-gray-200">
                                        <i className="fa-solid fa-lock mt-1 text-[10px] text-emerald-500" aria-hidden />
                                        <span>{line}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>

                <div className="flex flex-col-reverse gap-2 border-t border-gray-100 pt-4 dark:border-gray-800 sm:flex-row sm:items-center sm:justify-between">
                    <SecondaryButton type="button" className="justify-center sm:w-auto" disabled={launching} onClick={onBack}>
                        <i className="fa-solid fa-arrow-left mr-2" aria-hidden />
                        Voltar
                    </SecondaryButton>
                    <div className="flex flex-col items-stretch gap-1 sm:items-end">
                        <PrimaryButton
                            type="button"
                            className="w-full justify-center sm:w-auto"
                            disabled={launching}
                            onClick={onStartTour}
                        >
                            {launching ? 'Abrindo…' : marketing.tourCtaLabel ?? 'Iniciar tour na tela real'}
                            {!launching && <i className="fa-solid fa-arrow-right ml-2" aria-hidden />}
                        </PrimaryButton>
                        <span className="text-center text-[11px] text-gray-500 dark:text-gray-400 sm:text-right">
                            ~{minutes} min mostrando onde clicar na tela real
                        </span>
                    </div>
                </div>
            </div>
        </article>
    );
}
