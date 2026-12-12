/** Apresentação do copiloto: lembra por tela (rota) se o usuário já viu o balão chamativo. */
const STORAGE_PREFIX = 'gestaohub.copilot-intro.';

function storageKey(screenKey) {
    return `${STORAGE_PREFIX}${screenKey || 'default'}`;
}

export function hasSeenCopilotIntro(screenKey) {
    if (typeof window === 'undefined') {
        return true;
    }

    try {
        return Boolean(window.localStorage.getItem(storageKey(screenKey)));
    } catch {
        return true;
    }
}

export function markCopilotIntroSeen(screenKey) {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(storageKey(screenKey), '1');
    } catch {
        // localStorage indisponível (modo privado/quota) — apenas não persiste.
    }
}

/** Um tour do driver.js está em andamento? Evita sobrepor o balão do copiloto ao tour. */
export function isProductTourRunning() {
    if (typeof document === 'undefined') {
        return false;
    }

    return document.body.classList.contains('driver-active')
        || Boolean(document.querySelector('.driver-popover'));
}

/** O elemento está realmente visível (não está numa aba de workspace escondida)? */
export function isElementVisible(element) {
    if (! element || typeof window === 'undefined') {
        return false;
    }

    if (element.offsetParent === null && window.getComputedStyle(element).position !== 'fixed') {
        return false;
    }

    const rect = element.getBoundingClientRect();

    if (rect.width === 0 || rect.height === 0) {
        return false;
    }

    let node = element;

    while (node && node !== document.body) {
        const style = window.getComputedStyle(node);

        if (style.display === 'none' || style.visibility === 'hidden') {
            return false;
        }

        node = node.parentElement;
    }

    return true;
}

export const COPILOT_HOTKEY_LABEL = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform ?? '')
    ? '⌘ J'
    : 'Ctrl J';
