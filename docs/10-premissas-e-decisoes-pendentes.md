# Premissas e decisões

## Premissas obrigatórias (68)

Premissas que governam modelagem, UI e integrações. Violação exige revisão de escopo.

### Multi-tenancy e parceiros

1. Sistema multi-tenant
2. Cada tenant isolado (banco MySQL próprio)
3. Lead = parceiro incompleto com papel lead
4. Cliente, fornecedor, transportadora = papéis de parceiro

### Documentos e financeiro

5. Contrato = documento comercial, não fiscal
6. Uma locação → várias faturas
7. Uma fatura → um ou mais títulos
8. Contas pagar/receber = mesmo conceito título
9. Despesa paga imediatamente = título + baixa no mesmo fluxo

### Recorrência e renovação

10. Locação pode durar >30 dias
11. Vigência >30d = recorrente para programação de cobrança
12. Ciclo recorrente máximo 30 dias
13. Recorrência ≠ renovação
14. Renovação prorroga vigência
15. Renovação não sobrescreve contrato assinado
16. Renovação pode gerar termo aditivo
17. Alterações futuras atualizam provisionamento sem apagar histórico

### Operação física

18. Locação → vários envios
19. Locação → vários retornos
20. Envio pode conter seriados + quantitativos
21. Retorno pode conter seriados + quantitativos
22. Item contratado pode existir só no nível produto
23. Contrato pode ser gerado sem números de série
24. Bens seriados definidos no máximo na confirmação do envio
25. Escolha posterior de bens não altera contrato assinado
26. Bens enviados formalizados por romaneio/termo/anexo/aditivo

### Estoque e controle

27. Produtos não seriados com ou sem controle de estoque
28. Tenant define padrão de controle
29. Produto pode sobrescrever padrão
30. Quantitativo com estoque = quantidade + local
31. Quantitativo sem estoque = controla contratado/enviado/retornado/posse
32. Sem controle estoque = sem disponibilidade fictícia
33. Envios/retornos parciais mantêm saldo exato

### Saldos operacionais

34. Distinção: contratado, reservado, alocado, separado, enviado, retornado, em posse
35. Reserva→alocação→separação→envio = mesmo compromisso
36. Alocação posterior não duplica comprometimento

### Cobrança

37. Início cobrança: contrato | envio | entrega (configurável)
38. Término cobrança: contrato | coleta | retorno | vistoria (configurável)
39. Mudanças envio/retorno afetam ciclos futuros
40. Alterações nunca apagam histórico

### Manutenção e produtos

41. Manutenção bloqueia disponibilidade
42. Produto negociável antes de escolher bem
43. Campos customizados = parte central do produto
44. IA usa permissões do usuário
45. Ações críticas IA exigem confirmação

### Fiscal e auditoria

46. Comunicação SEFAZ/prefeitura real = Etapa 10; até lá emissão stub com cálculo e XML interno corretos (RN-FAT-05)
47. Regras fiscais configuráveis e motor único legado + reforma (RN-FAT-07 a RN-FAT-45; docs/15)
48. Registros com efeito não apagados silenciosamente
49. Reversões preservam registro original
50. Interface, IA e integração = mesmas regras

### Contratos e calendário

51. Contrato preserva dados comerciais da contratação
52. Alterar cadastro produto não altera contratos históricos
53. Calendário atende seriados e quantitativos
54. Seriado: disponibilidade por unidade física
55. Quantitativo com estoque: por quantidade e local
56. Calendário distingue estoque atual, confirmada, projetada, risco
57. Retorno previsto ≠ retorno físico
58. Indisponível até retorno efetivo + liberação
59. Retornos atrasados afetam disponibilidades futuras
60. Parciais atualizam só bens/quantidades movimentadas
61. Disponibilidade considera vistoria, limpeza, preparação, manutenção, transferência
62. Reservas por retorno futuro indicam dependência e risco
63. Política reserva: estrita | projetada | aprovação
64. Contrato sem séries compromete quantidade no modelo
65. Posição estoque atual ≠ disponibilidade futura (consultas distintas)
66. Calendário considera renovações, cancelamentos, estornos, manutenções, bloqueios, transferências
67. Disponibilidade consultável por filial, unidade, depósito, produto, bem
68. Mudança modo controle com histórico exige validação, permissão, auditoria

---

## Decisões resolvidas

| # | Pergunta | Decisão | Justificativa |
|---|----------|---------|---------------|
| 1 | PDV balcão + balanças na v1? | **Onda 6 — PDV simplificado** (caixa, venda rápida, devolução atalho); balanças = cadastro + stub | Paridade funcional sem hardware; NFC-e via stub |
| 2 | Conciliação bancária na v1? | **Onda 6 — stub** (import OFX/CSV + match manual sugerido) | Tela equivalente; match automático evolui pós-v1 |
| 3 | Contratos serviço vs locação avançada? | **Ambos:** locação Onda 2–4 + operação avançada Onda 3; contratos serviço **Onda 4** | Mesmo modelo de documento comercial; locação primeiro |
| 4 | Devoluções locação? | Seção **Retirada** no contrato + relatório próprio; menu dedicado | Corrigir rota incorreta do ERP baseline |
| 5 | Painel O.S. = Kanban? | **Modo Kanban visual** nas listagens com situação (toggle tabela/kanban, colunas = `status_definitions`). Arrastar para mudar status fica fora desta entrega. Painel widgets de O.S. permanece distinto. | UX de pipeline sem duplicar tela nem burlar transições |
| 6 | Busca avançada vs filtros? | **FilterBuilder TQL** substitui busca avançada colapsável; presets de período mantidos | Mesmo resultado, UX superior |
| 7 | Comunicação fiscal real? | **Stub v1** com fluxo completo; comunicação SEFAZ/prefeitura = v2 | Reduz risco de integração externa |
| 8 | Multi-tenancy | **Database por tenant**, identificação por subdomínio | Isolamento forte |
| 9 | Frontend | **React + Inertia**, sem axios; `useForm`, `router.visit`, `Link` | Padrão Laravel/Inertia |
| 10 | Filtros de listagem | **TQL campo a campo** em todas listagens | Consistência UX |
| 11 | Realtime / WebSocket | **Soketi** + Laravel Broadcasting + Echo | UX instantânea; maximizar push vs polling |
| 12 | Auth API | **Sanctum** (tokens first-party / perfil) + **Passport** (OAuth terceiros) | Mesmas rotas `/api/v1/*`; doc OpenAPI em `/docs/api` |

---

## Decisões resolvidas — Realtime

| # | Tema | Decisão | Impacto |
|---|------|---------|---------|
| 11 | Servidor WebSocket | **Soketi** (não Reverb, não Pusher cloud) | Self-hosted no Sail; protocolo Pusher |
| 12 | Escopo realtime | **Máximo possível** — cockpit, notificações, documentos comerciais, operação, estoque, IA | Eventos `ShouldBroadcastNow` onde UX exige |
| 13 | Canais | **Tenant-scoped** `tenant.{id}.{escopo}` | Isolamento multi-tenant |
| 14 | Dev local | Soketi no **Laravel Sail** (`compose.yaml`) | `localhost:6001` no browser, `soketi:6001` no app |


## Decisões pendentes (monitorar)

| Tema | Status | Próximo passo |
|------|--------|---------------|
| Gateway boleto produção | Stub v1 | Escolher parceiro na Onda 5–6 |
| Assinatura eletrônica produção | Stub v1 | Avaliar Clicksign vs alternativas na Onda 4 |
| Match automático conciliação | Pós-v1 | Reavaliar após stub manual |
| Kanban drag-drop (transição) | Pós-v1 | Só onde já existe `*.transition` e a mudança é usuário-driven |

---

## Decisão ICP benchmark Auvo

**Data:** 2026-10-25  
**Contexto:** [20 — Benchmark Auvo × LocERP](20-benchmark-auvo.md)

**Decisão:** priorizar **locação + field integrado** (ICP alinhado à [visão do produto](01-visao-do-produto.md)), não paridade cega com Auvo Service nem Auvo OPS.

| Horizonte | Conteúdo | Regra |
|-----------|----------|--------|
| **H1** | Paridade Auvo Service onde impacta retenção (satisfação, km, orçamento mobile, relatório visita, baixa peça) | Entregar antes de expandir OPS |
| **H2** | Portal cliente reutilizando títulos e documentos do ERP | Após H1 ou se módulo `customer_area` for contratado |
| **H3** | OPS-like (turnos, certificações, SRM, CMMS, IA despacho) | **Somente sob demanda** explícita (facilities/industrial) |

**Implicação:** investir em **chamado ↔ locação ↔ O.S. ↔ envio** como diferencial vs Auvo; não copiar Jonas IA / Auvo OPS no roadmap padrão.

## Decisão fatura mobile Auvo

**Data:** 2026-10-25  
**Contexto:** Auvo Mobile expõe módulo **Fatura** (8 telas, `EnvieFaturaRequest`) — [24 — Paridade Auvo Mobile](24-auvo-mobile-paridade.md) AUVO-M17–19.

**Decisão:** **não** replicar fatura mobile no app técnico no horizonte H1. Emissão, recebimento e NF permanecem no **ERP web** (`commercial_documents`, `financial_titles`, `fiscal_documents`). ICP locação+field usa financeiro/fiscal unificado do tenant.

**Exceção:** cliente prestador puro que exija fatura no bolso — reavaliar como extensão H2+ (provavelmente deep link web responsivo, não clone das 8 telas Auvo).

---

## Fora do escopo v1 (confirmado)

- ERP contábil, escrituração fiscal completa, folha
- Comunicação real NFe/NFS-e com SEFAZ/prefeituras
- Integrações nativas marketplace e bancos (hooks Onda 6)
- CT-e, MDF-e, **portal do cliente / e-mail → chamado / base de conhecimento / CSAT**, app mobile, billing SaaS

**Dentro do escopo v1:** orçamentos, vendas, devoluções, PDV simplificado, O.S., **chamados (central de atendimentos interna)**, estoque/compras, financeiro auxiliar, fiscal parametrizado + stub, locação, contratos, relatórios 8 hubs, cockpit.

### Produto híbrido e bens (decisão 2026-08)

69. Produto pode habilitar locação e venda no mesmo SKU com pools isolados (`stock_balances` vs `assets`)  
70. Venda quantitativa e movimentações de frota registram no mesmo `stock_movements` (`track`)  
71. Depósito/filial do bem imutável após 1ª movimentação; transferência só se `available`
