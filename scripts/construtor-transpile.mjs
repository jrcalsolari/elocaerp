#!/usr/bin/env node
import { readFileSync, writeFileSync } from 'fs';
import { transformSync } from '@babel/core';
import { buildSync } from 'esbuild';

const entry = process.argv[2];

if (!entry) {
    console.error('Usage: node construtor-transpile.mjs <entry-file>');
    process.exit(1);
}

const code = readFileSync(entry, 'utf8');
const jsx = transformSync(code, {
    filename: entry,
    presets: [['@babel/preset-react', { runtime: 'automatic' }]],
}).code;

const tempEntry = entry.replace(/\.jsx?$/, '.bundled.jsx');
writeFileSync(tempEntry, jsx);

try {
    const result = buildSync({
        entryPoints: [tempEntry],
        bundle: true,
        format: 'esm',
        write: false,
        platform: 'browser',
        jsx: 'automatic',
        external: ['react', 'react/jsx-runtime'],
    });

    process.stdout.write(result.outputFiles[0].text);
} catch (error) {
    console.error(error.message || String(error));
    process.exit(1);
}
