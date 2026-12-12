# Matriz fiscal brasileira — Gestão Hub

Referência única para parametrização, simulação e emissão. Consultar **antes** de codificar alíquota, CST, CFOP ou retenção.

Motor: `TaxEngineService` + `LineClassifier` + `WithholdingEngine` + `IcmsGoodsCalculator` + `NfsePayloadBuilder` + `ReformXmlBuilder`.
Catálogos oficiais IBS/CBS: banco **central** (`fiscal_cst_ibs_cbs`, `fiscal_class_trib`, `fiscal_cred_pres`, `fiscal_rate_calendar`), sync via `CentralFiscalCatalogSeeder` / `FiscalCatalogSyncService`.

---

## Contrato de cobertura (100% do domínio Gestão Hub)

**Coberto nesta entrega** = toda legislação que incide nas operações do ERP:

- Faturar locação móvel/imóvel, remessa/retorno, venda peça/usado (NF-e/NFC-e), serviço LC 116
- Retenções (ISS fonte, PCR, IN 1234, INSS cessão MO)
- Payload oficial NFS-e nacional: `tribMun` (tribISSQN, tpRetISSQN, exigISSQN, locais), `tribFed` (NT 007), `regTrib`, `totTrib` (Lei 12.741)
- Grupo UB IBS/CBS + legado ICMS/PIS/COFINS/IPI no snapshot/XML interno (RN-FAT-05)

**Fora do produto** (documentado, não entra no ERP): IRPJ/CSLL sobre lucro, folha/eSocial, IPTU/IPVA do bem, IOF, importação, CT-e/MDF-e, SPED apuração (EFD/Reinf/DCTF).

**Etapa 10** (integração, não legislação): transmissão ADN/SEFAZ, DANFE/QR ao vivo, certificado A1.

---

## 1. Operações do domínio locação

| Operação | Documento | CFOP / cTribNac | ICMS | ISS (NFS-e) | PIS/COFINS | IBS/CBS |
|----------|-----------|-----------------|------|-------------|--------------|---------|
| Remessa do bem (ida) | NF-e | 5908/6908 | CST 41 / CSOSN 400 | — | — | 410/410999 (não onerosa) |
| Retorno do bem | NF-e | 1908/2908 | CST 41 | — | — | — |
| Fatura de aluguel móvel | NFS-e nacional | **99.04.01** + gLocBensMoveis | — | tribISSQN=4, exig=2, tpRet=1 | regime | 000/000001 |
| Fatura aluguel imóvel | NFS-e | **99.03.01** + gLocacao | — | não incidência | regime | 200/200027 (70%) |
| Manutenção / conservação | NFS-e | LC 116 **14.01** | — | tribISSQN=1, local prestação | PCR se lista | conforme serviço |
| Montagem / operador acessório | NFS-e | 14.06 | — | tributável; PCR **não** | — | grupo serviço |
| Venda de peça/usado | NF-e / NFC-e | 5102/6102 | CST + ST/FCP/DIFAL | — | Não cumulativo LR | 000/000001 |
| Comodato | NF-e remessa | 5908 | CST 41 | — | — | 410999 |

**Regra:** remessa ≠ fatura de aluguel ≠ serviço acessório. Nunca somar ICMS + PIS + CBS na mesma base.

### Matriz NFS-e tribMun (tributação própria vs retida)

| Operação | tribISSQN | exigISSQN | tpRetISSQN | vISSQN |
|----------|-----------|-----------|------------|--------|
| Aluguel móvel | 4 (não incidência) | 2 | 1 (própria) | 0 |
| Aluguel imóvel | 4 | 2 | 1 | 0 |
| Serviço 14.01 | 1 (tributável) | da atividade | 1 ou **2** se tomador retém | > 0 |
| Serviço 14.06 operador | 1 | da atividade | 1 ou 2 | > 0 |

`tpRetISSQN=1` = tributação **própria** (prestador recolhe). `2` = retido pelo tomador (`Partner.withholds_iss`).

---

## 2. Tomador privado vs setor público

| Tomador | Retenção federal (locação móvel) | Base legal | IBS/CBS compra pública |
|---------|----------------------------------|------------|------------------------|
| PJ privada | PCR 4,65% **não** incide (SC Cosit 410/2017) | Lei 10.833 art. 30 + IN 459 | FG art. 10 § 3º |
| União / autarquia / fundação federal / EP / SEM | **9,45%** código **6190** | IN RFB 1.234 Anexo I | FG = **pagamento** |
| Estado / DF / Município | **Só IR 4,80%** | IN 1234 art. 2º-A | Idem |
| Emitente Simples Nacional | Dispensa IN 1234 (art. 4º XI) | IN 1234 art. 6º | Art. 472 exc. SN/MEI |

**Título financeiro:** valor **líquido** após retenções (IN 1234 art. 11).

---

## 3. Cronograma IBS/CBS (transição)

| Ano | CBS | IBS UF | IBS Mun | Observação |
|-----|-----|--------|---------|------------|
| 2026 | 0,9% | 0,1% | 0% | Simples sem IBS/CBS no DAS |
| 2027–2032 | rampa | rampa | rampa | Redutor gov 50% a partir 2027 |
| 2033 | extinção ICMS/ISS legado | — | — | — |

Alíquotas do calendário central (`fiscal_rate_calendar`).

---

## 4. Pares CST + cClassTrib (locação)

| Cenário | CST | cClassTrib | Grupo XML |
|---------|-----|------------|-----------|
| Locação equipamento | 000 | 000001 | gIBSUF, gIBSMun, gCBS |
| Locação imóvel 70% | 200 | 200027 | + gRed 70% |
| Remessa ao locatário | 410 | **410999** | sem vTrib |
| Transferência mesma PJ | 410 | 410002 | sem vTrib |
| Suspensão / exportação | 550 | 550001 | pode exigir gTribRegular |

Catálogo completo na central; tela filtra por indicadores SVRS e DFe (`indNFe`, `indNFCe`, `indNFSe`).

---

## 5. Ordem de cálculo (motor)

1. Classificar linha (aluguel, serviço, mercadoria, frete, caução).
2. Legacy: ICMS (por dentro na mercadoria) + PIS/COFINS + ISS serviço.
3. Reforma: par CST+cClassTrib do catálogo central → pRed → vTrib; remessa zera IBS/CBS.
4. NFS-e: `NfsePayloadBuilder` → tribMun + tribFed + regTrib + totTrib.
5. Retenções → título líquido; `InvoiceService` usa mesmo contexto do simulador.

---

## 6. Parametrização mínima (RN-FAT-04)

- Filial: CRT, regime, IE, IBGE, `rental_iss_policy`
- Parceiro: documento, endereço IBGE, `ind_final`, `withholds_iss`, esfera gov
- Atividade serviço: `iss_exigibility`, `incidence_ibge`, `taxation_code`, `nbs_code`
- Grupo tributário: par CST + cClassTrib (validação central RN-FAT-15/17)

---

## 7. Biblioteca legal

- [LC 116/2003](https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp116.htm), [SV 31](https://portal.stf.jus.br/jurisprudencia/sumariosumulas.asp?base=26&sumula=1286)
- [Portal NFS-e NT 004/007](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc)
- [Classificação Tributária SVRS](https://dfe-portal.svrs.rs.gov.br/Cff/ClassificacaoTributaria)
- [Lei 12.741/2012](https://www.planalto.gov.br/ccivil_03/_ato2011-2014/2012/lei/l12741.htm)
- [LC 214/2025](https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp214.htm)

---

## 8. Onde parametrizar (NBS, ICMS interestadual, ISS)

| Campo / regra | Onde cadastrar | Vai para |
|---|---|---|
| **cNBS** | Fiscal → Atividades de serviço (`nbs_code`, catálogo central) | DPS `tribMun.cNBS` |
| **cTribMun** | Atividade de serviço (`taxation_code`) | DPS `tribMun.cTribMun` |
| **exigISSQN / tpImunidade / nProcesso** | Atividade de serviço | DPS `tribMun` |
| **IBGE incidência** | Atividade (`incidence_ibge`) | `cLocPrestacao` / `cLocIncid` |
| **Retenção ISS** | Parceiro (`withholds_iss`) | `tpRetISSQN=2` |
| **Política ISS locação** | Filial (`rental_iss_policy`) | `tribISSQN` locação |
| **UF origem emitente** | Filial (`address.state`) | ICMS/DIFAL origem |
| **Alíquota interna por UF** | Grupo tributário → aba **Estados** | ICMS destino |
| **Alíq. interestadual 7/12%** | Catálogo central `fiscal_interstate_rates` (origem filial × destino cliente) | DIFAL `pICMSInter` |
| **FCP / ST por UF** | Aba Estados (`fcp_rate`, `st_mva_percent`, `st_rate`) | NF-e mercadoria |
| **Consumidor final / indIEDest** | Parceiro ou simulador | Gatilho DIFAL |
| **Origem mercadoria** | Produto (`origin`) | NF-e item |
| **Par CST + cClassTrib** | Grupo tributário → IBS/CBS (filtrado por DFe) | Snapshot UB |
| **CFOP interno / interestadual** | Natureza de operação | NF-e mercadoria |
| **Lei 12.741** | Filial `settings.p_tot_trib_*` | `totTrib.vTotTrib` |

---

## 9. Status de conformidade

**100% do domínio fiscal Gestão Hub implementado nesta entrega**

- Catálogo IBS/CBS central com indicadores e flags DFe
- Catálogos centralizados: NBS (~30 códigos), ind_op, alíquotas interestaduais CONFAZ
- Tela tributação condicional (IBS/CBS + ICMS ST/FCP/diferimento/DIFAL BC mode)
- Validação backend par CST↔cClassTrib + gTribRegular/cCredPres
- Motor unificado: legacy + reforma UB, remessa/retorno/demo/transferência, PIS parametrizável por filial
- ICMS mercadoria: FCP, ST, DIFAL (BC única/dupla), CST 51 diferimento, tabela 7/12% central
- NFS-e NT 004: tribMun/tribFed/tribFedLines/regTrib/totTrib, DPS multi-linha, tpRetPisCofins
- Gate RN-FAT-04: NBS, IBGE, UF filial, par IBS/CBS, wizard service_activity, empenho público
- Wizard locação: atividade LC 116, operation_type, usage_location_ibge, indexação
- Filial: Lei 12.741 p_tot_trib_*, rental_pis_mode, settings JSON
- LineClassifier: NBS default locação, caução RN-FAT-23, used_asset RN-FAT-38, ind_dest RN-FAT-24
- ReformXmlBuilder: gLocBensMoveis só locação, gLocacao+copropriedade CIB, FCP/ST/gCompraGov NF-e UB
- Lc227InstituteOrder art. 7º-A; UbTotalsValidator regra 1115; FiscalRounding half-even RN-FAT-34
- FiscalDocumentBuilder: impostos FCP/ST/DIFAL persistidos, rateio IBS/CBS proporcional por linha
- Testes: FiscalGapsTest, TaxEngineTest, FiscalComplianceTest (20+ cenários)

**Fora (Etapa 10 / escopo produto)**
- Autorização real ADN/SEFAZ, DANFE/QR, contingência
- SPED/EFD/Reinf/DCTF apuração
- Tabela CONFAZ/CEST completa por UF (27 RICMS)
- CT-e / MDF-e / Duimp

---

## 10. Rastreabilidade RN-FAT

| RN | Tema |
|----|------|
| RN-FAT-04 | Gate parametrização |
| RN-FAT-05 | Stub XML interno correto |
| RN-FAT-07 | SV 31 locação móvel |
| RN-FAT-15 | Par CST + cClassTrib |
| RN-FAT-17 | Indicadores condicionam tela |
| RN-FAT-19–20 | NFS-e 99.04.01 / 99.03.01 |
| RN-FAT-21 | BC NFS-e distinta |
| RN-FAT-30 | exigISSQN locação vs serviço |
| RN-FAT-33 | PCR 14.06=false |
| RN-FAT-45 | Operador acessório sem PCR |

Ver [04 — Regras de negócio](04-regras-de-negocio.md).
