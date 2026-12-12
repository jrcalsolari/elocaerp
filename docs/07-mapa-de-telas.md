# Mapa de telas

Padrão geral: **Lista → overlay (create/edit/show) → Ações contextuais no painel**. Navegação pelo menu abre ou foca **aba de workspace** no topo — não substitui a tela inteira.

**Locação:** create enxuto (`RentalQuickForm`) + painel da locação como centro de comando (Enviar, Retornar, Gerar cobrança, Vistoriar).

---

## Shell da aplicação

```
┌─────────────────────────────────────────────────────────────┐
│ Sidebar          │  WorkspaceTabBar (abas abertas)         │
│                  ├─────────────────────────────────────────┤
│ • Início         │  Header (opcional)                       │
│ • Parceiros      ├─────────────────────────────────────────┤
│ • …              │  Conteúdo da aba ativa                   │
│                  │                                          │
│ Usuário / Sair   │                                          │
└─────────────────────────────────────────────────────────────┘
```

### Sidebar (Onda 0)

| Item | Rota | Aba | Fechável |
|------|------|-----|----------|
| Início | `/cockpit` | Cockpit | Não |
| Parceiros | `/partners` | Parceiros | Sim |

Itens futuros seguem o mesmo padrão: clique abre/foca aba; abas fecháveis persistem em `sessionStorage` até fechar ou encerrar sessão.

### WorkspaceTabBar

- Visível em todas telas autenticadas
- Multitarefa: ex. Cockpit + Locação #42 + Parceiro João
- Aba Cockpit/Início não fechável (home)
- Scroll horizontal quando muitas abas abertas

---

## Módulos planejados

| Módulo | Telas | Padrão UX |
|--------|-------|-----------|
| **Cockpit** | Dashboard geral + widgets por perfil | KPIs clicáveis → lista filtrada |
| **Parceiros** | Lista por papel, detalhe (dados, contatos, endereços, timeline, docs) | Menu único + abas internas |
| **Comercial** | Negociações, Propostas, Locações, Contratos | Wizards |
| **Produtos** | Produtos (`products.*`), Serviços (`services.*`), Bens, Categorias, Kits | Formulário multi-aba |
| **Estoque** | Posição, Movimentações, Ajustes, Transferências, Histórico | Listagens TQL |
| **Disponibilidade** | Consulta, Calendário, Conflitos | Visões dia/semana/mês/linha do tempo |
| **Operações** | Separações, Envios, Retornos, Vistorias, Manutenção, **Chamados**, Agenda | Wizards + checklist; chamados em modal fullscreen estilo orçamento |
| **Financeiro** | A Receber, A Pagar, Fluxo, DRE, Boletos | Listagens + baixa |
| **Fiscal** | Grupos tributação, Naturezas, Atividades, NF stub, Simulador | Formulários 6 abas |
| **Relatórios** | Hubs por módulo (~40 relatórios) | Export PDF/Excel/CSV |
| **Configurações** | Empresa, Filiais, Usuários, Perfis, Campos custom, Campos obrigatórios, **Layouts de impressão**, Políticas, Integrações | Opções auxiliares; layouts tipo Word para faturas, recibos, fiscal, comerciais e contratos |

---

## Toolbar de listagem (padrão)

Toda listagem inclui:

- Busca textual rápida
- Botão **Filtrar** → popover FilterBuilder (TQL)
- Presets de período (Hoje, Semana, Mês, Personalizado)
- Gerenciar colunas
- Mais ações + seleção múltipla + export
- **Assistente IA** (Onda 7): FAB `robot` fixo no canto inferior direito nas listagens — abre drawer contextual (texto + microfone) com histórico, confirmação de mutações e ações de UI (`apply_tql`, `reload_list`, `open_record`, `apply_dashboard_filters`, `reload_page`). Telas: parceiros, produtos, unidades, etiquetas, tabelas de preço, plano de contas, centros de custo, formas de pagamento, contas financeiras, **Financeiro** (contas a receber, contas a pagar, baixas, fluxo de caixa, DRE), **Cadastros → Fiscal** (tributações, NCM, naturezas, ICMS interestadual, modelos de contrato) e **Cadastros → Auxiliares** (11 itens)

### Cockpit — Assistente de voz (Jarvis)

- **Ctrl+I** / **Cmd+I** no Cockpit: overlay fullscreen transparente com orb animado
- **Login:** na primeira visita ao Cockpit após autenticar, overlay abre com saudação curta (*“Boa noite {nome}, o que você precisa hoje?”*) em voz + legenda karaoke
- **Voz:** microfone com detecção de fim de fala → transcrição → agente responde em áudio (ElevenLabs) com legenda sincronizada
- **Esc** fecha e arquiva a conversa; novo **Ctrl+I** inicia contexto novo
- Nesta onda: **somente consulta** a indicadores do ERP via tools; execução de ações fica preparada no registry

### Busca global (command palette)

- **Ctrl+K** / **Cmd+K** em qualquer tela autenticada: overlay central estilo Jira
- Busca telas do menu lateral, parceiros (clientes, fornecedores, etc.) e produtos/serviços
- **Enter** abre a aba de workspace correspondente; registros abrem modal de visualização na listagem
- **Esc** ou segundo **Ctrl+K** fecha; botão de lupa na barra superior também abre

---

## Telas especiais

| Tela | Propósito |
|------|-----------|
| Saldo em posse do cliente | Quantidades/bens com o cliente |
| Itens aguardando alocação | Compromissos sem S/N definido |
| Reservas dependentes de retorno | Disponibilidade projetada com risco |
| Produtos sem controle de estoque | Sem saldo fictício |
| Calendário de cobranças | Ciclos previstos e atrasados |

---

## Abas internas por módulo

Detalhe de registro usa abas internas (estilo ModuleTabsShell):

**Parceiro (cadastro):** Dados | Contatos | Endereços | Financeiro (limite, bancos) | Observações | Campos extras — por papel via `PartnerRoleFieldSchema`.

**Parceiro (registros relacionados — só edição):** abas de consulta TQL após o cadastro, lazy por `?tab=`:

| Papel | Abas |
|-------|------|
| Cliente | Orçamentos, Negociações, Propostas, Locações, Vendas, Chamados, O.S., Títulos, NFs, Faturamento, Envios, Retornos, Vistorias, Manutenções |
| Fornecedor | Compras, Cotações, Títulos, NFs, Produtos fornecidos, Bens |
| Transportadora | Envios, Retornos, NFs |
| Representante | Vendas como vendedor, Locações como vendedor |

**Produto (cadastro):** Dados | Detalhes | Valores | Estoque | Fotos | Fiscal | Composição | Fornecedores | Bens seriados | Campos extras

**Produto (registros relacionados — só edição):** Posição, Movimentações, Locações, Vendas, Orçamentos, Compras, Cotações, NFs, Chamados, O.S., Envios e retornos, Compromissos, Faturamento, Tabelas de preço, Usado em kits; Manutenções/Vistorias/Avarias/Substituições quando seriado; Posição/Movimentações quando controla estoque.

**Bem seriado (registros relacionados — só edição do bem):** Movimentações, Locações, Envios, Retornos, Vistorias, Chamados, O.S., Manutenções, Avarias, Substituições, Vendas — lazy por `?asset_tab=` no modal aninhado do produto.

**Locação:** Resumo | Itens | Disponibilidade | Financeiro | Operação | Contrato | Timeline

**Filial:** Dados | Endereço | Fiscal | Locação | **Atendimento** (janela SLA) | Tributos

**Chamado (detalhe):** Timeline + composer | Sidebar: SLA, tempo por etapa, contexto, anexos unificados, O.S. filha

| Rota | Tela | Padrão |
|------|------|--------|
| `operation.tickets.index` | Lista + widgets + modal create | ModuleListPage |
| `operation.tickets.show` | Detalhe fullscreen | FormModalLayout 2 colunas |
| `branches.index` (edit) | Aba Atendimento na filial | ModuleTabsShell |

---

## Onda 0 — telas entregues

| Tela | Funcionalidade |
|------|----------------|
| Cockpit | Widgets financeiros placeholder (a receber/pagar hoje) |
| Parceiros | Listagem com filtros TQL, paginação server-side |

Demais módulos entram conforme roadmap ([12 — Roadmap funcional](12-roadmap-funcional.md)).

---

## Construtor (Onda 7+)

| Tela | Rota | Descrição |
|------|------|-----------|
| Assistente IA (parceiros) | listagens `/partners/*` | Drawer contextual por papel (cliente, fornecedor, lead…) |
| Assistente IA (produtos) | `/products` | Cadastro/consulta/filtro de mercadorias |
| Assistente IA (unidades) | `/settings/product-units` | Criar/alterar códigos de unidade |
| Assistente IA (etiquetas) | `/settings/product-labels` | Modelos e designer de etiquetas |
| Assistente IA (tabelas de preço) | `/commercial/price-tables` | Tabelas de venda/locação e preços por SKU |
| Assistente IA (plano de contas) | `/settings/chart-of-accounts` | Criar/alterar/excluir contas contábeis |
| Assistente IA (centros de custo) | `/settings/cost-centers` | Criar/alterar centros de custo |
| Assistente IA (formas de pagamento) | `/settings/payment-methods` | Criar/alterar/excluir formas de pagamento |
| Assistente IA (contas financeiras) | `/settings/financial-accounts` | Criar/alterar/excluir bancos e caixas |
| Assistente IA (contas a receber) | `/financial/titles/receivable` | Consultar totais, títulos, criar, baixar, cancelar |
| Assistente IA (contas a pagar) | `/financial/titles/payable` | Idem, direção a pagar |
| Assistente IA (baixas) | `/financial/settlements` | Listar baixas, estornar, registrar baixa |
| Assistente IA (fluxo de caixa) | `/financial/cash-flow` | KPIs, projeção, filtros de período |
| Assistente IA (DRE) | `/financial/reports/dre` | Demonstrativo e comparação mensal |
| Assistente IA (tipos de contato) | `/settings/contact-types` | Lookups auxiliares de parceiro |
| Assistente IA (tipos de endereço) | `/settings/address-types` | Lookups auxiliares de parceiro |
| Assistente IA (origens de parceiro) | `/settings/partner-origins` | Lookups auxiliares de parceiro |
| Assistente IA (classificações) | `/settings/partner-classifications` | Lookups auxiliares de parceiro |
| Assistente IA (canais de venda) | `/settings/sales-channels` | Lookups auxiliares comerciais |
| Assistente IA (caixas PDV) | `/settings/pdv-registers` | Terminais de caixa por filial |
| Assistente IA (balanças PDV) | `/settings/pdv-scales` | Balanças e canais seriais |
| Assistente IA (configurações PDV) | `/settings/pdv-settings` | Defaults financeiros e regras do balcão |
| Assistente IA (campos extras) | `/settings/custom-fields` | Definições EAV por entidade |
| Assistente IA (campos obrigatórios) | `/settings/form-required-fields` | Matriz de obrigatoriedade por escopo |
| Valores padrão de cadastro | `/settings/form-field-defaults` | Valores iniciais por escopo e tipo de pessoa (parceiros) |
| Assistente IA (situações) | `/settings/statuses` | Status configuráveis por módulo |
| Assistente IA (tributações) | `/fiscal/tax-groups` | Grupos tributários e regras ICMS/IPI/PIS/COFINS |
| Assistente IA (NCM) | `/fiscal/ncms` | Cadastro e sincronização BrasilAPI |
| Assistente IA (naturezas) | `/fiscal/operation-natures` | Naturezas de operação e CFOP |
| Assistente IA (ICMS interestadual) | `/fiscal/interstate-rates` | Alíquotas entre UFs (catálogo central) |
| Assistente IA (modelos de contrato) | `/fiscal/contract-templates` | Templates de contrato de locação |
| Construtor de telas | `/construtor` | Lista de telas criadas |
| Studio | `/construtor/studio/{page}` | Chat + preview lado a lado |
| Tela publicada | `/construtor/p/{slug}` | Runtime da tela publicada |
| Conexões | `/construtor/connections` | APIs externas (chaves no backend) |
