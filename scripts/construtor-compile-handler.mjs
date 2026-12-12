import { mkdtempSync, mkdirSync, rmSync, writeFileSync } from 'fs';
import { tmpdir } from 'os';
import path from 'path';
import { bundleDirectoryWithStyles } from './construtor-preview-bundle.mjs';

/**
 * Compila o preview do Construtor fora da função web.
 * A função PHP só envia os arquivos gerados; o Node e o esbuild ficam aqui.
 */
export async function handler(event) {
    const files = event?.files;

    if (!files || typeof files !== 'object' || Array.isArray(files)) {
        return { valid: false, errors: ['Nenhum arquivo para compilar.'], bundle: null };
    }

    const entry = typeof event.entry === 'string' && event.entry !== '' ? event.entry : 'Page.tsx';
    const directory = mkdtempSync(path.join(tmpdir(), 'construtor-'));

    try {
        for (const [name, content] of Object.entries(files)) {
            if (typeof name !== 'string' || typeof content !== 'string' || !isSafeRelative(name)) {
                return { valid: false, errors: ['Caminho de arquivo inválido.'], bundle: null };
            }

            const target = path.join(directory, name);

            if (!target.startsWith(directory + path.sep) && target !== directory) {
                return { valid: false, errors: ['Caminho de arquivo inválido.'], bundle: null };
            }

            mkdirSync(path.dirname(target), { recursive: true });
            writeFileSync(target, content);
        }

        const bundle = await bundleDirectoryWithStyles(directory, entry);

        return { valid: true, errors: [], bundle };
    } catch (error) {
        return {
            valid: false,
            errors: [error instanceof Error ? error.message : String(error)],
            bundle: null,
        };
    } finally {
        rmSync(directory, { recursive: true, force: true });
    }
}

function isSafeRelative(name) {
    if (name === '' || name.startsWith('/') || name.includes('..') || name.includes('\\') || name.includes('\0')) {
        return false;
    }

    return true;
}
