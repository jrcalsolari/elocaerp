import { partnerRoles } from '@/config/partnerRoles';
import { resolveSidebarMenu } from '@/config/routeTabs';

function normalizeText(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

function walkMenuItems(items, section, screens) {
    for (const item of items ?? []) {
        if (item.heading) {
            continue;
        }

        if (item.children?.length) {
            walkMenuItems(item.children, section || item.label, screens);
            continue;
        }

        if (!item.route) {
            continue;
        }

        screens.push({
            type: 'screen',
            id: `screen:${item.route}`,
            route: item.route,
            external: Boolean(item.external),
            title: item.label,
            icon: item.icon ?? 'file',
            section,
            subtitle: section || 'Tela',
            keywords: normalizeText(`${item.label} ${section} ${item.route}`),
        });
    }
}

/**
 * Telas do Ctrl+K = mesmas do menu (permissões + módulos contratados da empresa).
 */
export function buildCommandPaletteScreens(
    isMaster = false,
    permissions = [],
    sidebarViewPermissions = {},
    companyModules = null,
) {
    const screens = [];
    const seen = new Set();

    for (const group of resolveSidebarMenu(isMaster, permissions, sidebarViewPermissions, companyModules)) {
        walkMenuItems(group.items, group.section, screens);
    }

    return screens.filter((screen) => {
        if (seen.has(screen.route)) {
            return false;
        }

        seen.add(screen.route);

        return true;
    });
}

export function filterCommandPaletteScreens(screens, query, limit = 12) {
    const normalizedQuery = normalizeText(query);

    if (!normalizedQuery) {
        return screens.slice(0, limit);
    }

    const tokens = normalizedQuery.split(/\s+/).filter(Boolean);

    return screens
        .filter((screen) => tokens.every((token) => screen.keywords.includes(token)))
        .slice(0, limit);
}

export function resolvePartnerIndexRoute(partner) {
    for (const role of partnerRoles) {
        if (partner?.[role.flag]) {
            return role.indexRoute;
        }
    }

    return 'partners.index';
}

export function resolvePartnerSubtitle(partner) {
    const roles = partnerRoles
        .filter((role) => partner?.[role.flag])
        .map((role) => role.labelSingular);

    return roles.length > 0 ? roles.join(', ') : 'Parceiro';
}

export function resolveProductIndexRoute(product) {
    return product?.is_service ? 'services.index' : 'products.index';
}

export function resolveProductSubtitle(product) {
    return product?.is_service ? 'Serviço' : 'Produto';
}

export function mapPartnerLookupResult(partner) {
    return {
        type: 'partner',
        id: `partner:${partner.id}`,
        recordId: partner.id,
        title: partner.label,
        subtitle: resolvePartnerSubtitle(partner),
        icon: 'user',
        partner,
        indexRoute: resolvePartnerIndexRoute(partner),
    };
}

export function mapProductLookupResult(product) {
    return {
        type: 'product',
        id: `product:${product.id}`,
        recordId: product.id,
        title: product.label,
        subtitle: resolveProductSubtitle(product),
        icon: product.is_service ? 'briefcase' : 'box',
        product,
        indexRoute: resolveProductIndexRoute(product),
    };
}

export function isPdvTerminalActive() {
    return Boolean(document.querySelector('[data-pdv-terminal="true"]'));
}

export function isCommandPaletteShortcut(event) {
    return (event.ctrlKey || event.metaKey) && (event.key === 'k' || event.key === 'K');
}

export function commandPaletteShortcutLabel() {
    if (typeof navigator === 'undefined') {
        return 'Ctrl+K';
    }

    return /Mac|iPhone|iPod|iPad/i.test(navigator.platform) ? '⌘K' : 'Ctrl+K';
}
