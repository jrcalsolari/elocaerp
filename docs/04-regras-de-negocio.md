# Regras de negócio

Regras identificadas por `RN-xxx`. Implementação validada na camada de serviços; transições de estado no service, não no controller.

> Estrutura placeholder — detalhamento expande conforme módulos são entregues.

---

## RN-PAR — Parceiros

| ID | Regra | Status |
|----|-------|--------|
| RN-PAR-01 | Lead aceito com nome OU telefone OU e-mail | Definida |
| RN-PAR-02 | Mesmo registro evolui lead → cliente sem duplicar | Definida |
| RN-PAR-03 | Merge de duplicatas preserva histórico e audita operação | Definida |
| RN-PAR-04 | Papéis simultâneos permitidos (ex.: cliente + fornecedor) | Definida |
| RN-PAR-05 | Parceiro inativo não aparece no autocomplete de documentos novos, e o backend recusa (422) documento novo para ele em qualquer caminho (tela, conversão, API, IA). Documentos existentes continuam editáveis e mostram o parceiro com o selo "inativo". Decisão de 2026-12-13 (QA2-COM-031). | Definida |

---

## RN-CFG — Configuração de cadastros

| ID | Regra | Status |
|----|-------|--------|
| RN-CFG-01 | Obrigatoriedade de campos nativos é validada exclusivamente nos FormRequests; a tabela `form_required_fields` guarda apenas extras do tenant; campos ocultos ou `prohibited` por papel são ignorados | Definida |
| RN-CFG-02 | Valores padrão (`form_field_defaults`) aplicam-se só na abertura do create e em chaves ausentes no payload; respeitam `showsField` por papel; FK inválida é ignorada; consulta CNPJ e valores enviados pelo usuário ou IA prevalecem | Definida |

---

## RN-DSP — Disponibilidade

| ID | Regra | Status |
|----|-------|--------|
| RN-DSP-01 | Consulta de posição de estoque ≠ consulta de disponibilidade futura | Definida |
| RN-DSP-02 | UI nunca mistura disponibilidade confirmada, projetada e em risco | Definida |
| RN-DSP-03 | Produto sem controle de estoque não exibe saldo fictício | Definida |
| RN-DSP-04 | Reserva expirada libera compromisso automaticamente (política tenant) | Definida |
| RN-DSP-05 | Alocação posterior não duplica comprometimento | Definida |
| RN-DSP-06 | Retorno atrasado marca disponibilidades futuras como em risco | Definida |
| RN-DSP-07 | Manutenção bloqueia bem/quantidade até conclusão | Definida |
| RN-DSP-08 | Indisponível até retorno efetivo + liberação (vistoria/preparação) | Definida |
| RN-DSP-09 | Política de reserva futura: estrita, projetada ou com aprovação | Definida |

---

## RN-COM — Comercial e locação

| ID | Regra | Status |
|----|-------|--------|
| RN-COM-01 | Contrato preserva snapshot comercial; alteração de cadastro não retroage | Definida |
| RN-COM-02 | Contrato pode ser gerado sem números de série | Definida |
| RN-COM-03 | Escolha posterior de bens não altera contrato assinado | Definida |
| RN-COM-04 | Item contratado pode existir só no nível produto | Definida |
| RN-COM-05 | Bens seriados definidos no máximo na confirmação do envio | Definida |
| RN-COM-06 | Desconto acima do limite exige aprovação | Definida |
| RN-COM-07 | Proposta expirada não pode ser aceita nem convertida sem renovação (bloqueio em todos os caminhos). Decisão de 2026-12-13 (QA2-COM-040) | Definida |

---

## RN-REC — Recorrência e renovação

| ID | Regra | Status |
|----|-------|--------|
| RN-REC-01 | **Ciclos de no máximo 30 dias com pro rata diário (Decisão de 2026-12-14).** O período cobrável (RN-REC-06/07) é fatiado em ciclos de até 30 dias (ou da frequência escolhida, se menor: 1, 7, 15 ou 20 dias), contados de forma inclusiva; ex.: vigência de 71 dias = 30 + 30 + 11. O último ciclo, ou o encurtado pela devolução, cobra só os dias usados pelo valor diário do contrato (total ÷ dias da vigência; contrato sem data de fim: total ÷ 30). Os valores são arredondados pela soma acumulada, então os ciclos de uma vigência inteira somam o total exato. Cada ciclo vence no dia seguinte ao fim do seu período. Os ciclos acabam no fim do período cobrável: não há recorrência "para sempre" depois do fim (só contrato sem data de fim recebe ciclo novo pela rotina, um de cada vez). Vale para locações novas e para todo recálculo; ciclos antigos do demo não foram migrados (QA2-COM-067/068) | Definida |
| RN-REC-02 | Recorrência ≠ renovação: os ciclos cobram a vigência; prorrogar a vigência é a ação Renovar (RN-REC-03) | Definida |
| RN-REC-03 | **Renovação (Decisão de 2026-12-14).** "Renovar" pede a nova data de fim (posterior ao fim atual, com saldo livre para os itens no período acrescido) e, opcionalmente, o valor do período renovado (vazio = valor diário do contrato × dias acrescidos, somado ao total). Estende os compromissos de reserva e os ciclos não faturados e devolve a locação a Ativo. A situação "Em renovação" não é mais escolhida à mão (ficou só para destravar locações antigas). Permitida em Ativo, Parcialmente enviada, Parcialmente retornada e Em renovação (QA2-COM-072) | Definida |
| RN-REC-04 | **Modo da renovação configurável pela empresa (Decisão de 2026-12-14):** (a) estender a data (padrão) ou (b) gerar termo aditivo. No modo aditivo, cada renovação vira um termo aditivo numerado (nº 1, 2…) em `metadata.renewals`, e os termos do contrato assinado (início, fim, subtotal e total originais) ficam guardados em `metadata.original_contract`, sem sobrescrita. Configuração: Configurações > Geral > Locação > "Cobrança e renovação" (`rental.renewal.mode`) | Definida |
| RN-REC-05 | Alterações futuras atualizam provisionamento sem apagar histórico: toda renovação fica registrada (`metadata.renewals` + log de atividade) e ciclo faturado não muda | Definida |
| RN-REC-06 | **Início e fim da cobrança configuráveis pela empresa (Decisão de 2026-12-14)** (`rental.billing.period_model`, mesma tela da RN-REC-04): (b) **datas do contrato** — do início ao fim da vigência (padrão: preserva o comportamento anterior, em que o ciclo já partia do início do contrato); (a) **saída até volta** — do 1º envio ao retorno de tudo (antes do envio, projeta pela vigência; com equipamento ainda fora, projeta até o fim do contrato). (c) **Entrega até coleta** ficou de fora: o sistema não registra a data real de entrega nem de coleta (só datas agendadas) | Definida |
| RN-REC-07 | Término da cobrança: no modelo "datas do contrato", o fim da vigência (contrato sem data de fim: o retorno de tudo); no modelo "saída até volta", a data do último retorno quando nada mais está com o cliente. Vistoria não muda o término | Definida |
| RN-REC-08 | **Envio e retorno recalculam os ciclos futuros (Decisão de 2026-12-14).** Todo envio, retorno, edição de rascunho e renovação refaz os ciclos ainda não faturados conforme o modelo escolhido; ciclo faturado, baixado ou com título ativo nunca muda e o recálculo continua do dia seguinte ao último período faturado (no modelo "datas do contrato", o que falta do total é rateado pelos dias que faltam). Ciclo pendente que sobra é apagado, ou cancelado se já teve título ou documento fiscal estornado. Locação encerrada continua cobrando os ciclos pendentes dos dias usados (QA2-COM-069/074) | Definida |

---

## RN-OPE — Operação física

| ID | Regra | Status |
|----|-------|--------|
| RN-OPE-01 | Envios e retornos parciais mantêm saldo exato por item | Definida |
| RN-OPE-02 | Envio pode conter seriados e quantitativos no mesmo romaneio | Definida |
| RN-OPE-03 | Reserva → alocação → separação → envio = mesmo compromisso | Definida |
| RN-OPE-04 | Vistoria reprovada bloqueia liberação até resolução | Definida |
| RN-OPE-05 | Dano/perda gera registro + opções: cobrança, manutenção ou baixa | Definida |
| RN-OPE-06 | Substituição mantém contrato; unidade substituída segue fluxo retorno | Definida |
| RN-OPE-07 | Fotos/anexos obrigatórios quando política do tenant exigir | Definida |

---

## RN-TKT — Chamados e SLA

| ID | Regra | Status |
|----|-------|--------|
| RN-TKT-01 | Chamado persiste em `commercial_documents` com `type=ticket`; overlay operacional em `ticket_details` | Definida |
| RN-TKT-02 | `branch_id` obrigatório e filial ativa; SLA usa janela de atendimento **desta** filial | Definida |
| RN-TKT-03 | Se filial sem janela cadastrada e não for 24/7, SLA usa default da filial principal (seg–sex 08:00–18:00, timezone SP) | Definida |
| RN-TKT-04 | Minutos da política de SLA são hora útil quando `use_business_hours=true`; fora da janela e feriados não consomem minutos | Definida |
| RN-TKT-05 | Relógio de **resolução** pausa em situação `waiting` e fora do expediente; trechos `waiting` somados convertem minutos úteis pausados | Definida |
| RN-TKT-06 | Primeira resposta: `first_responded_at` ao ir para `in_progress` ou ocorrência `public`; due em hora útil | Definida |
| RN-TKT-07 | `parent_id`, se informado, deve ser locação ativa do mesmo cliente; asset/produto deve pertencer ao contrato | Definida |
| RN-TKT-08 | Transições somente as permitidas pela máquina de chamado; encerrar (`closed`) exige passar por `resolved` (exceto cancelar) | Definida |
| RN-TKT-09 | No máximo **um** intervalo aberto em `ticket_stage_intervals` por chamado; toda transição fecha o anterior e abre o novo | Definida |
| RN-TKT-10 | Reabertura (`resolved` → `in_progress`) incrementa `reopen_count` e abre novo intervalo (histórico preservado) | Definida |
| RN-TKT-11 | Conversão para O.S.: uma única filha `service_order` por chamado; origem permanece em fluxo de chamado até resolver/encerrar | Definida |
| RN-TKT-12 | Anexo de abertura: `collection=opening` no documento; anexo de ocorrência herda visibilidade da ocorrência | Definida |

---

## RN-FAT — Faturamento e fiscal

| ID | Regra | Status |
|----|-------|--------|
| RN-FAT-01 | Fatura ≠ contrato ≠ ciclo ≠ título ≠ NFS-e | Definida |
| RN-FAT-02 | Uma locação pode gerar várias faturas | Definida |
| RN-FAT-03 | Uma fatura pode gerar um ou mais títulos | Definida |
| RN-FAT-04 | Parametrização fiscal obrigatória antes de faturamento/emissão | Definida |
| RN-FAT-05 | NFS-e stub: rascunho → validação → simulação → PDF/XML interno | Definida |
| RN-FAT-06 | Retenções ISS/INSS/PIS/COFINS via atividades de serviço | Definida |
| RN-FAT-07 | Locação móvel: ISS não incide (SV 31); IBS/CBS integral 000/000001 | Definida |
| RN-FAT-08 | Remessa CFOP 5908/6908 (ou 5949) CST 41; retorno 1908/2908 | Definida |
| RN-FAT-09 | Serviços acessórios com item LC 116 correto (14.01, 14.06) | Definida |
| RN-FAT-10 | Coexistência 2026–2032: BC IVA exclui ICMS/ISS/PIS/COFINS; ICMS por dentro | Definida |
| RN-FAT-11 | Cronograma IBS/CBS: 2026 CBS 0,9% + IBS UF 0,1%; 2027+ via parâmetro Senado | Definida |
| RN-FAT-12 | Simples 2026 sem IBS/CBS no DAS (art. 348 III c) | Definida |
| RN-FAT-13 | Fato gerador contínuo privado: 1º entre parcela exigível e pagamento | Definida |
| RN-FAT-14 | Desconto incondicional sai da BC; condicional permanece | Definida |
| RN-FAT-15 | Par CST + cClassTrib obrigatório; default locação móvel 000/000001 | Definida |
| RN-FAT-16 | gTribRegular quando ind_gTribRegular=1 (CSTReg/cClassTribReg) | Definida |
| RN-FAT-17 | Grupos condicionados pelos indicadores oficiais cClassTrib | Definida |
| RN-FAT-18 | Ordem art. 7º-A LC 227 se mais de um instituto na operação | Definida |
| RN-FAT-19 | NFS-e locação móvel: cTribNac 99.04.01 + bensMoveis; não usar 14.01 | Definida |
| RN-FAT-20 | NFS-e locação imóvel: 99.03.01 + gLocacao/gAjusteBCLocImoveis | Definida |
| RN-FAT-21 | BC NFS-e distinta da NF-e: PIS/COFINS sobre vServ − desconto incondicional; ISS, PIS e COFINS saem só da base do IBS/CBS (LC 214) | Definida |
| RN-FAT-22 | pAliqEfet 4 casas; totais IBSCBSTot; cIndOp art. 11 | Definida |
| RN-FAT-23 | Caução fora da BC até apropriação; dano/multa/reembolso em linhas próprias | Definida |
| RN-FAT-24 | indDest=1 quando faturamento ≠ local de uso; NIF se tomador exterior | Definida |
| RN-FAT-25 | Copropriedade e CIB na locação imóvel; dVencOrig = vencimento do ciclo | Definida |
| RN-FAT-26 | BC NF-e UB16-10; frota no ativo usa CFOP remessa, não 5102 | Definida |
| RN-FAT-27 | Entidade Fatura distinta de ciclo, título e DF-e | Definida |
| RN-FAT-28 | Gerador de ciclos a partir da locação (RN-REC-01; premissas 37–38): `BillingCycleGeneratorService::rebuildRentalCycles` (ciclos ≤ 30 dias, pro rata diário, período cobrável da RN-REC-06/07). Decisão de 2026-12-14 | Definida |
| RN-FAT-29 | PIS/COFINS locação móveis próprios: cumulativo 0,65%+3% ou não cumulativo via `rental_pis_mode` da filial (Lei 10.833 art. 10 IX) | Definida |
| RN-FAT-30 | ISS exigibilidade 2 na locação móvel; serviço acessório = local prestação (LC 116 art. 3º) | Definida |
| RN-FAT-31 | Simples locadora Anexo V ou III (fator R ≥ 28%); CSOSN 400 na remessa | Definida |
| RN-FAT-32 | Ida 5908/6908 e retorno 1908/2908; CST 41 / CSOSN 400 | Definida |
| RN-FAT-33 | PCR 4,65% só na lista legal; não na locação pura (SC Cosit 410/2017) | Definida |
| RN-FAT-34 | Arredondamento: pAliq 4 casas, vBC/vTrib 2; tolerância SEFAZ 0,01 | Definida |
| RN-FAT-35 | infAdProd/bensMoveis: série, tag, contrato, período; uTrib da locação | Definida |
| RN-FAT-36 | Comodato = remessa; demonstração 5912; transferência 5152 + IBS 410002 | Definida |
| RN-FAT-37 | Indexação/aditivo recalcula BC na competência; antecipação art. 10 § 4º | Definida |
| RN-FAT-38 | Perda/baixa e venda de usado são fatos geradores distintos; substituição retorno+remessa | Definida |
| RN-FAT-39 | Identificar ente público por natureza jurídica; tpEnteGov; indIEDest=9 | Definida |
| RN-FAT-40 | IN 1234: União/EP/SEM 9,45% (6190); Estado/Município só IR 4,80%; SN dispensado; título líquido | Definida |
| RN-FAT-41 | Contrato misto: ratear aluguel (6190) vs serviço (linha própria/PCR) | Definida |
| RN-FAT-42 | Compra pública IBS/CBS: FG=pagamento; arts. 472–473; gCompraGov/gTribCompraGov | Definida |
| RN-FAT-43 | EP/SEM: IN 1234 sim; art. 473 confirmar caput vigente LC 214/227 | Definida |
| RN-FAT-44 | Empenho/processo/contrato na fatura; regularidade Lei 14.133 como gate | Definida |
| RN-FAT-45 | Operador acessório não gera INSS 11% nem PCR; cessão MO (flag) sim | Definida |
| RN-FAT-46 | Estorno de faturamento cancela o título (auditoria) e devolve o ciclo a `pending` para faturar de novo; ≠ cancelamento do ciclo | Definida |
| RN-FAT-47 | Grupo tributário: cada imposto (ICMS padrão, IPI, PIS, COFINS, IBS/CBS/IS) e cada regra por UF aceita configurações por filial emitente e/ou naturezas de operação; no cálculo prevalece (1) filial + natureza listada, (2) filial + qualquer natureza, (3) todas as filiais + natureza listada, (4) regra geral; regra geral da filial prevalece sobre regra “todas + natureza”; ICMS por UF mescla só campos preenchidos sobre o padrão escolhido | Definida |
| RN-FAT-48 | **NFC-e do PDV por filial (Decisão de 2026-12-14).** A emissão de NFC-e no PDV é configurada na filial (`branches.nfce_emission_enabled`, switch "Emitir NFC-e no PDV" na área fiscal da filial), não mais no tenant (a chave global `pdv.emit_nfce_mode` deixou de existir; na migração, global ligado ligou todas as filiais). Todos os caixas (`pdv_registers`) da filial seguem a filial e compartilham a mesma série e a mesma sequência de NFC-e (`fiscal_number_sequences` por filial + tipo `nfce` + série + ambiente; alocação com `lockForUpdate`, sem número repetido entre caixas). Filial ligada: a venda do PDV fica em aberto até a NFC-e ser autorizada. Filial desligada: a venda finaliza sem NFC-e. Só liga com certificado A1 válido, CSC + ID do CSC e numeração da NFC-e (série padrão, ambiente da filial); faltando algo, 422 com a lista do que falta. Filial nova nasce desligada | Definida |

Matriz operacional: [15 — Matriz fiscal brasileira](15-matriz-fiscal-brasileira.md).

---

## RN-FIN — Financeiro

| ID | Regra | Status |
|----|-------|--------|
| RN-FIN-01 | Contas pagar e receber = mesmo conceito título, direção diferente | Definida |
| RN-FIN-02 | Despesa paga imediatamente = título + baixa no mesmo fluxo | Definida |
| RN-FIN-03 | Baixa parcial reduz saldo; estorno reverte com motivo obrigatório | Definida |
| RN-FIN-04 | Estorno preserva registro original (compensação, não exclusão) | Definida |

### Devolução de venda

| ID | Regra | Status |
|----|-------|--------|
| RN-FIN-05 | Só se devolve o que saiu: a venda precisa estar aprovada (com baixa do estoque) ou finalizada, e cada item devolve até a quantidade que efetivamente saiu do estoque menos o já devolvido por devoluções não canceladas. Venda em rascunho, pendente ou aprovada sem baixa não é oferecida na busca e é recusada (422). Decisão de 2026-12-13 (QA2-COM-061). | Definida |
| RN-FIN-06 | O valor devolvido (crédito do cliente = devolução − troca) primeiro abate o saldo em aberto dos títulos a receber da venda, das parcelas mais distantes para as mais próximas (a parcela zerada sem baixa é cancelada; a zerada com baixa parcial fica quitada). Só o que exceder o saldo em aberto (o que o cliente já pagou) vira valor a devolver ou crédito ao cliente; o reembolso informado não pode passar desse excedente. O cancelamento da devolução desfaz o abatimento. Decisão de 2026-12-13 (QA2-FIN-008). | Definida |
| RN-FIN-07 | Devolução com efeito (entrada de estoque, abatimento, reembolso, troca) não se exclui: cancela-se com motivo (RN-AUD-02/05), estornando a entrada de estoque, desfazendo o abatimento, estornando as baixas do reembolso e cancelando os títulos e a venda de troca. O cancelamento é recusado se o estoque devolvido já foi consumido ou se a venda de troca tem NF-e autorizada. Só a devolução em rascunho pode ser excluída. Decisão de 2026-12-13 (QA2-COM-063). | Definida |

---

## RN-AUD — Auditoria e reversão

| ID | Regra | Status |
|----|-------|--------|
| RN-AUD-01 | Excluir rascunho: sem efeito externo | Definida |
| RN-AUD-02 | Cancelar: documento emitido sem liquidação total; libera compromissos | Definida |
| RN-AUD-03 | Estornar: operação com efeito financeiro/fiscal/estoque; compensação reversa | Definida |
| RN-AUD-04 | Registros com efeito nunca apagados silenciosamente | Definida |
| RN-AUD-05 | Motivo obrigatório em operações críticas | Definida |
| RN-AUD-06 | Interface, IA e integração obedecem as mesmas regras | Definida |

---

## RN-PRD — Produtos

| ID | Regra | Status |
|----|-------|--------|
| RN-PRD-01 | Tenant define padrão de modo de controle; produto pode sobrescrever | Definida |
| RN-PRD-02 | Mudança de modo de controle exige validação, permissão e auditoria | Definida |
| RN-PRD-03 | Quantitativo com estoque = quantidade + local | Definida |
| RN-PRD-04 | Quantitativo sem estoque = contratado/enviado/retornado/em posse | Definida |
| RN-PRD-05 | Pools venda/locação isolados para **bens seriados**; UI nunca soma saldos. **Quantitativo:** um único saldo físico (`stock_balances`), com descontos cruzados. A capacidade de locação é prateleira − reservado para venda + saídas de locação ainda não retornadas, e a venda só consome o que está na prateleira e não está comprometido com locação. Decisão de 2026-12-13 (QA2-COM-016). | Definida |
| RN-PRD-06 | Venda quantitativa consome apenas `stock_balances` (`track=sale`) | Definida |
| RN-PRD-07 | Venda de bem da frota exige `available`; transita para `sold` e grava `exit` rental | Definida |
| RN-PRD-08 | Transferência quantitativa afeta apenas pool de venda | Definida |

## RN-AST — Bens seriados

| ID | Regra | Status |
|----|-------|--------|
| RN-AST-01 | Depósito/filial editáveis no cadastro só se o bem não tem linhas em `stock_movements` | Definida |
| RN-AST-02 | Após 1ª movimentação, mudança de local só por transferência | Definida |
| RN-AST-03 | Transferência de bem exige status `available` (não com cliente) | Definida |
| RN-AST-04 | Toda movimentação física de venda ou locação grava em `stock_movements` com `track` | Definida |

---

## RN-UNQ — Unicidade de cadastros

Regras de identificadores únicos por tenant. Implementação: índice no banco + validação HTTP (422) + testes Pest.

| ID | Regra | Status |
|----|-------|--------|
| RN-UNQ-PAR-01 | CPF/CNPJ único no tenant (exceto merged); upsert de papel ao cadastrar novo papel | Implementada |
| RN-UNQ-PAR-02 | Documento estrangeiro único quando preenchido | Implementada |
| RN-UNQ-PAR-03 | E-mail e telefone **não** são únicos; detecção soft opcional para merge/UX | Definida |
| RN-UNQ-PAR-04 | Lead proíbe documento fiscal | Implementada |
| RN-UNQ-PRD-01 | SKU único entre produtos (`is_service=false`) quando preenchido | Implementada |
| RN-UNQ-PRD-02 | GTIN/EAN único entre produtos quando preenchido | Implementada |
| RN-UNQ-PRD-03 | SKU de variante único no tenant quando preenchido | Implementada |
| RN-UNQ-SRV-01 | SKU único entre serviços (`is_service=true`); não conflita com SKU de produto | Implementada |
| RN-UNQ-AST-01 | Número de série único por produto | Implementada |
| RN-UNQ-AST-02 | Etiqueta patrimonial (`asset_tag`) única no tenant quando preenchida | Implementada |
| RN-UNQ-ORG-01 | CNPJ de filial único no tenant quando preenchido | Implementada |
| RN-UNQ-ORG-02 | Apenas uma filial `is_main=true` por tenant | Implementada |
| RN-UNQ-ORG-03 | Código de depósito único no tenant | Implementada |
| RN-UNQ-CFG-01 | Código de unidade de medida único | Implementada |
| RN-UNQ-CFG-02 | Código do plano de contas único | Implementada |
| RN-UNQ-CFG-03 | Código de centro de custo único | Implementada |
| RN-UNQ-CFG-04 | Nome de tipo de endereço único; um `is_primary=true` | Implementada |
| RN-UNQ-CFG-05 | Nome de tipo de contato único | Implementada |
| RN-UNQ-CFG-06 | Nome de origem/classificação de parceiro único | Implementada |
| RN-UNQ-CFG-07 | Nome de etiqueta de produto único | Implementada |
| RN-UNQ-CFG-08 | Nome de forma de pagamento único | Implementada |
| RN-UNQ-CFG-09 | Nome de conta financeira único | Implementada |
| RN-UNQ-CFG-10 | Nome de categoria único entre irmãos (`parent_id` + `name`) | Implementada |
| RN-UNQ-CFG-11 | Chave de status customizado única por `entity_type` | Implementada |
| RN-UNQ-CFG-12 | Chave de campo extra única por `entity_type` + `scope` | Implementada |
| RN-UNQ-CFG-13 | E-mail de usuário único (central) | Implementada |
| RN-UNQ-MT-01 | CPF/CNPJ de tenant único no central (`tenants.document_digits`) | Implementada |
| RN-UNQ-CFG-14 | Nome de canal de venda único | Implementada |
| RN-UNQ-FIS-01 | Código NCM único | Implementada |
| RN-UNQ-FIS-02 | Par UF origem/destino único (alíquota interestadual) | Implementada |
| RN-UNQ-FIS-03 | `service_code` e `nbs_code` únicos em atividade de serviço quando preenchidos | Implementada |
| RN-UNQ-FIS-04 | Nome de modelo de contrato único no tenant | Implementada |
| RN-UNQ-FIS-05 | Catálogos fiscais sync — código único; sem CRUD manual tenant | Implementada |
| RN-UNQ-COM-01 | Nome de tabela de preços único no tenant | Implementada |
| RN-UNQ-COM-02 | Item de tabela único por `(price_table_id, product_id, variant)` | Implementada |
| RN-UNQ-COM-03 | Faixa de período única por item de tabela `(price_table_item_id, up_to_days)` | Implementada |
| RN-COM-PT-01 | Tabela de preços tem finalidade exclusiva: venda (`sale`) ou locação (`rental`) | Implementada |
| RN-COM-PT-02 | Apenas uma tabela padrão (`is_default`) por finalidade no tenant | Implementada |
| RN-COM-PT-03 | Tabela de locação exige faixas de dias (`period_brackets`) e preços por faixa | Implementada |
| RN-COM-PT-04 | Resolução de preço de locação usa a menor faixa `up_to_days` ≥ dias do período; acima da última faixa usa o preço da última | Implementada |
| RN-UNQ-TXN-01 | Formulários transacionais não exigem unicidade de cadastro | Definida |
| RN-UNQ-TXN-02 | Numeração de documentos via `(branch_id, document_type)` | Implementada |
| RN-UNQ-ELO-01 | Slug de página do construtor de telas único | Implementada |

---

## RN-IA — Agentes IA

| ID | Regra | Status |
|----|-------|--------|
| RN-IA-01 | IA usa permissões do usuário que acionou — nunca superiores | Definida |
| RN-IA-02 | Ações críticas exigem confirmação explícita | Definida |
| RN-IA-03 | IA não inventa disponibilidade ou valores | Definida |

---

## RN-AGT — Central de automação (agentes e fluxos)

| ID | Regra | Status |
|----|-------|--------|
| RN-AGT-01 | **Cargo (agente)** = missão, autonomia e política de ferramentas; **fluxo** = gatilho, condições e grafo de ações — entidades independentes | Implementada |
| RN-AGT-02 | Um fluxo pode referenciar vários cargos (nós `agent` com `agent_id`); não há “agente dono” obrigatório do fluxo | Implementada |
| RN-AGT-03 | Subfluxo (`nó flow` → `target_flow_id`) dispara job assíncrono; cadeia rastreável em `agent_runs` (`parent_run_id`, profundidade máx. configurável) | Implementada |
| RN-AGT-04 | Grafo com ciclo de subfluxos é rejeitado ao salvar | Implementada |
| RN-AGT-05 | Condição **API externa** usa ações `purpose=query`; mutações na ação **Conexão** usam `purpose=mutate`; respostas podem alimentar contexto do run | Implementada |
| RN-AGT-06 | Eventos `*.deleted` (venda, locação, chamado) podem configurar gatilho de fluxo | Implementada |
| RN-AGT-07 | Toda avaliação de disparo de fluxo registra rastro em `agent_runs`; quando não executa, `status=skipped` com `skip_reason` e metadados da avaliação | Implementada |

---

## RN-ELO — Construtor

| ID | Regra | Status |
|----|-------|--------|
| RN-ELO-01 | IA só usa componentes e operações cadastradas no catálogo | Implementada |
| RN-ELO-02 | Schema passa por validação de estrutura, segurança e permissões antes de renderizar | Implementada |
| RN-ELO-03 | v2: sem script/URL arbitrária no schema; v3: código gerado só no sandbox do construtor de telas, validado estaticamente antes de executar | Implementada |
| RN-ELO-04 | Chaves de APIs externas ficam somente no backend, criptografadas | Implementada |
| RN-ELO-05 | Telas publicadas respeitam permissões do usuário — O construtor de telas não amplia privilégios | Implementada |
| RN-ELO-06 | O construtor de telas consome somente `/api/v1/*` via `requestApi` — proibido controllers/rotas web para CRUD | Implementada |
| RN-ELO-07 | Tabelas extensão do construtor de telas usam prefixo `ext_`, schema declarativo validado (sem PHP da IA) e CRUD em `/api/v1/ext/{slug}` | Implementada |

---

## Template para novas regras

```markdown
| RN-XXX-NN | Descrição da regra | A definir / Definida / Implementada |
```

Atualizar [11 — Matriz de rastreabilidade](11-matriz-de-rastreabilidade.md) ao vincular RN a RF e telas.
