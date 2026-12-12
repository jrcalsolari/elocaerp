#!/usr/bin/env node
import { existsSync, readdirSync, readFileSync, statSync } from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
import { buildSync } from 'esbuild';
import { createRequire } from 'module';

const require = createRequire(import.meta.url);

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.resolve(__dirname, '..');

function resolveEntry(dir, name) {
    const candidates = [name, name.replace(/\.tsx$/, '.jsx'), 'Page.jsx', 'Page.tsx'];

    for (const candidate of candidates) {
        const full = path.join(dir, candidate);

        try {
            if (statSync(full).isFile()) {
                return full;
            }
        } catch {
            // continue
        }
    }

    for (const file of readdirSync(dir)) {
        if (/^Page\.(t|j)sx$/.test(file)) {
            return path.join(dir, file);
        }
    }

    return null;
}

export function bundleDirectory(directory, entry = 'Page.jsx') {
    const resolved = resolveEntry(directory, entry);

    if (!resolved) {
        throw new Error('Page entry not found.');
    }

    const result = buildSync({
        absWorkingDir: projectRoot,
        entryPoints: [resolved],
        bundle: true,
        format: 'esm',
        platform: 'browser',
        jsx: 'automatic',
        write: false,
        alias: {
            '@': path.join(projectRoot, 'resources/js'),
            react: path.join(projectRoot, 'resources/js/construtor-preview/react-shim.js'),
            'react/jsx-runtime': path.join(projectRoot, 'resources/js/construtor-preview/jsx-shim.js'),
            'react/jsx-dev-runtime': path.join(projectRoot, 'resources/js/construtor-preview/jsx-dev-shim.js'),
            'react-dom': path.join(projectRoot, 'resources/js/construtor-preview/react-dom-shim.js'),
            'react-dom/client': path.join(projectRoot, 'resources/js/construtor-preview/react-dom-client-shim.js'),
            '@inertiajs/react': path.join(projectRoot, 'resources/js/construtor-preview/inertia-shim.js'),
        },
        loader: {
            '.jsx': 'jsx',
            '.tsx': 'tsx',
            '.js': 'js',
            '.ts': 'tsx',
        },
        define: {
            'process.env.NODE_ENV': '"production"',
        },
    });

    return result.outputFiles[0].text;
}

function collectSources(dir) {
    const sources = [];

    for (const entry of readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);

        if (entry.isDirectory()) {
            sources.push(...collectSources(full));
        } else if (/\.(t|j)sx?$/.test(entry.name) && entry.name !== 'PreviewRoot.tsx') {
            sources.push(readFileSync(full, 'utf8'));
        }
    }

    return sources;
}

const KIT_ROOT = path.join(projectRoot, 'resources/js');
const KIT_EXTENSIONS = ['', '.jsx', '.js', '.tsx', '.ts', '/index.jsx', '/index.js', '/index.tsx', '/index.ts'];
const MAX_KIT_FILES = 300;

function resolveKitFile(specifier, fromDir) {
    const base = specifier.startsWith('@/')
        ? path.join(KIT_ROOT, specifier.slice(2))
        : specifier.startsWith('.') && fromDir ? path.resolve(fromDir, specifier) : null;

    if (base === null || !base.startsWith(KIT_ROOT + path.sep)) {
        return null;
    }

    for (const extension of KIT_EXTENSIONS) {
        const candidate = base + extension;

        if (existsSync(candidate) && statSync(candidate).isFile()) {
            return candidate;
        }
    }

    return null;
}

/**
 * Classes dark: dos componentes do kit que a tela importa (@/Components/Metric, botões, tabelas...).
 * O CSS da tela é gerado só com as classes do código dela e entra com escopo depois do CSS do app:
 * se a tela usa bg-white, essa regra venceria o dark:bg-gray-900 do Metric e o cartão ficaria branco
 * com texto claro no tema escuro. Emitindo também as variantes dark do kit, elas voltam a vencer.
 */
function kitDarkClasses(sources) {
    const importPattern = /(?:from|import)\s*\(?\s*['"]([^'"]+)['"]/g;
    const queue = [];
    const seen = new Set();
    const tokens = new Set();
    const enqueue = (source, fromDir) => {
        for (const match of source.matchAll(importPattern)) {
            const file = resolveKitFile(match[1], fromDir);

            if (file && !seen.has(file)) {
                queue.push(file);
            }
        }
    };

    sources.forEach((source) => enqueue(source, null));

    while (queue.length > 0 && seen.size < MAX_KIT_FILES) {
        const file = queue.shift();

        if (seen.has(file)) {
            continue;
        }

        seen.add(file);
        const source = readFileSync(file, 'utf8');

        for (const token of source.match(/(?:[\w-]+:)*dark:[^\s'"`{}]+/g) ?? []) {
            tokens.add(token);
        }

        enqueue(source, path.dirname(file));
    }

    return [...tokens].join(' ');
}

/**
 * CSS das classes Tailwind usadas pela tela gerada. O CSS do app só contém as classes que
 * existiam no build; telas criadas depois usariam classes inexistentes e ficariam sem estilo.
 */
export async function pageStyles(directory) {
    try {
        const postcss = require('postcss');
        const tailwindcss = require('tailwindcss');
        const loadConfig = require('tailwindcss/loadConfig');
        const baseConfig = loadConfig(path.join(projectRoot, 'tailwind.config.js'));
        const sources = collectSources(directory);
        const pageRaw = sources.join('\n');

        if (pageRaw.trim() === '') {
            return '';
        }

        const raw = `${pageRaw}\n${kitDarkClasses(sources)}`;

        const result = await postcss([
            tailwindcss({
                ...baseConfig,
                content: [{ raw, extension: 'tsx' }],
                corePlugins: { ...(baseConfig.corePlugins ?? {}), preflight: false },
            }),
        ]).process('@tailwind components;\n@tailwind utilities;', { from: undefined });

        return result.css;
    } catch {
        return '';
    }
}

const PAGE_STYLE_SCOPE = '[data-construtor-page-root]';
const WIDTH_ONLY_MEDIA = /^\s*\(\s*(?:min|max)-width\s*:\s*[\d.]+(?:px|rem|em)\s*\)(?:\s+and\s+\(\s*(?:min|max)-width\s*:\s*[\d.]+(?:px|rem|em)\s*\))*\s*$/i;

/**
 * As utilities da tela entram sem @layer e, soltas no head, vencem o CSS do app
 * (ex.: .flex impede md:hidden e o shell reaparece dentro da aba). O escopo limita
 * a regra à tela gerada e aos modais que ela abre.
 */
export function scopePageCss(css) {
    const postcss = require('postcss');
    const root = postcss.parse(css);

    /**
     * Breakpoints da tela seguem a largura da raiz dela (container), não a da janela: na prévia
     * "Mobile" a moldura tem 390px numa janela larga, e @media mostraria o layout de desktop.
     */
    const resets = [];

    root.walkAtRules('media', (atRule) => {
        if (!WIDTH_ONLY_MEDIA.test(atRule.params)) {
            return;
        }

        atRule.name = 'container';
        const minWidth = atRule.params.match(/^\s*\(\s*min-width\s*:\s*([\d.]+)px\s*\)\s*$/i);

        if (!minWidth) {
            return;
        }

        /**
         * O CSS do app tem as mesmas classes responsivas em @media (largura da janela). Abaixo do
         * breakpoint do container elas são anuladas aqui; as regras base da tela vêm depois e vencem.
         */
        const reset = postcss.atRule({ name: 'container', params: `(max-width: ${Number(minWidth[1]) - 0.02}px)` });

        atRule.walkRules((rule) => {
            const clone = postcss.rule({ selectors: rule.selectors });
            rule.walkDecls((decl) => {
                if (!decl.prop.startsWith('--')) {
                    clone.append(postcss.decl({ prop: decl.prop, value: 'initial' }));
                }
            });

            if (clone.nodes.length > 0) {
                reset.append(clone);
            }
        });

        if (reset.nodes.length > 0) {
            resets.push(reset);
        }
    });

    root.prepend(...resets);

    root.walkRules((rule) => {
        const parentName = rule.parent?.type === 'atrule' ? rule.parent.name.toLowerCase() : '';

        if (parentName.endsWith('keyframes')) {
            return;
        }

        rule.selectors = rule.selectors.map((selector) => (
            selector.includes(PAGE_STYLE_SCOPE) ? selector : `${PAGE_STYLE_SCOPE} ${selector}`
        ));
    });

    return root.toString();
}

export function styleIdFor(css) {
    return `construtor-page-styles-${css.length}-${css.slice(-40).replace(/[^a-z0-9]/gi, '')}`;
}

export function styleInjectorSource(css) {
    const scoped = scopePageCss(css);

    if (!scoped.trim()) {
        return '';
    }

    const id = styleIdFor(scoped);

    return `export const __construtorPageStyleId = ${JSON.stringify(id)};\n`
        + `(() => {\n`
        + `if (typeof document === 'undefined') { return; }\n`
        + `const id = ${JSON.stringify(id)};\n`
        + `const css = ${JSON.stringify(scoped)};\n`
        + `const registry = (window.__construtorPageStyles = window.__construtorPageStyles || {});\n`
        + `registry[id] = (registry[id] || 0) + 1;\n`
        + `document.querySelectorAll('style[data-construtor="page"]').forEach((node) => {\n`
        + `  if (node.id !== id && !(registry[node.id] > 0)) { node.remove(); }\n`
        + `});\n`
        + `if (!document.getElementById(id)) {\n`
        + `  const style = document.createElement('style');\n`
        + `  style.id = id; style.setAttribute('data-construtor', 'page'); style.textContent = css;\n`
        + `  document.head.appendChild(style);\n`
        + `}\n`
        + `window.__releaseConstrutorPageStyles = window.__releaseConstrutorPageStyles || function release(styleId) {\n`
        + `  const users = window.__construtorPageStyles?.[styleId] ?? 0;\n`
        + `  if (users <= 1) {\n`
        + `    if (window.__construtorPageStyles) { delete window.__construtorPageStyles[styleId]; }\n`
        + `    document.getElementById(styleId)?.remove();\n`
        + `    return;\n`
        + `  }\n`
        + `  window.__construtorPageStyles[styleId] = users - 1;\n`
        + `};\n`
        + `})();\n`;
}

/**
 * Bundle da tela + CSS das classes que ela usa.
 */
export async function bundleDirectoryWithStyles(directory, entry = 'Page.jsx') {
    const bundle = bundleDirectory(directory, entry);

    return bundle + styleInjectorSource(await pageStyles(directory));
}

const invokedDirectly = process.argv[1]
    && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url);

if (invokedDirectly) {
    const tempDir = process.argv[2];
    const entryName = process.argv[3] ?? 'Page.jsx';

    if (!tempDir) {
        console.error('Usage: node construtor-preview-bundle.mjs <temp-dir> [entry-file]');
        process.exit(1);
    }

    try {
        process.stdout.write(await bundleDirectoryWithStyles(tempDir, entryName));
    } catch (error) {
        console.error(error instanceof Error ? error.message : String(error));
        process.exit(1);
    }
}
