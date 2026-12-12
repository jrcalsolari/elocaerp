# 16 — Comentários de schema no banco (tenant)

Comentários padronizados em colunas e tabelas MySQL das bases **tenant**, expostos ao agente IA via introspecção (`DatabaseSchemaCatalog`) e validados por automação (`schema:check-comments`).

## Modelo híbrido

| Camada | Fonte | Conteúdo |
|--------|-------|----------|
| **Estrutura** | `COLUMN_COMMENT` / `TABLE_COMMENT` no MySQL | Tipos, FKs, enums, formatos |
| **Comportamento** | Catálogos PHP (`PartnerFieldCatalog`, `PartnerRelationCatalog`, etc.) | Fluxos, merge parcial, confirmação UI, aliases PT |

A `GetPartnerSchemaTool` **mescla** as duas camadas — comentários DB não substituem catálogos de comportamento.

## Formato do comentário de coluna

```
{Propósito de negócio em 1 frase}. {Metadados opcionais}
```

Metadados (separados por ponto):

| Prefixo | Uso | Exemplo |
|---------|-----|---------|
| `Enum:` | Valores codificados | `Enum: pf=Pessoa física; pj=Pessoa jurídica` |
| `FK:` | Chave estrangeira com constraint | `FK: partners.id` |
| `FK lógica:` | Vínculo sem constraint DB | `FK lógica: address_types.name` |
| `Formato:` | Representação esperada | `Formato: 8 dígitos sem máscara` |
| `Ref:` | Enum/classe PHP | `Ref: App\Enums\PartnerType` |

### Exemplos (domínio parceiros)

| Coluna | Comentário |
|--------|------------|
| `partners.type` | Tipo de pessoa do parceiro. Enum: pf=Pessoa física; pj=Pessoa jurídica; foreign=Estrangeiro; simplified=Simplificado. Ref: App\Enums\PartnerType |
| `partner_addresses.type` | Finalidade do endereço. Valores do catálogo address_types.name (ex.: Principal, Cobrança). FK lógica: address_types.name |
| `partner_addresses.is_primary` | Indica endereço principal/sede. Apenas um true por parceiro |
| `partners.ind_ie_dest` | Indicador IE do destinatário (NFe). Enum: 1=Contribuinte ICMS; 2=Contribuinte isento; 9=Não contribuinte |

Colunas técnicas (`id`, `created_at`, `updated_at`, `deleted_at`) podem ter comentário curto ou ficar omitidas no gate de cobertura — ver `config/schema_comments.php` → `skip_columns`.

## Onde editar

Comentários entram **inline** na migration que **cria ou adiciona** a coluna — **sem** migrations novas só para comentário e **sem** `doctrine/dbal` / `->change()`.

```php
use App\Enums\PartnerType;
use App\Support\Schema\ColumnCommentBuilder;
use App\Support\Schema\SchemaComments;

$table->string('type', 20)
    ->default('pj')
    ->comment(ColumnCommentBuilder::forEnum('Tipo de pessoa do parceiro', PartnerType::class));

$table->uuid('id')->primary()->comment(SchemaComments::PK);
```

Comentário de tabela (opcional, recomendado em `Schema::create` principais):

```php
$table->comment('Parceiro comercial — cliente, fornecedor, lead, etc.');
```

## Helpers PHP

| Classe | Papel |
|--------|-------|
| `App\Support\Schema\ColumnCommentBuilder` | Monta comentários com enum, FK, formato, Ref |
| `App\Support\Schema\ColumnCommentParser` | Parse de `COLUMN_COMMENT` para a introspecção |
| `App\Support\Schema\SchemaComments` | Atalhos para PK, timestamps, FKs comuns |

Gerar enum a partir de `BackedEnum::label()`:

```php
ColumnCommentBuilder::forEnum('Tipo de pessoa do parceiro', PartnerType::class);
```

## Workflow local

Após editar migrations tenant:

```bash
./vendor/bin/sail artisan tenants:migrate-fresh --seed
./vendor/bin/sail artisan schema:check-comments --tenant=demo
```

**Atenção:** quem já rodou migrations localmente precisa de `migrate-fresh` para recriar colunas com comentários.

Validação SQL manual:

```sql
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_COMMENT
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = 'tenantdemo'
  AND COLUMN_COMMENT = ''
  AND COLUMN_NAME NOT IN ('id', 'created_at', 'updated_at', 'deleted_at');
-- deve retornar 0 linhas após cobertura completa
```

## Comandos Artisan

| Comando | Função |
|---------|--------|
| `schema:check-comments` | Falha se coluna de negócio estiver sem comentário (MySQL: `INFORMATION_SCHEMA`; SQLite em testes: revisão estática das migrations, limitada às tabelas do manifesto `domains`) |
| `schema:enum-comment` | Sugere/atualiza trecho Enum: a partir de enums PHP |

## Grafo recursivo (agente IA)

`DatabaseSchemaCatalog::resolveGraph()` percorre FKs outbound a partir das tabelas raiz do domínio (`config/schema_comments.php` → `graph.root_tables`), com profundidade configurável (default 2, teto 4).

Configuração: `config/schema_comments.php` → `graph`.

## Referências

- Plano interno: schema DB comentado para IA
- Catálogos: `app/Ai/Catalog/PartnerFieldCatalog.php`, `PartnerRelationCatalog.php`
- Tool: `app/Ai/Tools/GetPartnerSchemaTool.php`
