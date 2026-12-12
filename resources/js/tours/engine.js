import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { queryTour } from '@/tours/selectors';

let activeDriver = null;
let tourBadge = '';
let tourMandatory = false;
/** @type {Array<Record<string, unknown>>} */
let activeTourSteps = [];

function isDarkMode() {
    return document.documentElement.classList.contains('dark');
}

function getPopoverRoot(popover) {
    return popover?.wrapper ?? popover;
}

function resolveStepElement(step) {
    if (!step?.element) {
        return null;
    }

    if (typeof step.element === 'function') {
        return step.element() ?? null;
    }

    if (typeof step.element === 'string') {
        return queryTour(step.element);
    }

    return step.element ?? null;
}

function wrapElementResolver(step) {
    const { onBeforeHighlight, element } = step;

    const runBefore = () => {
        onBeforeHighlight?.();
    };

    if (typeof element === 'function') {
        return () => {
            runBefore();

            return element() ?? null;
        };
    }

    if (typeof element === 'string') {
        return () => {
            runBefore();

            return queryTour(element);
        };
    }

    return element;
}

function normalizeSteps(steps) {
    return steps.map((step) => {
        if (!step.onBeforeHighlight && typeof step.element !== 'string') {
            return step;
        }

        const { onBeforeHighlight: _before, ...rest } = step;

        if (!step.element) {
            return { ...rest, onBeforeHighlight: _before };
        }

        return {
            ...rest,
            element: wrapElementResolver(step),
        };
    });
}

function syncProgressLabel(root, { state }) {
    const progressHost = root.querySelector('.gh-tour-progress');
    const driverProgress = root.querySelector('.driver-popover-progress-text');
    if (!progressHost) {
        return;
    }

    const current = (state.activeIndex ?? 0) + 1;
    const total = activeTourSteps.length || state.steps?.length || 0;
    const label = driverProgress?.textContent?.trim() || `${current} de ${total}`;

    progressHost.replaceChildren();

    const bar = document.createElement('div');
    bar.className = 'gh-tour-progress-bar';
    bar.setAttribute('role', 'progressbar');
    bar.setAttribute('aria-valuemin', '1');
    bar.setAttribute('aria-valuemax', String(total));
    bar.setAttribute('aria-valuenow', String(current));
    bar.setAttribute('aria-label', `Passo ${label}`);

    for (let index = 1; index <= total; index += 1) {
        const segment = document.createElement('span');
        segment.className = index < current
            ? 'gh-tour-progress-segment is-done'
            : index === current
                ? 'gh-tour-progress-segment is-current'
                : 'gh-tour-progress-segment';
        bar.appendChild(segment);
    }

    const text = document.createElement('span');
    text.className = 'gh-tour-progress-text';
    text.textContent = label;

    progressHost.append(bar, text);
}

const TOUR_ACCENTS = new Set(['violet', 'fuchsia', 'sky']);

function el(tag, className, text) {
    const node = document.createElement(tag);

    if (className) {
        node.className = className;
    }

    if (text) {
        node.textContent = text;
    }

    return node;
}

function icon(name) {
    const node = el('i', `fa-solid fa-${name}`);
    node.setAttribute('aria-hidden', 'true');

    return node;
}

/** Os mesmos impactos da apresentação principal, em três cartões curtos abaixo do texto da capa. */
function renderImpacts(impacts) {
    const list = el('ul', 'gh-tour-impacts');

    impacts.slice(0, 3).forEach((impact) => {
        const item = el('li', 'gh-tour-impact');
        const badge = el('span', 'gh-tour-impact-icon');
        badge.appendChild(icon(impact.icon));
        const body = el('span', 'gh-tour-impact-body');
        body.append(el('strong', 'gh-tour-impact-value', impact.value), el('span', 'gh-tour-impact-label', impact.label));
        item.append(badge, body);
        list.appendChild(item);
    });

    return list;
}

/** "Como funciona": passos numerados ligados por conectores, na cor da ferramenta. */
function renderFlow(flow) {
    const wrap = el('div', 'gh-tour-flow');
    wrap.append(el('p', 'gh-tour-flow-eyebrow', flow.eyebrow ?? 'Como funciona'));

    const list = el('ol', 'gh-tour-flow-steps');
    flow.steps.forEach((flowStep, index) => {
        const item = el('li', 'gh-tour-flow-step');
        item.style.setProperty('--gh-tour-flow-delay', `${index * 70}ms`);
        const badge = el('span', 'gh-tour-flow-icon');
        badge.append(icon(flowStep.icon), el('span', 'gh-tour-flow-number', String(index + 1)));
        item.append(badge, el('p', 'gh-tour-flow-title', flowStep.title), el('p', 'gh-tour-flow-text', flowStep.text));
        list.appendChild(item);
    });
    wrap.appendChild(list);

    if (flow.trust) {
        const trust = el('p', 'gh-tour-flow-trust');
        trust.append(icon('shield-halved'), el('span', null, flow.trust));
        wrap.appendChild(trust);
    }

    return wrap;
}

function applyStepIllustration(root, step) {
    root.querySelectorAll('.gh-tour-marketing-hero, .gh-tour-diagram, .gh-tour-marketing-eyebrow, .gh-tour-impacts, .gh-tour-flow')
        .forEach((node) => node.remove());
    root.classList.remove('gestaohub-tour--marketing', 'gestaohub-tour--diagram', 'gestaohub-tour--flow');
    TOUR_ACCENTS.forEach((accent) => root.classList.remove(`gestaohub-tour--accent-${accent}`));

    const marketing = step?.marketing;
    const diagram = step?.diagram;
    const flow = step?.flow;
    const accent = marketing?.accent ?? flow?.accent;

    if (TOUR_ACCENTS.has(accent)) {
        root.classList.add(`gestaohub-tour--accent-${accent}`);
    }

    if (flow?.steps?.length) {
        root.classList.add('gestaohub-tour--flow');
        const description = root.querySelector('.driver-popover-description');

        if (description) {
            description.after(renderFlow(flow));
        } else {
            root.appendChild(renderFlow(flow));
        }

        return;
    }

    if (marketing?.imageUrl) {
        root.classList.add('gestaohub-tour--marketing');

        const hero = document.createElement('div');
        hero.className = 'gh-tour-marketing-hero';

        const img = document.createElement('img');
        img.className = 'gh-tour-marketing-hero-img';
        img.src = marketing.imageUrl;
        img.alt = '';
        img.decoding = 'async';
        hero.appendChild(img);

        /** Selo sobre a imagem, como na apresentação principal (não solto entre a foto e o título). */
        if (marketing.eyebrow) {
            const eyebrow = el('span', 'gh-tour-marketing-eyebrow');
            if (marketing.icon) {
                eyebrow.appendChild(icon(marketing.icon));
            }
            eyebrow.appendChild(el('span', null, marketing.eyebrow));
            hero.appendChild(eyebrow);
        }

        const title = root.querySelector('.driver-popover-title');
        if (title) {
            title.before(hero);
        } else {
            root.prepend(hero);
        }

        if (marketing.impacts?.length) {
            const description = root.querySelector('.driver-popover-description');
            description?.after(renderImpacts(marketing.impacts));
        }

        return;
    }

    if (diagram?.imageUrl) {
        root.classList.add('gestaohub-tour--diagram');

        const wrap = document.createElement('div');
        wrap.className = 'gh-tour-diagram';

        const img = document.createElement('img');
        img.className = 'gh-tour-diagram-img';
        img.src = diagram.imageUrl;
        img.alt = diagram.alt ?? '';
        img.decoding = 'async';
        wrap.appendChild(img);

        const title = root.querySelector('.driver-popover-title');
        if (title) {
            title.before(wrap);
        } else {
            root.prepend(wrap);
        }
    }
}

function enhancePopover(popoverDom, { state }) {
    const root = getPopoverRoot(popoverDom);
    if (!root) {
        return;
    }

    const step = activeTourSteps[state.activeIndex ?? 0];
    applyStepIllustration(root, step);

    if (!root.querySelector('.gh-tour-accent')) {
        const accent = document.createElement('div');
        accent.className = 'gh-tour-accent';
        accent.setAttribute('aria-hidden', 'true');
        root.prepend(accent);
    }

    const illustrated = Boolean(step?.marketing || step?.flow);
    root.querySelector('.gh-tour-badge')?.remove();

    if (tourBadge && !illustrated) {
        const badge = document.createElement('div');
        badge.className = 'gh-tour-badge';
        badge.textContent = tourBadge;
        const title = root.querySelector('.driver-popover-title');
        if (title) {
            title.before(badge);
        } else {
            root.prepend(badge);
        }
    }

    if (!root.querySelector('.gh-tour-progress')) {
        const progress = document.createElement('div');
        progress.className = 'gh-tour-progress';
        const footer = root.querySelector('.driver-popover-footer');
        if (footer) {
            footer.before(progress);
        }
    }

    const injectSkip = () => {
        if (tourMandatory) {
            root.querySelector('.gh-tour-skip')?.remove();

            return false;
        }

        const footer = root.querySelector('.driver-popover-footer');
        if (!footer || footer.querySelector('.gh-tour-skip')) {
            return Boolean(footer?.querySelector('.gh-tour-skip'));
        }

        const skip = document.createElement('button');
        skip.type = 'button';
        skip.className = 'gh-tour-skip';
        skip.textContent = 'Pular tour';
        skip.addEventListener('click', () => {
            activeDriver?.destroy();
        });
        footer.prepend(skip);

        return true;
    };

    if (!injectSkip()) {
        requestAnimationFrame(() => {
            if (!injectSkip()) {
                requestAnimationFrame(injectSkip);
            }
        });
    }

    syncProgressLabel(root, { state });
}

export function destroyTour() {
    if (activeDriver) {
        activeDriver.destroy();
        activeDriver = null;
    }
}

export function isTourActive() {
    return Boolean(activeDriver);
}

export function filterResolvableSteps(steps) {
    return steps.filter((step) => {
        if (!step.element) {
            return true;
        }

        if (step.onBeforeHighlight) {
            return true;
        }

        return Boolean(resolveStepElement(step));
    });
}

export function startTour(steps, { badge = '', mandatory = false } = {}) {
    destroyTour();

    const resolvedSteps = normalizeSteps(filterResolvableSteps(steps));
    if (!resolvedSteps.length) {
        return false;
    }

    activeTourSteps = resolvedSteps;
    tourBadge = badge;
    tourMandatory = mandatory;

    const driverObj = driver({
        animate: true,
        smoothScroll: true,
        allowClose: !mandatory,
        overlayClickBehavior: mandatory ? 'none' : 'close',
        allowKeyboardControl: true,
        showProgress: true,
        progressText: '{{current}} de {{total}}',
        popoverClass: 'gestaohub-tour',
        popoverOffset: 12,
        stagePadding: 6,
        stageRadius: 8,
        overlayOpacity: isDarkMode() ? 0.4 : 0.3,
        overlayColor: isDarkMode() ? '#020617' : '#0f172a',
        nextBtnText: 'Próximo <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>',
        prevBtnText: '<i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Anterior',
        doneBtnText: 'Concluir <i class="fa-solid fa-check" aria-hidden="true"></i>',
        showButtons: ['previous', 'next', 'close'],
        skipMissingElement: true,
        waitForElement: 1500,
        steps: resolvedSteps,
        onPopoverRender: (popoverDom, opts) => {
            enhancePopover(popoverDom, opts);
        },
        onHighlighted: (element) => {
            element?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
        },
        onDestroyed: () => {
            activeDriver = null;
            tourBadge = '';
            tourMandatory = false;
            activeTourSteps = [];
            window.dispatchEvent(new CustomEvent('gestaohub:tour-closed'));
        },
    });

    activeDriver = driverObj;
    window.dispatchEvent(new CustomEvent('gestaohub:tour-started'));
    driverObj.drive();

    return true;
}
