import { marketingForRoute, marketingImageUrl } from '@/config/productPromoMarketing';

/**
 * Primeira etapa do tour: impacto visual de marketing (sem âncora na tela).
 *
 * @param {string} routeName
 */
export function productMarketingTourStep(routeName) {
    const marketing = marketingForRoute(routeName);

    if (!marketing) {
        return null;
    }

    return {
        marketing: {
            ...marketing,
            imageUrl: marketingImageUrl(marketing),
        },
        popover: {
            title: marketing.headline,
            description: marketing.pitch,
            side: 'over',
            align: 'center',
        },
    };
}