#!/usr/bin/env node
/**
 * Browser QA — todos os relatórios do Report Hub.
 * Usage: node scripts/report-hub-browser-qa.mjs
 *
 * Mantenha REPORTS alinhado a `ReportCatalog::all()` (66 ids).
 */

import { chromium } from 'playwright';

const BASE = process.env.APP_URL || 'http://localhost';
const EMAIL = 'admin@gestaohub.test';
const PASSWORD = 'password';

const REPORTS = `cadastros.clientes
cadastros.aniversariantes
cadastros.funcionarios
cadastros.fornecedores
cadastros.transportadoras
cadastros.leads
cadastros.representantes
cadastros.produtos
cadastros.servicos
vendas.vendas
vendas.pdv
vendas.trocas
vendas.produtos_vendidos
vendas.devolucoes
vendas.produtos_devolvidos
vendas.servicos_prestados
vendas.clientes_mais_compram
vendas.comissao_venda
vendas.comissao_produto
vendas.comissao_servico
vendas.orcamentos
vendas.propostas
vendas.negociacoes
vendas.assinaturas
vendas.abc_produtos
vendas.abc_clientes
os.ordens
os.equipamentos
os.situacao_tempo
os.comissao_vendedores
os.comissao_tecnicos
estoque.saldo
estoque.inventario
estoque.movimentacoes
estoque.transferencias
estoque.cotacoes
estoque.compras
estoque.produtos_comprados
estoque.servicos_contratados
estoque.equipamentos
estoque.abc_produtos
financeiro.extrato
financeiro.contas_pagar
financeiro.contas_receber
financeiro.centro_custos
financeiro.comissao_vendedores
financeiro.plano_contas
financeiro.contas_bancarias
financeiro.baixas
financeiro.boletos
contratos.locacoes_clientes
contratos.produtos_locados
contratos.servicos_locados
contratos.equipamentos_locados
contratos.devolucoes_produtos
contratos.envios
contratos.vistorias
contratos.reservas
contratos.faturamento
contratos.comissao_vendedores
fiscal.nfe
fiscal.nfce
fiscal.nfse
atendimentos.chamados
atendimentos.situacao_tempo
logs.sistema`.trim().split('\n');

const NO_PERIOD = new Set([
  'cadastros.clientes',
  'cadastros.funcionarios',
  'cadastros.fornecedores',
  'cadastros.transportadoras',
  'cadastros.leads',
  'cadastros.representantes',
  'cadastros.produtos',
  'cadastros.servicos',
  'estoque.saldo',
]);

function buildUrl(id) {
  const params = new URLSearchParams({ _modal: 'report', _record: id });
  if (id === 'cadastros.aniversariantes') {
    params.set('birth_month', '9');
  } else if (!NO_PERIOD.has(id)) {
    params.set('date_from', '2020-01-01');
    params.set('date_to', '2030-12-31');
  }
  return `${BASE}/platform/report-hub?${params}`;
}

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage();

await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
await page.waitForSelector('#email, input[name="email"]', { timeout: 20000 });
await page.fill('#email, input[name="email"]', EMAIL);
await page.fill('#password, input[name="password"]', PASSWORD);
await page.getByRole('button', { name: /log in/i }).click();
await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 30000 });

const results = [];

for (const id of REPORTS) {
  const url = buildUrl(id);
  try {
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 });
    await page.waitForSelector('h1', { timeout: 20000 });
    await page.waitForTimeout(1200);

    const data = await page.evaluate(() => {
      const h1 = document.querySelector('h1')?.textContent?.trim() ?? '';
      const buttons = [...document.querySelectorAll('button')].map((b) => b.textContent?.trim());
      const totalEls = [...document.querySelectorAll('p')].filter((p) => /^\d+$/.test(p.textContent?.trim() ?? ''));
      const total = totalEls[0]?.textContent?.trim() ?? null;
      const hasExport = buttons.some((b) => b?.includes('Exportar'));
      const hasPrint = buttons.some((b) => b?.includes('Imprimir'));
      const hasPeriod = buttons.includes('Hoje');
      const hasSearch = !!document.querySelector('input[placeholder*="Buscar"]');
      const hasMonth = !!document.querySelector('select');
      const hasTable = document.querySelector('table') !== null || total !== null;
      return { h1, hasExport, hasPrint, total, hasPeriod, hasSearch, hasMonth, hasTable, broken: !h1 || h1 === 'Relatório' || h1 === 'Hub de relatórios' };
    });

    const ok = !data.broken && data.hasExport && data.hasPrint && data.hasTable;
    results.push({ id, ok, ...data });
    console.log(`${ok ? 'OK' : 'FAIL'}  ${id} — ${data.h1} (${data.total ?? '?'} registros)`);
  } catch (err) {
    results.push({ id, ok: false, error: String(err) });
    console.log(`FAIL  ${id} — ${err.message}`);
  }
}

// Export menu + print preview spot checks
for (const spotId of ['cadastros.clientes', 'financeiro.extrato', 'os.ordens', 'estoque.equipamentos', 'vendas.propostas']) {
  try {
    await page.goto(buildUrl(spotId), { waitUntil: 'domcontentloaded', timeout: 45000 });
    await page.waitForSelector('h1', { timeout: 20000 });
    await page.waitForTimeout(800);
    await page.locator('button:has-text("Exportar")').first().click({ timeout: 10000 });
    const excel = await page.locator('text=Excel').count();
    const pdf = await page.locator('text=PDF').count();
    console.log(`SPOT export ${spotId}: excel=${excel > 0} pdf=${pdf > 0}`);

    await page.goto(buildUrl(spotId), { waitUntil: 'domcontentloaded', timeout: 45000 });
    await page.waitForSelector('h1', { timeout: 20000 });
    await page.waitForTimeout(800);
    await page.locator('button:has-text("Imprimir")').first().click({ timeout: 10000 });
    await page.waitForTimeout(1500);
    const iframe = await page.locator('iframe').count();
    console.log(`SPOT print ${spotId}: iframe=${iframe > 0}`);
  } catch (err) {
    console.log(`SPOT FAIL ${spotId}: ${err.message}`);
  }
}

const passed = results.filter((r) => r.ok).length;
const failed = results.filter((r) => !r.ok);

console.log(`\nBrowser: ${passed}/${REPORTS.length} OK`);
if (failed.length) {
  console.log('Falhas:', failed.map((f) => `${f.id} (${f.h1 ?? f.error ?? '?'})`).join(', '));
  process.exit(1);
}

await browser.close();
process.exit(0);
