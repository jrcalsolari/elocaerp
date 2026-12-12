# Requisitos funcionais

Catálogo resumido por família. Prioridade **P0** = onda indicada; demais requisitos de locação (RF-COM, RF-DSP, RF-OPE, RF-FIN, RF-UX etc.) detalhados no backlog e matriz de rastreabilidade.

---

## RF-MT — Multi-tenancy e tenant

| ID | Requisito | Onda | Prioridade |
|----|-----------|------|------------|
| RF-MT-01 | Tenant com configuração própria (razão social, logo, tema, moeda, fuso, numerações) | 1 | P0 |
| RF-MT-02 | Banco de dados isolado por tenant | 0 | P0 |
| RF-MT-03 | Usuário em múltiplos tenants com permissões independentes | 1 | P0 |
| RF-MT-04 | Filiais, unidades operacionais, depósitos e locais de armazenagem | 1 | P0 |
| RF-MT-05 | Identidade visual configurável por tenant | 1 | P1 |

---

## RF-PAR — Parceiros

| ID | Requisito | Onda | Prioridade |
|----|-----------|------|------------|
| RF-PAR-01 | Parceiro unificado com múltiplos papéis simultâneos | 1 | P0 |
| RF-PAR-02 | Lead mínimo: nome ou telefone ou e-mail | 1 | P0 |
| RF-PAR-03 | Enriquecimento progressivo lead → cliente | 1 | P0 |
| RF-PAR-04 | Contatos múltiplos (comercial, financeiro, fiscal…) | 1 | P0 |
| RF-PAR-05 | Detecção e merge de duplicidade com auditoria (RN-UNQ-PAR-01 CPF/CNPJ; e-mail/telefone sem unicidade — RN-UNQ-PAR-03) | 1 | P1 |
| RF-PAR-06 | Papéis configuráveis pelo tenant | 1 | P1 |

---

## RF-CFG — Configuração de cadastros

| ID | Requisito | Onda | Prioridade |
|----|-----------|------|------------|
| RF-CFG-01 | Tenant configura campos obrigatórios extras nos cadastros de parceiro (por papel) e produto, sem relaxar os de sistema | 1 | P1 |
| RF-CFG-02 | Tenant configura valores padrão dos campos nativos no create de parceiro (por papel e tipo PF/PJ/estrangeiro), sem sobrescrever edição ou payload explícito | 1 | P1 |

---

## RF-ERP — Módulos ERP baseline

Requisitos de paridade com ERP de referência; implementados via documentos comerciais e services dedicados.

| ID | Requisito | RF-GC | Onda | Prioridade |
|----|-----------|-------|------|------------|
| RF-ERP-01 | Orçamentos produto/serviço (grid, validade, condições) | RF-GC-06 | 2 | P0 |
| RF-ERP-02 | Vendas produto/serviço + canal + frete + parcelamento | RF-GC-07 | 3 | P0 |
| RF-ERP-03 | Devolução/troca de venda vinculada | RF-GC-08 | 3 | P0 |
| RF-ERP-04 | O.S. equipamento + painel prazos×prioridade×faturamento | RF-GC-09 | 3 | P0 |
| RF-ERP-05 | Estoque movimentação/ajuste/transferência + import + etiquetas | RF-GC-10 | 1–3 | P0 |
| RF-ERP-06 | Compras produto/serviço + cotações fornecedor | RF-GC-11 | 3 | P0 |
| RF-ERP-07 | Grades/variações + etiquetas produto | RF-GC-04 | 2 | P0 |
| RF-ERP-08 | Composição/BOM + fornecedores por produto | RF-GC-05 | 2 | P0 |
| RF-ERP-09 | Valores de venda (lucro, preço sugerido, múltiplas tabelas) | RF-GC-03 | 2 | P0 |
| RF-ERP-10 | Locação modo ERP baseline (recorrência, fatura antecipada, e-mail) | RF-GC-21 | 2–4 | P0 |
| RF-ERP-11 | Contratos de serviço + assinaturas recorrentes | RF-GC-22 | 4 | P0 |
| RF-ERP-12 | Devoluções de locação (retirada + relatório) | RF-GC-23 | 3–4 | P0 |
| RF-ERP-13 | NF-e/NFS-e/NFC-e/NF compras fluxo stub + carta correção + inutilizar | RF-GC-19, 20 | 4 | P0 |
| RF-ERP-14 | Import XML NF compras (parse + lançamento stub) | RF-GC-19 | 4 | P1 |
| RF-ERP-15 | CR/CP + parcelamento + contas fixas + rateio + DRE + fluxo 5 visões | RF-GC-12–14 | 5 | P0 |
| RF-ERP-16 | Boletos gerar/remessa/retorno (stub v1) | RF-GC-15 | 5–6 | P1 |
| RF-ERP-17 | Conciliação import extrato + match manual (stub v1) | RF-GC-16 | 6 | P1 |
| RF-ERP-18 | Relatórios 8 hubs (~40 relatórios) | RF-GC-25 | 5–6 | P0 |
| RF-ERP-19 | Cockpit financeiro + gráficos | RF-GC-30 | 2–5 | P0 |
| RF-ERP-20 | PDV balcão simplificado + caixa + balanças (stub) | RF-GC-31 | 6 | P1 |
| RF-ERP-21 | Comissionamento funcionário + metas/indicadores | RF-GC-32 | 5–6 | P1 |
| RF-ERP-22 | e-Assinaturas lote + modelos e-mail por módulo | RF-GC-24, 28 | 4 | P0 |
| RF-ERP-23 | Situações configuráveis + campos extras em todos módulos | RF-GC-26, 27 | 1 | P0 |
| RF-ERP-24 | Listagens TQL + colunas + período + mais ações | RF-GC-29 | 0–1 | P0 |
| RF-ERP-25 | Tributações 6 abas + naturezas + atividades serviço | RF-GC-17, 18 | 1 | P0 |
| RF-ERP-26 | Cadastros (cliente/fornecedor/transportadora/funcionário) | RF-GC-01 | 1 | P0 |
| RF-ERP-27 | Produto 8 abas + serviço 4 abas | RF-GC-02 | 1–2 | P0 |

---

## RF-GC — Paridade ERP baseline (catálogo)

Requisitos de referência para validação de paridade funcional.

| ID | Requisito | Onda |
|----|-----------|------|
| RF-GC-01 | Cadastro cliente/fornecedor/transportadora/funcionário (abas, EAV) | 1 |
| RF-GC-02 | Produto 8 abas + serviço 4 abas | 1–2 |
| RF-GC-03 | Valores de venda (lucro/preço, múltiplas tabelas) | 2 |
| RF-GC-04 | Grades/variações + etiquetas | 2 |
| RF-GC-05 | Composição/BOM + fornecedores produto | 2 |
| RF-GC-06 | Orçamento prod/serv (grid, validade, intro) | 2 |
| RF-GC-07 | Venda prod/serv + canal + frete + parcelamento | 2–3 |
| RF-GC-08 | Devolução venda | 3 |
| RF-GC-09 | O.S. equipamento + painel prazos×prioridade×faturamento | 3 |
| RF-GC-10 | Estoque mov/ajuste/transfer + import planilha/NF | 1–3 |
| RF-GC-11 | Compras + cotações fornecedor | 3 |
| RF-GC-12 | CR/CP + parcelamento + contas fixas + rateio | 5 |
| RF-GC-13 | Plano contas, centros, caixas, formas pagamento | 5 |
| RF-GC-14 | DRE + fluxo caixa (5 visões) | 5 |
| RF-GC-15 | Boletos gerar/remessa/retorno (stub v1) | 5–6 |
| RF-GC-16 | Conciliação import extrato (stub v1) | 6 |
| RF-GC-17 | Tributações 6 abas + estados + IBS/CBS | 1 |
| RF-GC-18 | Naturezas + atividades serviço | 1 |
| RF-GC-19 | NF-e/NFS-e/NFC-e/NF compras fluxo completo (stub emissão) | 4 |
| RF-GC-20 | Carta correção + inutilizar numeração (stub) | 4 |
| RF-GC-21 | Locação recorrência + fatura antecipada + e-mail | 2–4 |
| RF-GC-22 | Contratos serviço + assinaturas recorrentes | 4 |
| RF-GC-23 | Devoluções locação (retirada + relatório) | 3–4 |
| RF-GC-24 | e-Assinaturas lote (stub) | 4 |
| RF-GC-25 | Relatórios 8 hubs (~40 relatórios) | 5–6 |
| RF-GC-26 | Situações configuráveis + flags estoque/financeiro | 1 |
| RF-GC-27 | Campos extras (EAV) todos módulos | 1 |
| RF-GC-28 | Modelos e-mail/mensagem por módulo | 4 |
| RF-GC-29 | Listagens: filtros TQL, colunas, período, mais ações | 0–1 |
| RF-GC-30 | Cockpit financeiro + gráficos | 2–5 |
| RF-GC-31 | PDV balcão + balanças (simplificado v1) | 6 |
| RF-GC-32 | Comissionamento funcionário + metas | 5–6 |

---

## Outras famílias (referência)

| Família | Escopo | Onda principal |
|---------|--------|----------------|
| RF-PRD | Produtos, bens, modos de controle | 1–3 |
| RF-PRD-08 | SKU único por tipo (produto vs serviço) e GTIN único entre produtos quando preenchidos (RN-UNQ-PRD-01/02, RN-UNQ-SRV-01) | 1 | P1 |
| RF-PRD-09 | Modalidades comercial venda/locação com pools isolados no mesmo SKU (RN-PRD-05..08) | 2–3 | P0 |
| RF-PRD-10 | Cadastro de bem por tipo com campos nativos + EAV (RN-AST-01..04) | 2 | P0 |
| RF-PRD-11 | Razão único `stock_movements` para venda e locação + transferência de bem | 2–3 | P0 |
| RF-CF | Campos customizados (EAV) | 1+ |
| RF-DSP | Disponibilidade e calendário | 2 |
| RF-PRC | Formação de preço | 2 |
| RF-REC | Recorrência e renovação | 2–3 |
| RF-COM | Comercial (negociação → contrato) | 2–4 |
| RF-OPE | Operação física e chamados | 3 |
| RF-DOC | Studio visual de layouts de impressão (JSON + HTML print, colar Word, cabeçalho/rodapé, placeholders) | 4 |
| RF-FAT | Faturamento e fiscal | 1, 4 |
| RF-FIN | Financeiro | 5 |
| RF-PLT | Plataforma, API, OAuth | 6 |

### RF-PLT — Plataforma e API (Onda 6)

| ID | Requisito | Onda |
|----|-----------|------|
| RF-PLT-01 | API REST v1 documentada (OpenAPI/Swagger em `/docs/api`) | 6 |
| RF-PLT-02 | Autenticação dual: Sanctum (personal access tokens) + Passport OAuth 2.0 | 6 |
| RF-PLT-03 | Tela *Meu perfil → Tokens da API* para emitir/revogar tokens Sanctum | 6 |
| RF-PLT-04 | Import/export CSV (cadastros) | 6 |

Controllers web e API compartilham os mesmos **Services** e **FormRequests** (premissa 50).
| RF-IA | Agentes IA | 7 |
| RF-ELO | Construtor — telas personalizadas por IA | 7+ |

### RF-IA — Agentes IA (Onda 7)

| ID | Requisito | Onda | Prioridade |
|----|-----------|------|------------|
| RF-IA-01 | Assistente contextual (drawer) em cadastros — parceiros, produtos, serviços, atividades de serviço, unidades, etiquetas, tabelas de preço, filiais, depósitos, cadastros financeiros, **Financeiro → Contas a receber/pagar, Baixas, Fluxo de caixa, DRE** e **todos os itens de Cadastros → Auxiliares** (tipos de contato/endereço, origens, classificações, canais, caixas/balanças PDV, configurações PDV, campos extras/obrigatórios, situações) — com tools, confirmação de mutações e microfone | 7 | P0 |
| RF-IA-02 | Assistente de voz do Cockpit: overlay fullscreen (**Ctrl+I** / **Cmd+I**), boas-vindas no login, STT, TTS ElevenLabs com legendas, streaming via Soketi | 7 | P0 |
| RF-UX-11 | Busca global (command palette): **Ctrl+K** / **Cmd+K** abre overlay central para buscar telas, parceiros e produtos/serviços; Enter abre aba de workspace (registros abrem modal na listagem) | 0+ | P0 |
| RF-IA-03 | Agente Cockpit responde indicadores via tools (sem inventar números); mutações reservadas para onda futura | 7 | P0 |
| RF-IA-04 | Compactação de contexto de conversa quando histórico excede limiar configurável | 7 | P1 |

| RF-UX | Experiência transversal | 0+ |
| RF-AUD | Auditoria, cancelamento, estorno | 1+ |

Mapeamento completo RF-GC ↔ RF-ERP: [13 — Matriz paridade](13-matriz-paridade-gestaoclick.md).

---

## RF-TKT — Chamados (central de atendimentos)

Chamado = documento comercial `type=ticket` (`commercial_documents`), não tabela paralela. UI interna nesta onda; campos prontos para portal futuro.

| ID | Requisito | Onda | Prioridade |
|----|-----------|------|------------|
| RF-TKT-01 | Listar chamados com TQL, busca, widgets (abertos, aguardando, em risco, violados) e ações em lote | 3 | P0 |
| RF-TKT-02 | Abrir chamado em modal fullscreen: filial obrigatória, cliente, contrato/locação ativa (opcional), equipamento, classificação, descrição | 3 | P0 |
| RF-TKT-03 | Anexos na abertura via multipart no `store` (sem exigir salvar antes) | 3 | P0 |
| RF-TKT-04 | Detalhe: timeline tipada de ocorrências, composer com visibilidade interna/pública e anexos | 3 | P0 |
| RF-TKT-05 | SLA de primeira resposta e resolução em **hora útil** da filial; badges on_track / at_risk / breached / paused / met | 3 | P0 |
| RF-TKT-06 | Time-in-status por etapa (`ticket_stage_intervals`) e breakdown na sidebar do detalhe | 3 | P0 |
| RF-TKT-07 | Atribuir responsável e transicionar situação conforme máquina de estados do chamado | 3 | P0 |
| RF-TKT-08 | Converter chamado em O.S. filha (`service_order` + `parent_id`); chamado **não** vai para encerrado/completed | 3 | P0 |
| RF-TKT-09 | Filial — aba **Atendimento**: grade semanal, feriados, timezone, toggle 24/7; alimenta calendário de SLA | 3 | P0 |

Lookups: locações ativas do cliente; equipamentos do contrato. Realtime: canais `tenant.{id}.tickets` e `tenant.{id}.tickets.{id}`.

### RF-ELO — Construtor

| ID | Requisito | Onda |
|----|-----------|------|
| RF-ELO-01 | Construtor de telas por conversa com preview em tempo real | 7+ |
| RF-ELO-02 | Schema declarativo (v2) ou codegen TSX validado (v3) — sem código arbitrário | 7+ |
| RF-ELO-03 | Catálogo de operações internas do ERP | 7+ |
| RF-ELO-04 | Runtime com checagem de permissões e tenant | 7+ |
| RF-ELO-05 | Salvar, versionar e publicar telas no menu do ERP | 7+ |
| RF-ELO-06 | Conexões externas com credenciais criptografadas no backend | 7+ |
