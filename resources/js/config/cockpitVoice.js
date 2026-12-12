const STORAGE_KEY = 'gestaohub.cockpitVoice.request';

export const COCKPIT_VOICE_REQUEST_EVENT = 'cockpit-voice:request';

export function isCockpitVoiceShortcut(event) {
    return (event.ctrlKey || event.metaKey) && (event.key === 'i' || event.key === 'I');
}

export function cockpitVoiceShortcutLabel() {
    if (typeof navigator === 'undefined') {
        return 'Ctrl+I';
    }

    return /Mac|iPhone|iPod|iPad/i.test(navigator.platform) ? '⌘I' : 'Ctrl+I';
}

export function queueCockpitVoice({ welcome = false } = {}) {
    const payload = { welcome, ts: Date.now() };

    sessionStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
    window.dispatchEvent(new CustomEvent(COCKPIT_VOICE_REQUEST_EVENT, { detail: payload }));
}

export function consumeQueuedCockpitVoice() {
    const raw = sessionStorage.getItem(STORAGE_KEY);

    if (!raw) {
        return null;
    }

    sessionStorage.removeItem(STORAGE_KEY);

    try {
        return JSON.parse(raw);
    } catch {
        return null;
    }
}

const GIA_INTRO_KEY = 'gestaohub.cockpitVoice.introPending';

export const GIA_INTRO_QUEUED_EVENT = 'cockpit-voice:intro-queued';

/** Agenda o tour de apresentação da Gia para a próxima vez que o Cockpit ficar livre do onboarding. */
export function queueGiaIntro() {
    if (typeof window === 'undefined') {
        return;
    }

    window.sessionStorage.setItem(GIA_INTRO_KEY, '1');
    window.dispatchEvent(new CustomEvent(GIA_INTRO_QUEUED_EVENT));
}

export function hasQueuedGiaIntro() {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.sessionStorage.getItem(GIA_INTRO_KEY) === '1';
}

export function clearQueuedGiaIntro() {
    if (typeof window === 'undefined') {
        return;
    }

    window.sessionStorage.removeItem(GIA_INTRO_KEY);
}
