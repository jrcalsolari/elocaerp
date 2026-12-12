import { diagramForKey, diagramImageUrl } from '@/config/productTourDiagrams';
import { marketingForRoute } from '@/config/productPromoMarketing';

/**
 * Passo sem âncora na UI, só texto (popover central).
 */
export function conceptStep(title, description) {
    return {
        popover: {
            title,
            description,
            side: 'bottom',
            align: 'center',
        },
    };
}

/**
 * "Como funciona" nativo do tour: os mesmos passos (howItWorks) e a mesma garantia (trust) da apresentação
 * principal, desenhados em HTML com a cor da ferramenta — nítido, acessível e com tema escuro.
 *
 * @param {string} routeName
 * @param {{ title?: string, description?: string }} [overrides]
 */
export function marketingFlowStep(routeName, { title, description } = {}) {
    const marketing = marketingForRoute(routeName);

    if (!marketing?.howItWorks?.length) {
        return null;
    }

    return {
        flow: {
            accent: marketing.accent ?? 'violet',
            eyebrow: `Como funciona em ${marketing.howItWorks.length} passos`,
            steps: marketing.howItWorks,
            trust: marketing.trust?.[0] ?? null,
        },
        popover: {
            title: title ?? `${marketing.headline} na prática`,
            description: description ?? marketing.tagline ?? '',
            side: 'over',
            align: 'center',
        },
    };
}

/**
 * Passo com fluxograma em imagem (legado; prefira {@link marketingFlowStep}).
 *
 * @param {keyof typeof import('@/config/productTourDiagrams').PRODUCT_TOUR_DIAGRAMS} diagramKey
 */
export function flowDiagramStep(diagramKey, title, description) {
    const meta = diagramForKey(diagramKey);
    const imageUrl = meta ? diagramImageUrl(meta) : '';

    return {
        ...(imageUrl
            ? {
                  diagram: {
                      imageUrl,
                      alt: meta.alt,
                  },
              }
            : {}),
        popover: {
            title,
            description,
            side: 'over',
            align: 'center',
        },
    };
}
