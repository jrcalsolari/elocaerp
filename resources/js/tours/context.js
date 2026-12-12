import { resolveTabMeta } from '@/config/routeTabs';
import { marketingForRoute } from '@/config/productPromoMarketing';
import { partnerRoles } from '@/config/partnerRoles';
import { getTopmostOverlayRoot, TOUR } from '@/tours/selectors';

const OVERLAY_LABELS = {
    list: 'Lista',
    create: 'Cadastro',
    edit: 'Edição',
    show: 'Detalhe',
    confirm: 'Confirmação',
};

const LOOKUP_ROUTE_PREFIXES = [
    'settings.contact-types.',
    'settings.address-types.',
    'settings.partner-origins.',
    'settings.partner-classifications.',
    'settings.sales-channels.',
    'settings.product-units.',
    'settings.cost-centers.',
];

function isLookupRoute(routeName) {
    return LOOKUP_ROUTE_PREFIXES.some((prefix) => routeName?.startsWith(prefix));
}

function isElementVisible(element) {
    if (!element) {
        return false;
    }

    const style = window.getComputedStyle(element);
    if (style.display === 'none' || style.visibility === 'hidden') {
        return false;
    }

    const rect = element.getBoundingClientRect();
    return rect.width > 0 && rect.height > 0;
}

function inferOverlayKindFromTitleText(titleText) {
    const lower = titleText.trim().toLowerCase();

    if (lower.startsWith('novo ') || lower.startsWith('nova ')) {
        return 'create';
    }

    if (lower.startsWith('editar ')) {
        return 'edit';
    }

    if (titleText.trim()) {
        return 'show';
    }

    return null;
}

function inferOverlayKindFromTitle(overlay) {
    const titleText = overlay
        ?.querySelector('[data-tour="tour-modal-title"] h1')
        ?.textContent
        ?.trim() ?? '';

    return inferOverlayKindFromTitleText(titleText);
}

const CREATE_LIKE_MODAL_TYPES = new Set([
    'rental',
    'quotation',
    'transfer',
    'settle-title',
    'open-cash',
    'adjust',
    'cash-ops',
    'terminal',
    'duplicate',
    'convert-quotation',
]);

/** Normaliza modal.type (ListModalOverlay) ou data-tour-overlay para create|edit|show|confirm. */
export function resolveTourOverlayKind(modalType, title = null) {
    if (!modalType) {
        return null;
    }

    const kind = String(modalType);

    if (kind === 'fullscreen') {
        return title ? inferOverlayKindFromTitleText(title) : null;
    }

    if (kind === 'create' || kind === 'edit' || kind === 'show' || kind === 'confirm') {
        return kind;
    }

    if (kind.startsWith('edit-') || kind === 'studio') {
        return 'edit';
    }

    if (kind.startsWith('show-')) {
        return 'show';
    }

    if (CREATE_LIKE_MODAL_TYPES.has(kind)) {
        return 'create';
    }

    if (kind === 'report' || kind === 'sessions') {
        return 'show';
    }

    if (title) {
        const inferred = inferOverlayKindFromTitleText(title);
        if (inferred) {
            return inferred;
        }
    }

    if (kind.includes('show')) {
        return 'show';
    }

    if (kind.includes('edit')) {
        return 'edit';
    }

    return 'create';
}

function normalizeOverlayKind(rawKind, overlay) {
    if (rawKind === 'fullscreen' || !rawKind) {
        return inferOverlayKindFromTitle(overlay) ?? 'show';
    }

    const mapped = resolveTourOverlayKind(rawKind);
    if (mapped) {
        return mapped;
    }

    return inferOverlayKindFromTitle(overlay) ?? 'show';
}

export function resolveActiveOverlay() {
    const confirm = document.querySelector(TOUR.confirm);
    if (confirm && isElementVisible(confirm)) {
        return { surface: 'confirm', overlay: 'confirm', element: confirm };
    }

    const overlay = getTopmostOverlayRoot();
    if (overlay) {
        const rawKind = overlay.dataset.tourOverlay || 'show';
        const kind = normalizeOverlayKind(rawKind, overlay);

        return {
            surface: 'overlay',
            overlay: kind,
            element: overlay,
        };
    }

    return { surface: 'list', overlay: 'list', element: null };
}

export function resolveTourKey() {
    const currentRoute = typeof route === 'function' ? route().current() : null;
    const { overlay } = resolveActiveOverlay();

    return {
        key: `${currentRoute ?? 'unknown'}::${overlay}`,
        route: currentRoute,
        overlay,
    };
}

export function resolveTourMeta(routeName, overlayKind) {
    const meta = routeName ? resolveTabMeta(routeName) : { title: 'Tela' };
    const screenTitle = meta?.title ?? 'Tela';
    const overlayLabel = OVERLAY_LABELS[overlayKind] ?? overlayKind;

    let badge = `${overlayLabel} · ${screenTitle}`;

    if (overlayKind === 'list') {
        /** Ferramentas com apresentação própria (Construtor, Central, Implanter) não são "listas". */
        const product = marketingForRoute(routeName);
        badge = product ? product.headline : `Lista · ${screenTitle}`;
    }

    const entity = screenTitle.replace(/^(Novo |Editar )/, '').trim();
    const entitySingular = entity.endsWith('s') && entity.length > 3
        ? entity.slice(0, -1)
        : entity;

    return {
        screenTitle,
        entity: entitySingular.toLowerCase(),
        entityPlural: entity.toLowerCase(),
        badge,
        isLookup: isLookupRoute(routeName),
    };
}

/** Extrai metadados de campos obrigatórios das props Inertia (modal ou form props). */
export function resolveRequiredFieldTourContext(pageProps = {}) {
    const sources = [
        pageProps.modalProps,
        pageProps.documentFormProps,
        pageProps.createFormProps,
        pageProps.partnerFormProps,
        pageProps.productFormProps,
        pageProps.assetModalProps,
        pageProps.assetRequiredFieldMeta?.length ? pageProps : null,
        pageProps,
    ].filter(Boolean);

    for (const source of sources) {
        if (source.requiredFieldMeta?.length) {
            return {
                requiredFieldMeta: source.requiredFieldMeta,
                requiredFieldEntity: source.requiredFieldEntity ?? null,
            };
        }

        if (source.assetRequiredFieldMeta?.length) {
            return {
                requiredFieldMeta: source.assetRequiredFieldMeta,
                requiredFieldEntity: 'asset',
            };
        }
    }

    return { requiredFieldMeta: [], requiredFieldEntity: null };
}

/** Mapeia rota index para entidade do catálogo de campos obrigatórios. */
export function resolveRequiredFieldEntityFromRoute(routeName) {
    const partnerRole = partnerRoles.find((role) => role.indexRoute === routeName);
    if (partnerRole) {
        return 'partner';
    }

    if (routeName === 'products.index') {
        return 'product';
    }

    if (routeName?.startsWith('financial.titles.')) {
        return 'financial_title';
    }

    if (routeName === 'commercial.quotations.index'
        || routeName === 'commercial.rentals.index'
        || routeName === 'operation.sales.index'
        || routeName === 'operation.purchases.index'
        || routeName === 'operation.purchase-quotes.index'
        || routeName === 'operation.service-orders.index'
        || routeName === 'operation.returns.index') {
        return 'commercial_document';
    }

    if (routeName === 'operation.shipments.index') {
        return 'shipment';
    }

    if (routeName === 'operation.rental-returns.index') {
        return 'stock_return';
    }

    if (routeName === 'operation.inspections.index') {
        return 'inspection';
    }

    if (routeName === 'operation.tickets.index') {
        return 'ticket';
    }

    return null;
}
