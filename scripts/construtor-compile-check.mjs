#!/usr/bin/env node
import { readFileSync } from 'fs';
import { transformSync } from '@babel/core';

const entry = process.argv[2];

if (!entry) {
    console.error('Usage: node construtor-compile-check.mjs <entry-file>');
    process.exit(1);
}

try {
    const code = readFileSync(entry, 'utf8');
    transformSync(code, {
        filename: entry,
        presets: [['@babel/preset-react', { runtime: 'automatic' }]],
    });
    process.exit(0);
} catch (error) {
    console.error(error.message || String(error));
    process.exit(1);
}
