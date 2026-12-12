# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

**Gestão Hub** — UX-first, multi-tenant rental/ERP system. Laravel 13 + PHP 8.3+ backend, React 18 + Inertia 2 frontend, database-per-tenant multi-tenancy (`stancl/tenancy`), realtime via Soketi (Pusher-protocol) + Laravel Echo. Includes a Flutter-less mobile pair of Expo/React Native apps for field service (`apps/field-technician`, `apps/field-manager`, shared code in `apps/field-shared`) and an AI layer with per-screen "copilot" agents plus an AI page builder ("Construtor de telas").

Demo login: `admin@gestaohub.test` / `password` (master user). Demo tenant `demo` at `http://demo.localhost` (add `127.0.0.1 demo.localhost` to `/etc/hosts`).

## Commands

Dev environment is Laravel Sail (Docker). Prefix PHP/artisan/npm commands with `./vendor/bin/sail` when Sail is running; plain commands below also work outside Sail.

```bash
# first-time setup
composer install && cp .env.example .env && php artisan key:generate
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm install --legacy-peer-deps
./vendor/bin/sail npm run dev

# full reset (central + tenants + demo seed)
./scripts/reset-dev.sh

# tests
./vendor/bin/sail artisan test                                   # full suite (Pest)
./vendor/bin/sail artisan test tests/Feature/Partner/XyzTest.php  # single file
./vendor/bin/sail artisan test --filter=test_name                # single test
vendor/bin/pest                                                  # equivalent, outside Sail

# lint / format
./vendor/bin/sail exec laravel.test vendor/bin/pint   # PHP formatter (required by CI, `pint --test`)

# frontend
./vendor/bin/sail npm run build   # required after any resources/js change before calling a UI task done
./vendor/bin/sail npm run dev     # vite dev server

# schema / permissions guardrails (also run in CI)
php artisan schema:check-comments --tenant=demo       # every tenant column needs a COLUMN_COMMENT
php artisan permissions:build-route-map --check        # every gated route must be in the permission map

# after changing tenant schema
./vendor/bin/sail artisan tenants:migrate-fresh --seed
```

CI (`.github/workflows/ci.yml`) runs, in order: `pint --test`, `pest`, `schema:check-comments --tenant=demo`, `permissions:build-route-map --check`, `npm run build`. A PR isn't done until all five pass.

Field apps (Expo, run from `apps/field-technician` or `apps/field-manager`):
```bash
npm run web:demo        # web build pointed at the demo tenant
npm run android:demo    # Android pointed at the demo tenant (10.0.2.2 emulator host)
```

## Architecture

### Multi-tenancy: central vs tenant

Two separate MySQL connections. **Central** (`database/migrations/`): tenants, domains, users, OAuth/Sanctum, permission tables, central fiscal catalogs. **Tenant** (`database/migrations/tenant/`): all business data, one database per tenant. `users.is_master` + pivot `tenant_user` control which tenants a user can reach; master reaches any tenant. Company (tenant) provisioning goes through `TenantProvisioningService` + `ProvisionTenantJob`, never ad hoc `Tenant::create()`. Tenant deletion goes through the same service (`$tenant->delete()` → `DeleteDatabase`) — **not** `HandlesModelDeletion` (that's for business entities, not the platform model).

Every tenant-table column requires a DB comment (`->comment()` in the migration, via `SchemaComments`/`ColumnCommentBuilder` helpers) — this is what lets the AI copilot introspect schema safely, and `schema:check-comments` enforces it in CI.

### The one rule that matters most: don't create parallel tables

The schema deliberately reuses a handful of core tables, discriminated by `type`/flags/STI, instead of one table per business concept. Creating `quotations`, `sales`, `tickets`, `shipments`, or `accounts_payable` as their own tables is treated as an architecture bug. Full reference: [docs/17-guia-implementacao-agentes.md §2](docs/17-guia-implementacao-agentes.md).

| Table | Discriminator | Unifies |
|---|---|---|
| `partners` | flags `is_lead/is_client/is_supplier/is_carrier/is_representative/is_employee` | lead, client, supplier, carrier, rep, employee |
| `products` | `is_service` + `control_mode` | physical product, service, kit, property |
| `commercial_documents` | `type` (`CommercialDocumentType`) | quotation, rental, sale, purchase order, purchase quote, service order, ticket, sale return — "contract" is just `type=rental` |
| `commercial_documents` (logística) | `type` (`reservation`\|`shipment`\|`rental_return`\|`inspection`) | Models `OperationalCommitment`, `Shipment`, `ReturnEntry`, `Inspection` on the same table |
| `financial_titles` | `type` (`receivable`\|`payable`) | AR and AP |
| `fiscal_documents` | `type` (`nfe`,`nfse`,`nfce`,`nf_purchase`,`rental_invoice`) | all fiscal docs |
| `stock_movements` | `type` + `track` (`sale`\|`rental`) | ledger for both sale and rental stock |
| `status_definitions` | `entity_type` | per-entity, tenant-customizable status catalog |
| `custom_field_definitions`/`custom_field_values` | `entity_type` | EAV custom fields |

Soft deletes are used on business entities instead of hard deletes; destructive actions go through `EntityDeletionService`/`HandlesModelDeletion` (blocks if dependents exist) or, where there's a financial/operational effect, `EntityCancellationService`/`HandlesModelCancellation` (cancel/reverse, never delete — see `financial_settlement_reversals`).

### Backend layering

```
routes/web.php          authenticated tenant routes
app/Http/Controllers/   thin: request → service → Inertia/redirect (no business logic here)
app/Http/Requests/      validation
app/Services/           business rules, state transitions, side effects, domain events
app/Support/Http/       ListQuery, TQL filtering, modal-prop resolution, delete/cancel traits
app/Support/Tql/        {Entity}TqlFields.php — field-level filter definitions
app/Models/             Eloquent, UUID PKs (App\Models\Model base uses HasUuids)
app/Enums/              backed string enums with label()
app/Events/             broadcast events (ShouldBroadcastNow for instant UX), always dispatched from Services
```

Domain events are broadcast on tenant-scoped private channels, `tenant.{tenantId}.{scope}` (cockpit, notifications.{userId}, commercial.{docId}, tickets, lists, stock.{warehouseId}, etc.), authorized in `routes/channels.php` by checking `tenancy()->initialized` + `tenant('id')`. Full channel map and the Soketi env vars are in `.cursor/rules/realtime-soketi.mdc`.

### Frontend: workspace tabs + modal overlays (not normal page routing)

This is the UX pattern almost every screen follows, and it is easy to get wrong without reading it first:

- Sidebar clicks never use `<Link>` — they call `openTab({ route, title, icon })` (`resources/js/config/routeTabs.js`: `sidebarMenu` + `routeTabMeta`). Tabs persist in `sessionStorage`. The Cockpit tab never closes.
- Routes matching `/\.(create|edit|show|wizard)$/` are **modals**, not separate pages/tabs. The visible URL stays on the `.index` route; create/edit/show happen as an overlay (`ListModalOverlay`, `useWorkspaceModal`) using an Inertia reload with `preserveUrl: true`, state carried in the request body (`POST /inertia/workspace`, `_target_route`) — never as query params in the address bar.
- Any new listing route needs an entry in both `routeTabMeta` and (if menu-visible) `sidebarMenu` in the same PR, plus a size/mode entry in `entityPresentation.js`. Skipping this is the most common way a new screen "half-works".
- Copy an existing sibling screen rather than inventing a pattern: `Settings/Lookup/Index.jsx` (simple lookup), `Settings/PaymentMethods` (auxiliary CRUD with its own form), `Financial/Titles/Index.jsx` (rich listing + overlay), `Commercial/Rentals/Index.jsx` (commercial document). Documented exceptions that are real pages, not overlays: `operation.tickets.show`, Construtor studio, PDV terminal (`PdvShell`), profile/API tokens.
- HTTP from a screen is always Inertia (`useForm`, `router`); axios is only used inside the Echo authorizer (`resources/js/echo.js`).

The full, current checklist for adding a CRUD screen or a commercial/financial/operational entity — including the UX-Senior "≤6 fields on first paint" rules — is [docs/17-guia-implementacao-agentes.md §6–8, §17](docs/17-guia-implementacao-agentes.md). Read it before building a new screen; it is kept up to date and is more authoritative than inferring patterns from a single existing file.

### AI copilot agents (per-screen assistants)

Built on `laravel/ai`. Each screen that has an AI assistant defines a `ScreenAgentDefinition` (`app/Ai/Contracts/ScreenAgentDefinition.php`) implementation in `app/Ai/Agents/*CopilotAgent.php` (e.g. `PartnerCopilotAgent`, `ProductCopilotAgent`, `CashFlowCopilotAgent`). `ScreenAgentRegistry` looks agents up by key; `ScreenAgentRunner` builds the screen `AiAssistantContext`, runs the agent against conversation history, and persists results (including remembered entities and pending-approval mutations) back onto the `AiConversation`.

Conventions baked into every agent's `instructions()`:
- Fetch the live DB schema (with FK graph + column comments) via a `Get*SchemaTool` before reading/writing, rather than relying on memorized structure — this is why tenant columns must have comments.
- Mutating tools go through a UI confirmation/approval step, never silently (`AiPendingApprovalService`).
- Tool registries live in `app/Ai/Support/*ToolRegistry.php`; per-entity tools in `app/Ai/Tools/{Entity}/`.

### Construtor (AI-generated pages)

A separate AI subsystem (`config/construtor.php`, `resources/js/construtor-pages/`, `resources/js/construtor-preview/`) that generates custom report/dashboard pages from schema + natural language, either as a declarative `schema` render or compiled `codegen` (toggle: `CONSTRUTOR_DEFAULT_RENDER_MODE`). Published Construtor pages surface in the sidebar via the `construtorMenu` Inertia share. Vite is configured to alias `@construtor/page` and to always watch `resources/js/construtor-pages/` (see `vite.config.js`) since that directory is written to at runtime.

### Testing

Pest, two base cases: `Tests\TestCase` for `Feature`/`Browser` (full app), `Tests\LightTestCase` for `Unit` (skips heavy bootstrapping). `tests/Pest.php` disables Vite for all of them. Tenant-aware helpers live in `tests/Helpers/TenantHelpers.php`:
- `actingAsTenantUser($user = null)` — logs in as (default: the demo admin), ensuring tenant `demo` is initialized and the user has tenant membership/role.
- `withTenant(fn)` — initializes tenant `demo` for the callback, ends tenancy afterward.

`phpunit.xml` is the canonical suite config (sqlite, `BROADCAST_CONNECTION=null`, pt_BR locale). Several other `phpunit-*.xml` files at the repo root are scoped configs from individual past feature waves — not part of the standard test/CI path; ignore them unless specifically asked to use one.

## Where to look for domain/product spec

`docs/` is the canonical, standalone functional spec (traceable `RF-xxx`/`RN-xxx`/`CA-xxx` IDs) — see [docs/README.md](docs/README.md) for the index. Most relevant when extending domain behavior:
- [docs/17-guia-implementacao-agentes.md](docs/17-guia-implementacao-agentes.md) — the canonical *implementation* guide for AI agents (screens, routes, tables, checklists); more detailed than this file and takes precedence on UI/routing conventions.
- [docs/16-schema-comentarios-banco.md](docs/16-schema-comentarios-banco.md) — tenant column comment conventions.
- [docs/02-glossario-do-dominio.md](docs/02-glossario-do-dominio.md) / [docs/04-regras-de-negocio.md](docs/04-regras-de-negocio.md) / [docs/05-estados-e-transicoes.md](docs/05-estados-e-transicoes.md) — domain glossary, business rules, state machines.
- [docs/18-field-service.md](docs/18-field-service.md) — field service module backing the Expo apps.

`.cursor/rules/*.mdc` are standing project rules (consult official docs before implementing; no workarounds; realtime/Soketi conventions; mandatory testing before declaring a task done — including a real browser pass at `http://localhost`, not just green tests).

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `vendor/bin/sail composer show --direct` to list direct dependencies with versions, or `vendor/bin/sail composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev` or `vendor/bin/sail composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `vendor/bin/sail artisan route:list`). Use `vendor/bin/sail artisan list` to discover available commands and `vendor/bin/sail artisan [command] --help` to check parameters.
- Inspect routes with `vendor/bin/sail artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `vendor/bin/sail artisan config:show app.name`, `vendor/bin/sail artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `vendor/bin/sail artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `vendor/bin/sail artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== sail rules ===

# Laravel Sail

- This project runs inside Laravel Sail's Docker containers. You MUST execute all commands through Sail.
- Start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`.
- Open the application in the browser by running `vendor/bin/sail open`.
- Always prefix PHP, Artisan, Composer, and Node commands with `vendor/bin/sail`. Examples:
    - Run Artisan Commands: `vendor/bin/sail artisan migrate`
    - Install Composer packages: `vendor/bin/sail composer install`
    - Execute Node commands: `vendor/bin/sail npm run dev`
    - Execute PHP scripts: `vendor/bin/sail php [script]`
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v2

- Use all Inertia features from v1 and v2. Check the documentation before making changes to ensure the correct approach.
- New features: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `vendor/bin/sail artisan list` and check their parameters with `vendor/bin/sail artisan [command] --help`.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `vendor/bin/sail artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/sail bin pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test --format agent`, simply run `vendor/bin/sail bin pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `vendor/bin/sail artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `vendor/bin/sail artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/sail bin pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

=== spatie/laravel-activitylog/core rules ===

# spatie/laravel-activitylog

Activity logging package for Laravel. Logs model events and manual activities to a database table.

## Key Concepts

- **Activity**: An Eloquent model (`Spatie\Activitylog\Models\Activity`) storing log entries with subject, causer, event, attribute_changes, and properties.
- **Subject**: The model being acted upon (polymorphic `subject_type`/`subject_id`).
- **Causer**: The model that caused the action, typically the authenticated user (polymorphic `causer_type`/`causer_id`).
- **LogOptions**: Fluent configuration object returned by `getActivitylogOptions()` on models using the `LogsActivity` trait.
- **ActivityEvent**: Enum with cases `Created`, `Updated`, `Deleted`, `Restored`.
- **`attribute_changes`** column: stores `{"attributes": {...}, "old": {...}}` for tracked model changes.
- **`properties`** column: stores custom user data set via `withProperties()`.

## Traits

### `LogsActivity`

Add to models to automatically log create/update/delete events. Optionally implement `getActivitylogOptions()` to configure which attributes to track (defaults to logging events without attribute changes).

```php
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Article extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
```

### `CausesActivity`

Add to user/causer models. Provides `activitiesAsCauser()` relationship.

### `HasActivity`

Combines `LogsActivity` and `CausesActivity`. Provides `activities()`, `activitiesAsSubject()`, and `activitiesAsCauser()`.

## Manual Logging

```php
activity()
    ->performedOn($article)
    ->causedBy($user)
    ->event(ActivityEvent::Updated)
    ->withProperties(['key' => 'value'])
    ->log('Article was updated');
```

## LogOptions Methods

| Method | Description |
|--------|-------------|
| `logFillable()` | Log all fillable attributes |
| `logAll()` | Log all attributes |
| `logOnly(array)` | Log specific attributes |
| `logExcept(array)` | Exclude attributes |
| `logOnlyDirty()` | Only log changed attributes |
| `dontLogEmptyChanges()` | Skip logging when no tracked attributes changed |
| `dontLogIfAttributesChangedOnly(array)` | Ignore updates that only change these attributes |
| `useLogName(string)` | Set custom log name |
| `setDescriptionForEvent(Closure)` | Custom description per event |
| `useAttributeRawValues(array)` | Store raw (uncast) values |

## Querying Activities

```php
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Enums\ActivityEvent;

Activity::forEvent(ActivityEvent::Created)->get();
Activity::causedBy($user)->get();
Activity::forSubject($article)->get();
Activity::inLog('orders')->get();
```

## Setting the causer

Override the causer for a block of code:

```php
use Spatie\Activitylog\Facades\Activity;

Activity::defaultCauser($admin, function () {
    // all activities here are caused by $admin
});

// or set globally for the rest of the request
Activity::defaultCauser($admin);
```

## Disabling Logging

```php
activity()->withoutLogging(function () {
    // no activities logged here
});
```

## Accessing Changes and Properties

```php
$activity = Activity::latest()->first();

// Tracked model changes (set automatically by LogsActivity)
$activity->attribute_changes; // Collection: {"attributes": {...}, "old": {...}}

// Custom user data (set via withProperties)
$activity->properties; // Collection
$activity->getProperty('key'); // single value
```

## Custom Activity Model

Set `activity_model` in `config/activitylog.php` to a class that extends `Model` and implements `Spatie\Activitylog\Contracts\Activity`. Use a custom model for custom table names or database connections.

## Customizing Actions

The package uses action classes (`LogActivityAction`, `CleanActivityLogAction`) that can be extended and swapped via config:

```php
// config/activitylog.php
'actions' => [
    'log_activity' => \App\Actions\CustomLogActivityAction::class,
    'clean_log' => \App\Actions\CustomCleanAction::class,
],
```

Custom action classes must extend the originals. Override protected methods (`save()`, `beforeActivityLogged()`, `resolveDescription()`, etc.) to customize behavior.

## Configuration

Key config options in `config/activitylog.php`:
- `enabled`: Master on/off switch (env: `ACTIVITYLOG_ENABLED`)
- `clean_after_days`: Days to keep records for `activitylog:clean` command
- `default_log_name`: Default log name (string)
- `default_auth_driver`: Auth driver for causer resolution
- `include_soft_deleted_subjects`: Include soft-deleted subjects
- `activity_model`: Custom Activity model class
- `default_except_attributes`: Globally excluded attributes
- `actions.log_activity`: Action class for logging activities
- `actions.clean_log`: Action class for cleaning old activities

</laravel-boost-guidelines>
