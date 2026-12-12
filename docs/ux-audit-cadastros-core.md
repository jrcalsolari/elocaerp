# Auditoria UX — Cadastros Core Gestão Hub

Documento de referência para melhorias de UX nos cadastros core. Matriz resumida por entidade.

## Princípios aplicados

1. Validação 100% via FormRequest (backend); front só exibe erros
2. CEP first + ViaCEP; CNPJ + ReceitaWS (API pública) para PJ
3. SearchSelect para FKs longas; Select para enums
4. FormField com borda vermelha + mensagem abaixo do input
5. Shell: top bar unificada (tabs + usuário); sidebar só navegação

## Matriz por entidade

| Entidade | Listagem | Create/Edit | Problemas corrigidos | Prioridade |
|----------|----------|-------------|----------------------|------------|
| **Parceiros** | Index + RoleIndex, TQL, modal | PartnerForm 8 abas | required HTML, CEP/CNPJ livre, erros parciais | Alta |
| **Produtos** | Index, TQL, modal | ProductForm 6-8 abas | unidade text, dimensões na aba errada | Alta |
| **Filiais** | Inline CRUD | Branches/Index | CNPJ sem máscara/consulta | Média |
| **Lookups** | Lookup/Index genérico | Inline | grid Tailwind dinâmico quebrado | Alta |
| **Depósitos** | Inline | Warehouses/Index | sem InputError | Média |
| **Situações** | Inline + pills | Statuses/Index | sem InputError | Média |
| **Usuários** | Inline | Users/Index | role cru, sem InputError | Média |
| **Campos extras** | Inline create only | CustomFields/Index | sem edit | Baixa |
| **Plano contas** | Inline | ChartOfAccounts/Index | parent select plano | Média |
| **Formas pagamento** | Inline | PaymentMethods/Index | sem InputError | Baixa |
| **Contas financeiras** | Inline | FinancialAccounts/Index | sem InputError | Baixa |

## Parceiro — campos

| Campo | Tipo recomendado | Validação backend |
|-------|------------------|-------------------|
| type | Select | required enum |
| name | TextInput | required |
| document | MaskedInput CPF/CNPJ | nullable, formato |
| email, phone | MaskedInput | nullable |
| origin, classification | Select lookup | nullable |
| credit_limit | CurrencyInput | numeric min:0 |
| addresses.*.zip_code | CEP first + ViaCEP | nullable |
| contacts.*.name | TextInput | required_with contacts |

## Produto — campos

| Campo | Tipo recomendado | Notas |
|-------|------------------|-------|
| unit, sale_unit | SearchSelect | settings.product-units |
| category_id | SearchSelect | hierárquico |
| peso/dimensões | Aba Detalhes | movido de Dados |
| preços | CurrencyInput | pt-BR |

## Padrão visual de erro

- Input com erro: `border-red-500 focus:ring-red-500`
- Mensagem: `InputError` imediatamente abaixo
- Multi-aba: auto-switch para aba com primeiro erro

## EntityRelationField (atalhos criar/editar)

Campos FK usam `EntityRelationField` com botões **+** (criar) e **✎** (editar) que abrem modal aninhado via `RelationModalProvider`. Após salvar, recarrega a prop Inertia (`optionsProp`) e seleciona o registro.

Registro: `resources/js/config/entityRelations.js` + `config/relation_entities.php`.

```jsx
<EntityRelationField
  relationKey="productUnit"
  value={data.unit}
  onChange={(v) => setData('unit', v)}
  options={productUnits}
/>
```

| Cenário | Componente interno |
|---------|-------------------|
| Lista curta | DropdownSelect (Headless UI Listbox) + botões +/✎ internos |
| Parceiro/produto | SearchSelect + API lookup + botões +/✎ internos |


- AppTopBar: tabs + ThemeToggle + UserAccountMenu dropdown
- Sidebar reorganizada: cadastros core vs auxiliares em Configurações
