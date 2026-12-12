/** z-index base para modais de relação — acima do fullscreen de listagem (200). */
export const RELATION_MODAL_Z_BASE = 210;

export function relationModalZIndex(depth = 1) {
    return RELATION_MODAL_Z_BASE + Math.max(0, depth - 1) * 10;
}
