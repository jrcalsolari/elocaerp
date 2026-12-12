import PrimaryButton from '@/Components/PrimaryButton';
import { marketingImageUrl } from '@/config/productPromoMarketing';

const ACCENT_TEXT = {
    violet: 'text-violet-300',
    fuchsia: 'text-fuchsia-300',
    sky: 'text-sky-300',
};

const ACCENT_ICON = {
    violet: 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300',
    fuchsia: 'bg-fuchsia-100 text-fuchsia-700 dark:bg-fuchsia-950 dark:text-fuchsia-300',
    sky: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300',
};

/**
 * Primeira etapa da apresentação promo: promessa, antes × depois, impacto no negócio e público.
 *
 * @param {{
 *   marketing: import('@/config/productPromoMarketing').ProductPromoMarketing,
 *   promoTotal?: number,
 *   onContinueToFlow: () => void,
 * }} props
 */
export default function ProductPromoMarketingHero({ marketing, promoTotal = 3, onContinueToFlow }) {
    const imageSrc = marketingImageUrl(marketing);
    const accent = marketing.accent ?? 'violet';

    return (
        <article className="overflow-hidden rounded-2xl border border-gray-200 shadow-xl dark:border-gray-700">
            <div className="relative bg-slate-950">
                <img
                    src={imageSrc}
                    alt=""
                    className="block aspect-[16/9] max-h-72 w-full object-cover object-top sm:max-h-80"
                    loading="eager"
                    decoding="async"
                />
                <div className="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-slate-950 to-transparent" />
            </div>
            <div className="bg-slate-950 px-4 pb-5 pt-1 sm:px-6">
                <p className={`text-[0.65rem] font-bold uppercase tracking-widest sm:text-xs ${ACCENT_TEXT[accent]}`}>
                    <i className={`fa-solid fa-${marketing.icon} mr-1.5`} aria-hidden />
                    {marketing.eyebrow}
                </p>
                <h3 className="mt-1 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">{marketing.headline}</h3>
                <p className="mt-1.5 max-w-3xl text-sm font-medium leading-snug text-slate-200 sm:text-base">
                    {marketing.tagline}
                </p>
            </div>

            <div className="space-y-5 bg-white px-4 py-5 dark:bg-gray-900 sm:px-6">
                {marketing.contrast && (
                    <section className="grid gap-3 sm:grid-cols-2" aria-label="Antes e depois">
                        <div className="rounded-xl border border-rose-100 bg-rose-50/60 p-4 dark:border-rose-900/40 dark:bg-rose-950/20">
                            <p className="text-xs font-bold uppercase tracking-wide text-rose-600 dark:text-rose-300">
                                <i className="fa-solid fa-face-frown mr-1.5" aria-hidden />
                                Sem o recurso
                            </p>
                            <ul className="mt-2.5 space-y-2">
                                {marketing.contrast.before.map((line) => (
                                    <li key={line} className="flex gap-2 text-sm text-gray-600 dark:text-gray-300">
                                        <i className="fa-solid fa-xmark mt-1 text-xs text-rose-400" aria-hidden />
                                        <span>{line}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-900/40 dark:bg-emerald-950/20">
                            <p className="text-xs font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">
                                <i className="fa-solid fa-wand-magic-sparkles mr-1.5" aria-hidden />
                                Com o Gestão Hub
                            </p>
                            <ul className="mt-2.5 space-y-2">
                                {marketing.contrast.after.map((line) => (
                                    <li key={line} className="flex gap-2 text-sm font-medium text-gray-800 dark:text-gray-100">
                                        <i className="fa-solid fa-check mt-1 text-xs text-emerald-500" aria-hidden />
                                        <span>{line}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </section>
                )}

                {marketing.impacts?.length > 0 && (
                    <section aria-label="Impacto no negócio">
                        <p className="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            Impacto no seu negócio
                        </p>
                        <div className="mt-2.5 grid gap-3 sm:grid-cols-3">
                            {marketing.impacts.map((impact) => (
                                <div
                                    key={impact.value}
                                    className="rounded-xl border border-gray-200 bg-gray-50/60 p-4 dark:border-gray-700 dark:bg-gray-800/40"
                                >
                                    <span
                                        className={`flex h-9 w-9 items-center justify-center rounded-lg ${ACCENT_ICON[accent]}`}
                                        aria-hidden
                                    >
                                        <i className={`fa-solid fa-${impact.icon}`} />
                                    </span>
                                    <p className="mt-2.5 text-base font-bold text-gray-900 dark:text-white">{impact.value}</p>
                                    <p className="mt-0.5 text-xs leading-relaxed text-gray-600 dark:text-gray-400">{impact.label}</p>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {marketing.audiences?.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="text-xs font-semibold text-gray-500 dark:text-gray-400">Quem mais ganha:</span>
                        {marketing.audiences.map((audience) => (
                            <span
                                key={audience}
                                className="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300"
                            >
                                {audience}
                            </span>
                        ))}
                    </div>
                )}

                <div className="flex flex-col gap-3 border-t border-gray-100 pt-4 dark:border-gray-800 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                        Próximo: a demonstração em ação e um tour curto na tela real. São {promoTotal} recursos no total.
                    </p>
                    <PrimaryButton type="button" className="w-full shrink-0 justify-center sm:w-auto" onClick={onContinueToFlow}>
                        {marketing.ctaLabel ?? 'Ver como funciona'}
                        <i className="fa-solid fa-arrow-right ml-2" aria-hidden />
                    </PrimaryButton>
                </div>
            </div>
        </article>
    );
}
