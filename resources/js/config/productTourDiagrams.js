import { publicAsset } from '@/utils/publicAsset';

/**
 * Fluxogramas dos tours — servidos via `website.assets` (`/images/*` → public/images), ver serverless.yml.
 * URLs resolvidas em runtime com {@link publicAsset} + `publicAssetBase` (host do tenant no CloudFront).
 *
 * @typedef {object} ProductTourDiagram
 * @property {string} key
 * @property {string} imagePath
 * @property {string} alt — leitura para leitores de tela
 */

/** @type {Record<string, ProductTourDiagram>} */
export const PRODUCT_TOUR_DIAGRAMS = {
    construtor_flow: {
        key: 'construtor_flow',
        imagePath: '/images/onboarding-tours/construtor-flow.svg',
        alt: 'Fluxo: ideia, nova tela, conversa com IA, preview, publicação e uso no menu da empresa.',
    },
    implanter_flow: {
        key: 'implanter_flow',
        imagePath: '/images/onboarding-tours/implanter-flow.svg',
        alt: 'Fluxo: envio de XML, análise, propostas de cadastro, sua aprovação e prontidão no ERP.',
    },
    agents_flow: {
        key: 'agents_flow',
        imagePath: '/images/onboarding-tours/agents-flow.svg',
        alt: 'Fluxo: algo acontece no sistema, fluxo dispara, agente executa e fica registrado na auditoria.',
    },
    agents_map: {
        key: 'agents_map',
        imagePath: '/images/onboarding-tours/agents-map.svg',
        alt: 'Mapa das cinco abas: agentes, fluxos, atalhos, conexões e auditoria.',
    },
};

export function diagramForKey(key) {
    return PRODUCT_TOUR_DIAGRAMS[key] ?? null;
}

export function diagramImageUrl(entry) {
    if (!entry?.imagePath) {
        return '';
    }

    return publicAsset(entry.imagePath);
}