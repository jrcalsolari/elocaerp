# Visão do produto

## Problema

Empresas de locação operam com ERPs genéricos ou planilhas que não separam contratação de operação física, misturam disponibilidade confirmada com projetada e exigem conhecimento técnico para tarefas rotineiras.

## Solução

**Gestão Hub** é um ERP de locação UX-first, multi-tenant e configurável, para empresas que alugam bens móveis e imóveis — equipamentos industriais, TI, veículos, imóveis, eventos e similares. Não é rígido por segmento: categorias, modos de controle, campos customizados e políticas são definidos pelo tenant.

## Público-alvo

| Persona | Necessidade |
|---------|-------------|
| Operacional (expedição, estoque) | Fluxos guiados, saldos claros, checklist |
| Comercial | Negociação → proposta → locação sem fricção |
| Financeiro | Títulos unificados, ciclos de cobrança, fluxo de caixa |
| Gestor | Cockpit com KPIs operacionais e financeiros |
| Administrador | Configuração fiscal, perfis, campos customizados |

Persona principal: usuário **sem conhecimento técnico** — wizards, rascunhos, valores padrão e confirmação antes de ações críticas.

## Modos de operação

1. **ERP independente** — locação completa com núcleo ERP integrado
2. **Módulo plugável** — API OAuth, webhooks e sincronização com ERPs terceiros (Onda 6)

## Princípios de unificação

| Conceito | Unificação |
|----------|------------|
| Parceiro | Lead, cliente, fornecedor, transportadora, funcionário = um registro, vários papéis |
| Documento comercial | Negociação, proposta, locação, contrato, pedidos = tipos de documento comercial |
| Título financeiro | Contas a pagar e receber = mesma entidade, direção diferente |
| Documento fiscal | NFS-e, NFe, NFC-e = tipos de documento fiscal |
| Compromisso operacional | Reserva → alocação → separação → envio = um compromisso |
| Contrato vs fatura vs fiscal vs financeiro | Entidades separadas com snapshots e relacionamentos |

## Separação contratação vs operação

Fluxo operacional: contratado → reservado → alocado → separado → enviado → entregue → em posse → retornado → vistoria → disponível. Cada etapa mantém saldos próprios.

## Escopo v1

**Incluído:** paridade com ERP baseline (cadastros, vendas, compras, estoque, financeiro auxiliar, fiscal parametrizado com emissão stub, locação, contratos, relatórios, cockpit), locação operacional avançada (disponibilidade, calendário, operação física), **central de chamados (atendimentos internos, SLA hora útil)**, filtros TQL, abas de workspace.

**Fora do escopo v1:**

- ERP contábil, escrituração fiscal completa, folha de pagamento
- Comunicação real com SEFAZ/prefeituras (v1 = stub com fluxo completo)
- Integrações nativas com marketplaces e bancos (hooks na Onda 6)
- CT-e, MDF-e, **portal do cliente para chamados**, app mobile nativo
- CRM com cadências obrigatórias

## Princípios UX

Interface limpa, responsiva, pt-BR, tema claro/escuro, identidade por tenant, divulgação progressiva, filtros campo a campo (TQL), abas de workspace para multitarefa e confirmação com impactos antes de ações críticas.
