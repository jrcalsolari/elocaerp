import '../../css/site.css';
import { mountAgentNetwork } from './agentNetwork';

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const TENANT_STORAGE_KEY = 'gestaohub-site-tenant';
const THEME_STORAGE_KEY = 'gestaohub-site-theme';

/** Tema escuro é o padrão; a escolha do visitante fica salva no navegador. */
function initThemeToggle() {
    const root = document.documentElement;
    const meta = document.querySelector('meta[name="theme-color"]');

    document.querySelectorAll('[data-theme-toggle]').forEach((button) =>
        button.addEventListener('click', () => {
            const dark = !root.classList.contains('dark');
            root.classList.toggle('dark', dark);
            meta?.setAttribute('content', dark ? '#040814' : '#f7f9fd');
            try {
                window.localStorage.setItem(THEME_STORAGE_KEY, dark ? 'dark' : 'light');
            } catch {
                // navegação privada: segue sem persistir
            }
        }),
    );
}

function initHeroCanvas() {
    const canvas = document.querySelector('[data-agent-network]');
    if (canvas) {
        mountAgentNetwork(canvas, { centerX: 0.74, centerY: 0.52, radius: 0.36 });
    }
}

function initNav() {
    const nav = document.querySelector('[data-site-nav]');
    const toggle = document.querySelector('[data-mobile-toggle]');
    const panel = document.querySelector('[data-mobile-panel]');

    const onScroll = () => nav?.classList.toggle('is-scrolled', window.scrollY > 12);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    toggle?.addEventListener('click', () => {
        const open = panel.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', String(open));
        document.body.classList.toggle('overflow-hidden', open);
    });

    panel?.querySelectorAll('a').forEach((link) =>
        link.addEventListener('click', () => {
            panel.classList.remove('is-open');
            toggle?.setAttribute('aria-expanded', 'false');
            document.body.classList.remove('overflow-hidden');
        }),
    );
}

function initReveal() {
    const items = document.querySelectorAll('[data-reveal]');
    if (reduceMotion || !('IntersectionObserver' in window)) {
        items.forEach((el) => el.classList.add('is-visible'));
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        },
        { rootMargin: '0px 0px -10% 0px', threshold: 0.12 },
    );
    items.forEach((el) => observer.observe(el));
}

function initSpotlight() {
    document.querySelectorAll('[data-spotlight]').forEach((card) => {
        card.addEventListener('pointermove', (event) => {
            const rect = card.getBoundingClientRect();
            card.style.setProperty('--mx', `${event.clientX - rect.left}px`);
            card.style.setProperty('--my', `${event.clientY - rect.top}px`);
        });
    });
}

const wait = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));

/**
 * Console do copiloto no hero: digita o pedido, mostra o raciocínio do agente,
 * o resultado, a ação pendente de aprovação e a confirmação — em loop.
 */
function initCopilotConsole() {
    const root = document.querySelector('[data-copilot]');
    if (!root) {
        return;
    }

    const prompt = root.querySelector('[data-copilot-prompt]');
    const steps = [...root.querySelectorAll('[data-copilot-step]')];
    const approve = root.querySelector('[data-copilot-approve]');
    const fullText = prompt.dataset.text;

    const showAll = () => {
        prompt.textContent = fullText;
        steps.forEach((step) => step.classList.add('is-shown'));
    };

    if (reduceMotion) {
        showAll();
        return;
    }

    let inView = true;
    new IntersectionObserver(([entry]) => {
        inView = entry.isIntersecting;
    }).observe(root);

    const run = async () => {
        while (true) {
            if (!inView || document.hidden) {
                await wait(600);
                continue;
            }

            root.classList.remove('is-approved');
            steps.forEach((step) => step.classList.remove('is-shown', 'is-done'));
            prompt.textContent = '';
            root.classList.add('is-typing');

            for (let i = 1; i <= fullText.length; i += 1) {
                prompt.textContent = fullText.slice(0, i);
                await wait(22 + Math.random() * 30);
            }
            root.classList.remove('is-typing');
            await wait(500);

            for (const step of steps) {
                step.classList.add('is-shown');
                await wait(Number(step.dataset.delay || 700));
                step.classList.add('is-done');
            }

            approve?.classList.add('is-pressing');
            await wait(900);
            approve?.classList.remove('is-pressing');
            root.classList.add('is-approved');
            await wait(4200);
        }
    };

    run();
}

function initTenantDialog() {
    const dialog = document.querySelector('[data-tenant-dialog]');
    if (!dialog) {
        return;
    }

    const form = dialog.querySelector('form');
    const input = dialog.querySelector('input[name="tenant"]');
    const error = dialog.querySelector('[data-tenant-error]');
    const lastTenant = dialog.querySelector('[data-tenant-last]');
    const suffix = dialog.dataset.suffix;

    const tenantUrl = (slug) => {
        const port = window.location.port ? `:${window.location.port}` : '';
        return `${window.location.protocol}//${slug}.${suffix}${port}/login`;
    };

    const stored = window.localStorage.getItem(TENANT_STORAGE_KEY);
    if (stored && lastTenant) {
        lastTenant.hidden = false;
        lastTenant.querySelector('[data-tenant-last-name]').textContent = `${stored}.${suffix}`;
        lastTenant.addEventListener('click', () => {
            window.location.href = tenantUrl(stored);
        });
    }

    document.querySelectorAll('[data-open-tenant]').forEach((trigger) =>
        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            dialog.showModal();
            input.focus();
        }),
    );

    dialog.querySelectorAll('[data-close-tenant]').forEach((button) =>
        button.addEventListener('click', () => dialog.close()),
    );

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    input.addEventListener('input', () => {
        input.value = input.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
        error.hidden = true;
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const slug = input.value.trim();
        if (!/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(slug)) {
            error.hidden = false;
            input.focus();
            return;
        }
        window.localStorage.setItem(TENANT_STORAGE_KEY, slug);
        window.location.href = tenantUrl(slug);
    });
}

initThemeToggle();
initHeroCanvas();
initNav();
initReveal();
initSpotlight();
initCopilotConsole();
initTenantDialog();
