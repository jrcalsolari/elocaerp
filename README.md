# Gestão Hub

ERP de locação UX-first — Laravel + Inertia React + multi-tenant + **realtime Soketi**.

## Requisitos

- Docker + Docker Compose (via **Laravel Sail**)
- Node.js 22+ (build de assets)

## Setup com Laravel Sail

```bash
composer install
cp .env.example .env
# Ajuste APP_KEY se necessário: php artisan key:generate

./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm install --legacy-peer-deps
./vendor/bin/sail npm run dev
```

Reset completo (central + tenants + seed demo):

```bash
./scripts/reset-dev.sh
```

> O usuário MySQL do Sail só tem acesso ao banco central. Criar empresas (database-per-tenant) exige `CREATE`/`DROP` em bancos `tenant%`. O script `docker/mysql/20-grant-tenant-databases.sh` aplica isso **só** na primeira inicialização do volume. Em volume já existente, rode:
> ```bash
> ./scripts/grant-tenant-mysql.sh
> ```
> `./scripts/reset-dev.sh` também concede esses privilégios antes do seed.

Aplicação: **http://localhost**  
Mailpit: **http://localhost:8025**  
Soketi (WebSocket): **ws://localhost:6001**

### Alias Sail (opcional)

```bash
alias sail='./vendor/bin/sail'
```

## Login demo

- **E-mail:** admin@gestaohub.test
- **Senha:** password

## Stack

| Camada | Tecnologia |
|--------|------------|
| Backend | Laravel 13, PHP 8.5 |
| Frontend | React + Inertia |
| Multi-tenant | stancl/tenancy (MySQL database-per-tenant) |
| Realtime | **Soketi** + Laravel Broadcasting + Laravel Echo |
| Dev | Laravel Sail (MySQL, Redis, Mailpit, Soketi) |

## Realtime (Soketi)

- Broadcasting via driver `pusher` apontando para Soketi
- Canais privados por tenant: `tenant.{id}.cockpit`, etc.
- Cockpit exibe indicador **Tempo real** quando conectado
- Regra persistente: `.cursor/rules/realtime-soketi.mdc`

Variáveis principais (`.env`):

```env
BROADCAST_CONNECTION=pusher
PUSHER_HOST=soketi          # dentro do Docker
VITE_PUSHER_HOST=localhost  # browser
PUSHER_PORT=6001
```

## Rotas principais

| Rota | Descrição |
|------|-----------|
| `/cockpit` | Dashboard com widgets realtime |
| `/partners` | Parceiros + filtros TQL |
| `/products` | Produtos |
| `/fiscal/tax-groups` | Grupos de tributação |
| `/stock` | Estoque |

## Multi-tenancy

- Dev: middleware `InitializeDemoTenant` inicializa tenant `demo`
- Produção: subdomínio `{tenant}.gestaohub.test`

## Documentação

Especificação funcional em [`docs/`](docs/).

## Testes

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail exec laravel.test vendor/bin/pint
./vendor/bin/sail npm run build
```
