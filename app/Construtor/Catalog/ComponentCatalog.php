<?php

namespace App\Construtor\Catalog;

/**
 * Inventário de componentes React do ERP para o prompt do Construtor de telas.
 * Escaneia resources/js/Components e classifica: preferred | ok | shell.
 */
final class ComponentCatalog
{
    /** @var list<string> */
    private const PREFERRED = [
        'DataTable', 'Metric', 'Chart', 'PrimaryButton', 'SecondaryButton', 'DangerButton',
        'TextInput', 'InputLabel', 'InputError', 'Checkbox', 'CompactFormModal', 'ModuleTabsShell',
        'EmptyState', 'SearchSelect', 'Select', 'CurrencyInput', 'MaskedInput', 'FormField',
        'FormGrid', 'FormSection', 'StatusBadge', 'Icon', 'ListSummaryChips', 'PaginationNav',
        'KanbanBoard', 'KanbanColumn', 'KanbanCard', 'FileDropzone', 'ToggleSwitch',
        'TableRowActions', 'ShowDetailField', 'ShowSection',
    ];

    /** @var list<string> */
    private const SHELL_PATTERNS = [
        'AppTopBar', 'WorkspaceTab', 'Auth/', 'Ai/', 'CommandPalette/', 'Construtor/',
        'NotificationBell', 'UserAccountMenu', 'SidebarShortcutsHint', 'Help/', 'NavLink',
        'ResponsiveNavLink', 'ApplicationLogo', 'ThemeToggle', 'AppErrorBoundary',
        'Cockpit/', 'ModuleListPage', 'ListModalOverlay', 'RelationModalStack',
        'EntityRelationModalRenderer', 'FlashToast', 'Dropdown.jsx',
    ];

    public static function toPrompt(): string
    {
        $preferred = self::preferredKitPrompt();
        $inventory = self::fullInventoryPrompt();
        $hooks = self::hooksPrompt();

        return <<<PROMPT
## Catálogo de componentes React do ERP

Use **sempre** componentes deste catálogo. Tailwind só para layout (`grid`, `flex`, `gap`, `space-y`).

### Kit preferido (use por padrão — contratos completos abaixo)

{$preferred}

### Inventário completo (todos os arquivos em resources/js/Components)

{$inventory}

### Hooks (@/hooks/*)

{$hooks}

### Contratos do kit preferido (props essenciais)

**DataTable** — `columns[{key,label,sortable?,render?}]`. Listagens API: `sort`, `direction`, `onSort` (query `sort` + `direction` no GET), `paginator`, `onPageChange`, `onPerPageChange`. Colunas com `render` usam `key` do campo real no banco (ex.: `status`, não `status_label`).
Relação aninhada **obrigatório** `render`: `render: (row) => row.product?.name ?? '—'`. Nunca `key: 'product'` sem render (objeto na célula quebra o React). Datas: `render: (row) => formatDateTime(row.created_at)`.

**Metric** — `label`, `value`, `format="currency"|"number"`, `loading`, `hint`. `value` só número.

**Chart** — `chartType="pie"|"bar"|"line"`, `title`, `series=[{label,value,color?}]`, `format`, `loading`, `headerActions`. `label` é **string**. Nunca importe Highcharts.

**CompactFormModal** — `show`, `title`, `onClose`, `maxWidth`, `children`, `headerActions`, `zIndex`. Detalhe: `ShowDetailField`, não `<div>SKU: …`.

**ShowDetailField** — `import { ShowDetailField } from '@/Components/RecordShow/ShowPrimitives'` — `label`, `value` (string/número).

**ShowSection** — mesmo módulo — `title`, `icon?`, `children`.

**ModuleTabsShell** — `tabs[{id,label,icon?}]`, `activeTab`, `onTabChange`, `children`.

**SearchSelect** — `value` (UUID/`id` da opção), `onChange(nextId)`, `options=[{ id, name }]`, `placeholder`, `hasError`, `asyncSearch?`. Default lê `opt.id` e `opt.name`/`opt.label`. **Proibido** `{ value, label }` no option.

**Select** / **CurrencyInput** / **MaskedInput** — props padrão de input controlado + `hasError`.

**FormField** — `label`, `error`, `children` (wrapper de campo).

**FormGrid** — `columns={1|2}`, `children`.

**StatusBadge** — `value={row.status}` e `entityType="product"` (ou `labels`/`tones` manuais). **Não** tem props `label`/`tone`. Alternativa: texto `row.status_label`.

**TableRowActions** — `import TableRowActions from '@/Components/TableRowActions'` — menu da linha (`actions` / `extraActions`).

**EmptyState** — `title`, `message`, `onAction`, `actionLabel`.

**formatDateTime / formatDate** — `import { formatDateTime, formatDate } from '@/utils/datetime'`. Timestamps (`created_at`) → `formatDateTime`. Datas de negócio (`due_date`) → `formatDate`. **Proibido** `new Date(x).toLocaleDateString()` (vira "Invalid Date").

**KanbanBoard** — `columns=[{ key, label, color?, items, count, alwaysVisible?, sums? }]`, `renderCard(row, column?)`, `amountKey`, `loading`, `onCardClick(row)`, `onCardMove(row, fromColumnKey, toColumnKey)`, `cardActions(row)`. **Prop é `label`, não `title`.** Todas as colunas recebidas são exibidas, inclusive com `count` 0 (`Nenhum registro`). **Não** monte `KanbanColumn`/`KanbanCard` fora do board. **Drag-and-drop:** passe `onCardMove` — o board habilita arrastar cards entre colunas (HTML5 DnD). Mantenha `cardActions` como alternativa. Em `onCardMove`, POST/PATCH/DELETE na API ext de placement e `reload()`. Cards: prefira `DefaultKanbanCardBody` + `formatMoney` para `amountKey`. Board com colunas do usuário: ERP (cards) + ext (colunas + placements) — ver playbook §10.

**formatMoney** — `import { formatMoney } from '@/utils/money'` → `formatMoney(row.amount)` para exibir moeda pt-BR.

**FileDropzone** — `onFiles`, `accept`, `maxFiles`.

**useConfirm** — `import { useConfirm } from '@/Components/ConfirmDialog'` → `await confirm({ title, message, variant })`.

**Import barrel:** `import { DataTable, Metric, Chart, ... } from '@/Components'` ou path direto `@/Components/Form/SearchSelect`.

**Shell (não use em Page.tsx):** componentes marcados `shell` dependem do app Inertia/Echo/workspace — existem no repo mas quebram no preview sandbox.
PROMPT;
    }

    /**
     * @return list<array{path: string, import: string, tier: string, purpose: string}>
     */
    public static function scan(): array
    {
        $base = base_path('resources/js/Components');
        $items = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file instanceof \SplFileInfo || ! $file->isFile()) {
                continue;
            }

            $filename = $file->getFilename();

            if (! preg_match('/\.(jsx|js)$/', $filename)) {
                continue;
            }

            $relative = str_replace($base.'/', '', $file->getPathname());
            $relative = str_replace('\\', '/', $relative);

            if ($relative === 'index.js') {
                continue;
            }

            $importPath = '@/Components/'.preg_replace('/\.(jsx|js)$/', '', $relative);
            $name = basename($relative, '.jsx');
            $name = basename($name, '.js');
            $tier = self::classifyTier($relative, $name);
            $purpose = self::purposeFor($relative, $name);

            $items[] = [
                'path' => $relative,
                'import' => $importPath,
                'tier' => $tier,
                'purpose' => $purpose,
            ];
        }

        usort($items, fn (array $a, array $b) => strcmp($a['import'], $b['import']));

        return $items;
    }

    private static function preferredKitPrompt(): string
    {
        $lines = [];
        foreach (self::PREFERRED as $name) {
            $lines[] = "- `{$name}`";
        }

        return implode("\n", $lines);
    }

    private static function fullInventoryPrompt(): string
    {
        $rows = [];
        foreach (self::scan() as $item) {
            $rows[] = sprintf(
                '| `%s` | %s | %s |',
                $item['import'],
                $item['tier'],
                $item['purpose'],
            );
        }

        return "| Import | Tier | Propósito |\n|--------|------|----------|\n".implode("\n", $rows);
    }

    private static function hooksPrompt(): string
    {
        return <<<'HOOKS'
| Hook | Preview | Notas |
|------|---------|-------|
| `useClickOutside` | OK | Fechar popover/dropdown |
| `useConditionalFields` | OK | Visibilidade condicional de campos |
| `useCepLookup` / `useCnpjLookup` / `useNcmLookup` | Parcial | Chamam APIs — use `/api/v1/lookups/*` ou `/api/v1/brazilian/*` |
| `useBulkSelection` | OK | Seleção em massa em DataTable |
| `useListQuery` / `useListLoading` / `useCrudListPage` | Shell | Dependem de Inertia reload |
| `useWorkspaceModal` / `useCancelListPage` | Shell | Overlay de lista nativa |
| `useTenantChannel` / `useKanbanRealtime` | Shell | Echo/WebSocket |
| `useAiAssistant` / `useCockpitVoiceAgent` | Shell | Assistente IA do app |
| `useCommandPaletteSearch` / `useSidebarCollapsed` | Shell | Chrome do app |
HOOKS;
    }

    private static function classifyTier(string $relativePath, string $name): string
    {
        if (in_array($name, self::PREFERRED, true)) {
            return 'preferred';
        }

        foreach (self::SHELL_PATTERNS as $pattern) {
            if (str_contains($relativePath, $pattern) || $relativePath === $pattern || str_ends_with($relativePath, $pattern)) {
                return 'shell';
            }
        }

        if (str_starts_with($relativePath, 'RecordShow/') || str_contains($relativePath, 'RecordShow')) {
            return 'ok';
        }

        if (str_starts_with($relativePath, 'Form/')) {
            return 'ok';
        }

        if (str_starts_with($relativePath, 'Filters/') || str_starts_with($relativePath, 'Kanban/')) {
            return 'ok';
        }

        if (in_array($name, ['Modal', 'ConfirmDialog', 'HighchartsChart'], true)) {
            return 'ok';
        }

        return 'ok';
    }

    private static function purposeFor(string $relativePath, string $name): string
    {
        $map = [
            'DataTable' => 'Tabela paginada do ERP',
            'Metric' => 'Card de métrica numérica',
            'Chart' => 'Gráfico Highcharts (pie/bar/line)',
            'SearchSelect' => 'Select com busca async',
            'StatusBadge' => 'Chip de status colorido',
            'CompactFormModal' => 'Modal de formulário/detalhes',
            'ModuleTabsShell' => 'Abas internas de formulário',
            'EmptyState' => 'Estado vazio ilustrado',
            'KanbanBoard' => 'Board Kanban',
            'FilterBuilder' => 'Construtor de filtros TQL',
            'AttachmentManager' => 'Upload/lista de anexos',
            'TableRowActions' => 'Menu de ações da linha da tabela',
            'ShowDetailField' => 'Campo rótulo/valor de detalhe (modal)',
            'ShowSection' => 'Seção de detalhe no modal',
        ];

        if (isset($map[$name])) {
            return $map[$name];
        }

        if (str_contains($relativePath, 'Cockpit/')) {
            return 'Widget do cockpit (shell — não use em Page gerada)';
        }

        if (str_contains($relativePath, 'Construtor/')) {
            return 'Runtime Construtor studio (shell)';
        }

        if (str_contains($relativePath, 'Ai/')) {
            return 'Assistente IA do app (shell)';
        }

        return 'Componente UI do ERP';
    }

    /**
     * @return list<string>
     */
    public static function preferredNames(): array
    {
        return self::PREFERRED;
    }
}
