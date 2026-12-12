/** Colar no Runtime.evaluate do browser (awaitPromise: true). */
(async () => {
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  const report = [];

  const clickExact = (text) => {
    const el = Array.from(document.querySelectorAll('*')).find((e) => e.textContent?.trim() === text);
    if (!el) {
      return false;
    }
    el.click();
    return true;
  };

  const clickTab = (label) => {
    const btn = Array.from(document.querySelectorAll('[role="button"]')).find((b) => b.textContent?.includes(label));
    if (btn) {
      btn.click();
      return true;
    }
    return clickExact(label);
  };

  const visibleMenuNoise = () => /GESTÃO NO CELULAR|Consultas rápidas/i.test(document.body.innerText) && /PartnerDetail|PartnersList|CommercialDocument|FinancialTitle|CreateClient|AreaDashboard|StockBalances|VisitsList|FieldDashboard|TeamPendings|TeamExpenses|TeamTickets|MapLive|NotificationsTab|HomeLauncher/i.test(document.title) === false;

  const record = (step, ok, detail = '') => {
    report.push({ step, ok, title: document.title, detail: detail.slice(0, 120) });
  };

  await wait(2500);

  // Tabs inferiores
  for (const tab of ['Início', 'Campo', 'Alertas', 'Conta']) {
    clickTab(tab);
    await wait(800);
    record(`Tab: ${tab}`, document.title !== 'undefined' && document.title.length > 0, document.title);
  }

  clickTab('Conta');
  await wait(600);

  const menuLinks = [
    ['Painel geral (Início)', /HomeLauncher/],
    ['Clientes', /AreaDashboard/],
    ['Orçamentos', /AreaDashboard/],
    ['Vendas', /AreaDashboard/],
    ['Locações', /AreaDashboard/],
    ['Chamados', /AreaDashboard/],
    ['Financeiro', /AreaDashboard/],
    ['Operação', /AreaDashboard/],
    ['Lista de clientes', /PartnersList/],
    ['Lista de leads', /PartnersList/],
    ['Orçamentos (lista)', /CommercialDocumentsList/],
    ['Vendas (lista)', /CommercialDocumentsList/],
    ['Locações (lista)', /CommercialDocumentsList/],
    ['Chamados (lista)', /CommercialDocumentsList/],
    ['Contas a receber', /FinancialTitlesList/],
    ['Contas a pagar', /FinancialTitlesList/],
    ['Saldos de estoque', /StockBalancesList/],
    ['Novo cliente', /CreateClient/],
    ['Novo orçamento', /CreateQuotation/],
    ['Nova venda', /CreateSimpleCommercial/],
    ['Nova locação', /CreateSimpleCommercial/],
    ['Novo chamado', /CreateTicket/],
    ['Painel de campo', /FieldDashboard|SummaryTab/],
    ['Nova visita', /CreateVisit/],
    ['Despacho de hoje', /VisitsList/],
    ['Mapa ao vivo', /MapLive/],
    ['Pendências da equipe', /TeamPendings/],
    ['Despesas da equipe', /TeamExpenses/],
    ['Chamados em campo', /TeamTickets/],
  ];

  for (const [label, expectRe] of menuLinks) {
    clickTab('Conta');
    await wait(500);
    const clicked = clickExact(label);
    await wait(1200);
    const ok = clicked && expectRe.test(document.title);
    record(`Menu → ${label}`, ok, clicked ? document.title : 'link não encontrado');
  }

  // Lista → detalhe → voltar
  const listDetailFlows = [
    ['Lista de clientes', 'Cliente Pedido Aberto', /PartnerDetail/],
    ['Orçamentos (lista)', 'ORC-', /CommercialDocumentDetail/],
    ['Contas a receber', null, /FinancialTitleDetail/],
  ];

  for (const [menuLabel, rowMatch, detailRe] of listDetailFlows) {
    clickTab('Conta');
    await wait(400);
    clickExact(menuLabel);
    await wait(1200);
    let rowClicked = false;
    if (rowMatch === null) {
      const row = Array.from(document.querySelectorAll('*')).find(
        (e) => e.children.length === 0 && e.textContent && /R\$/.test(e.textContent) && e.textContent.length < 80,
      );
      if (row?.parentElement) {
        row.parentElement.click();
        rowClicked = true;
      }
    } else if (typeof rowMatch === 'string' && rowMatch.length > 0) {
      const row = Array.from(document.querySelectorAll('*')).find(
        (e) => e.textContent?.includes(rowMatch) && e.textContent.length < 120,
      );
      if (row) {
        row.click();
        rowClicked = true;
      }
    }
    await wait(1200);
    const detailOk = detailRe.test(document.title);
    record(`Detalhe: ${menuLabel}`, rowClicked && detailOk, document.title);
    clickExact('Voltar');
    await wait(800);
    record(`Voltar: ${menuLabel}`, !detailRe.test(document.title), document.title);
  }

  // Formulários: botão voltar
  clickTab('Conta');
  await wait(400);
  clickExact('Novo cliente');
  await wait(800);
  clickExact('Voltar');
  await wait(600);
  record('CreateClient Voltar', /CreateClient|HomeLauncher|MenuTab|PartnersList/.test(document.title) === false || document.title !== 'CreateClient', document.title);

  return { report, failures: report.filter((r) => !r.ok) };
})();
