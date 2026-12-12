#!/usr/bin/env node
/**
 * E2E manual/automation: envia XMLs reais ao Implanter Agent como usuário.
 * Uso: node scripts/e2e/activation-corpus-upload.mjs [--limit=5]
 */
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const repoRoot = path.resolve(__dirname, '../..');
const corpusDir = path.join(repoRoot, 'tests/fixtures/nfe/local-corpus');

const limitArg = process.argv.find((a) => a.startsWith('--limit='));
const limit = limitArg ? Number(limitArg.split('=')[1]) : 5;

if (!fs.existsSync(corpusDir)) {
    console.error(`Corpus não encontrado: ${corpusDir}`);
    process.exit(1);
}

const xmlPaths = fs
    .readdirSync(corpusDir)
    .filter((name) => name.endsWith('.xml') && !name.includes('Zone.Identifier'))
    .sort()
    .slice(0, limit)
    .map((name) => path.join(corpusDir, name));

if (xmlPaths.length === 0) {
    console.error('Nenhum XML no corpus.');
    process.exit(1);
}

const baseUrl = process.env.E2E_BASE_URL ?? 'http://demo.localhost';
const email = process.env.E2E_EMAIL ?? 'admin@gestaohub.test';
const password = process.env.E2E_PASSWORD ?? 'password';

const launchOptions = { headless: process.env.HEADED !== '1' };
if (process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH) {
    launchOptions.executablePath = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH;
} else {
    launchOptions.channel = 'chrome';
}

const browser = await chromium.launch(launchOptions);
const page = await browser.newPage();

page.on('response', (response) => {
    if (response.url().includes('activation') && response.status() >= 400) {
        console.warn('HTTP', response.status(), response.url());
    }
});

await page.goto(`${baseUrl}/login`, { waitUntil: 'networkidle' });
await page.getByRole('textbox', { name: 'E-mail' }).fill(email);
await page.getByRole('textbox', { name: 'Senha' }).fill(password);
await page.getByRole('button', { name: 'Entrar', exact: true }).click();
await page.waitForURL(/cockpit|platform|dashboard/i, { timeout: 60_000 });

await page.goto(`${baseUrl}/platform/activation`, { waitUntil: 'networkidle' });

const projectName = `E2E Playwright ${new Date().toISOString().slice(0, 16)}`;
await page.getByRole('button', { name: 'Novo projeto' }).click();
await page.getByLabel('Nome').fill(projectName);
await page.getByRole('button', { name: 'Criar projeto' }).click();
await page.waitForURL(/project=/, { timeout: 30_000 });

await page.locator('nav[aria-label="Abas do módulo"]').getByRole('button', { name: 'Arquivos' }).click();
await page.locator('input[type="file"]').setInputFiles(xmlPaths);
await page.getByRole('button', { name: 'Enviar e processar' }).click();

await page.waitForLoadState('networkidle');
await page.waitForTimeout(3000);

const fileItems = await page.locator('ul.divide-y > li').allTextContents();
const effected = fileItems.filter((t) => /Efetivad|efetivad/i.test(t)).length;
const errors = fileItems.filter((t) => /Erro|error|falha/i.test(t)).length;

console.log(JSON.stringify({
    project: projectName,
    uploaded: xmlPaths.length,
    fileRows: fileItems.length,
    effected,
    errors,
    sample: fileItems.slice(0, 3),
}, null, 2));

await page.locator('nav[aria-label="Abas do módulo"]').getByRole('button', { name: 'Propostas' }).click();
await page.waitForTimeout(1000);
const proposalsText = await page.locator('main').innerText();
const hasProposals = /parceiro|produto|comercial/i.test(proposalsText);

console.log('proposals_visible:', hasProposals);

if (effected < Math.ceil(xmlPaths.length * 0.8)) {
    console.error('Menos de 80% efetivados — veja a aba Arquivos no browser.');
    await browser.close();
    process.exit(1);
}

await browser.close();
process.exit(0);