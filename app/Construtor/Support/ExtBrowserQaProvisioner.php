<?php

namespace App\Construtor\Support;

use App\Construtor\Codegen\CodegenStudioService;
use App\Construtor\Schema\SchemaArtifactsStorage;
use App\Enums\ConstrutorRenderMode;
use App\Models\ConstrutorPage;
use App\Models\ConstrutorSchemaTable;
use App\Models\User;
use App\Services\Construtor\ConstrutorPublishService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ExtBrowserQaProvisioner
{
    public function __construct(
        private readonly CodegenStudioService $codegen,
        private readonly ConstrutorPublishService $publish,
    ) {}

    /**
     * @return array{
     *     page: ConstrutorPage,
     *     applied: bool,
     *     slugs: list<string>,
     * }
     */
    public function provision(
        string $scenarioId,
        User $user,
        bool $publishToMenu = false,
        ?string $extSlugSuffix = null,
    ): array {
        $definition = $this->definition($scenarioId);
        $slug = $definition['page_slug'];
        $extSlugs = $this->resolveExtSlugs($definition['base_slugs'], $extSlugSuffix);

        $publishedSlug = Str::slug($definition['name']);
        ConstrutorPage::query()
            ->where(function ($query) use ($slug, $publishedSlug) {
                $query->where('slug', $slug)->orWhere('slug', $publishedSlug);
            })
            ->each(fn (ConstrutorPage $p) => $p->forceDelete());
        $this->resetExtSchemaArtifacts($extSlugs, $extSlugSuffix === null);

        $page = ConstrutorPage::query()->create([
            'name' => $definition['name'],
            'slug' => $slug,
            'icon' => $definition['icon'],
            'schema' => [
                'name' => $definition['name'],
                'layout' => ['type' => 'page', 'id' => 'page-root', 'components' => []],
            ],
            'render_mode' => ConstrutorRenderMode::Codegen,
            'status' => 'draft',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $filePath = 'pages/'.$page->id.'/Page.tsx';
        $tsx = $definition['tsx']($extSlugs);

        $result = $this->codegen->apply($page, $user, "QA provision {$scenarioId}", [
            'assistantMessage' => "Tela QA {$scenarioId} provisionada.",
            'files' => [$filePath => $tsx],
            'schemaOperations' => $definition['schemaOperations']($extSlugs),
        ]);

        if (! ($result['applied'] ?? false)) {
            throw new \RuntimeException(
                "Falha ao provisionar {$scenarioId}: ".implode(' ', $result['errors'] ?? [$result['message'] ?? 'unknown']),
            );
        }

        $page = $page->fresh();

        if ($publishToMenu) {
            $this->publish->publish($page, $user, [
                'name' => $definition['name'],
                'menu_section' => 'Relatórios',
                'menu_label' => $definition['menu_label'],
                'required_permissions' => ['construtor.use'],
            ]);
        }

        return [
            'page' => $page->fresh(),
            'applied' => true,
            'slugs' => $extSlugs,
        ];
    }

    /**
     * @param  list<string>  $baseSlugs
     * @return list<string>
     */
    private function resolveExtSlugs(array $baseSlugs, ?string $suffix): array
    {
        if ($suffix === null || $suffix === '') {
            return $baseSlugs;
        }

        return array_map(fn (string $slug) => $slug.'_'.$suffix, $baseSlugs);
    }

    /**
     * @return list<string>
     */
    public function scenarioIds(): array
    {
        return array_keys($this->definitions());
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $scenarioId): array
    {
        $definitions = $this->definitions();

        if (! isset($definitions[$scenarioId])) {
            throw new \InvalidArgumentException("Cenário ext QA desconhecido: {$scenarioId}");
        }

        return $definitions[$scenarioId];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function definitions(): array
    {
        return [
            'E01' => [
                'name' => 'QA E01 ext obras',
                'menu_label' => 'QA E01',
                'page_slug' => 'xqa-e01-ext-obras',
                'icon' => 'table',
                'base_slugs' => ['xqa_e01_obras'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Obras QA',
                        'columns' => [
                            ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título'],
                            ['name' => 'notes', 'type' => 'text', 'nullable' => true, 'comment' => 'Notas'],
                            ['name' => 'budget', 'type' => 'decimal', 'nullable' => true, 'comment' => 'Orçamento'],
                            ['name' => 'active', 'type' => 'boolean', 'required' => true, 'comment' => 'Ativa'],
                            ['name' => 'started_at', 'type' => 'date', 'nullable' => true, 'comment' => 'Início'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE01Obras($slugs[0]),
            ],
            'E02' => [
                'name' => 'QA E02 ext projetos',
                'menu_label' => 'QA E02',
                'page_slug' => 'xqa-e02-ext-projetos',
                'icon' => 'table',
                'base_slugs' => ['xqa_e02_projetos'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Projetos QA',
                        'columns' => [
                            ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome do projeto'],
                            ['name' => 'partner_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'partners.id', 'comment' => 'Cliente'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE02Projetos($slugs[0]),
            ],
            'E03' => [
                'name' => 'QA E03 ext + produto',
                'menu_label' => 'QA E03',
                'page_slug' => 'xqa-e03-ext-produto',
                'icon' => 'table',
                'base_slugs' => ['xqa_e03_refs'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Refs produto QA',
                        'columns' => [
                            ['name' => 'label', 'type' => 'string', 'required' => true, 'comment' => 'Rótulo'],
                            ['name' => 'product_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'products.id', 'comment' => 'Produto'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE03ProductRef($slugs[0]),
            ],
            'E04' => [
                'name' => 'QA E04 ext + usuário',
                'menu_label' => 'QA E04',
                'page_slug' => 'xqa-e04-ext-usuario',
                'icon' => 'table',
                'base_slugs' => ['xqa_e04_users'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Registros usuário QA',
                        'columns' => [
                            ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
                            ['name' => 'owner_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'users.id', 'comment' => 'Usuário'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE04UserRef($slugs[0]),
            ],
            'E05' => [
                'name' => 'QA E05 ext + depósito',
                'menu_label' => 'QA E05',
                'page_slug' => 'xqa-e05-ext-deposito',
                'icon' => 'table',
                'base_slugs' => ['xqa_e05_refs'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Refs depósito QA',
                        'columns' => [
                            ['name' => 'label', 'type' => 'string', 'required' => true, 'comment' => 'Rótulo'],
                            ['name' => 'warehouse_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'warehouses.id', 'comment' => 'Depósito'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE05WarehouseRef($slugs[0]),
            ],
            'E06' => [
                'name' => 'QA E06 kanban a pagar + ext',
                'menu_label' => 'QA E06',
                'page_slug' => 'xqa-e06-pagar-ext',
                'icon' => 'columns',
                'base_slugs' => ['xqa_e06_columns', 'xqa_e06_placements'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Colunas pagar QA',
                        'columns' => [
                            ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome da coluna'],
                            ['name' => 'order', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
                        ],
                    ],
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[1],
                        'label' => 'Posições pagar QA',
                        'columns' => [
                            ['name' => 'financial_title_id', 'type' => 'uuid', 'required' => true, 'fk' => 'financial_titles.id', 'comment' => 'Título'],
                            ['name' => 'column_id', 'type' => 'uuid', 'required' => true, 'fk' => $slugs[0].'.id', 'comment' => 'Coluna'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE06KanbanFinancial($slugs[0], $slugs[1], 'payable', 'Kanban a pagar + ext'),
            ],
            'E07' => [
                'name' => 'QA E07 alter_table ext',
                'menu_label' => 'QA E07',
                'page_slug' => 'xqa-e07-alter-ext',
                'icon' => 'table',
                'base_slugs' => ['xqa_e07_alter'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Alter QA',
                        'columns' => [
                            ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
                        ],
                    ],
                    [
                        'action' => 'alter_table',
                        'slug' => $slugs[0],
                        'add_columns' => [
                            ['name' => 'score', 'type' => 'integer', 'nullable' => true, 'comment' => 'Pontuação'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE07AlterScores($slugs[0]),
            ],
            'E08' => [
                'name' => 'QA E08 kanban 100% ext',
                'menu_label' => 'QA E08',
                'page_slug' => 'xqa-e08-ext-kanban',
                'icon' => 'columns',
                'base_slugs' => ['xqa_e08_columns', 'xqa_e08_tasks'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Colunas kanban QA',
                        'columns' => [
                            ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título da coluna'],
                            ['name' => 'position', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
                        ],
                    ],
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[1],
                        'label' => 'Tarefas kanban QA',
                        'columns' => [
                            ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título da tarefa'],
                            ['name' => 'column_id', 'type' => 'uuid', 'required' => true, 'fk' => $slugs[0].'.id', 'comment' => 'Coluna'],
                            ['name' => 'position', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem na coluna'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE08KanbanExt($slugs[0], $slugs[1]),
            ],
            'E09' => [
                'name' => 'QA E09 kanban receber + ext',
                'menu_label' => 'QA E09',
                'page_slug' => 'xqa-e09-receber-ext',
                'icon' => 'columns',
                'base_slugs' => ['xqa_e09_columns', 'xqa_e09_placements'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Colunas receber QA',
                        'columns' => [
                            ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome da coluna'],
                            ['name' => 'order', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
                        ],
                    ],
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[1],
                        'label' => 'Posições receber QA',
                        'columns' => [
                            ['name' => 'financial_title_id', 'type' => 'uuid', 'required' => true, 'fk' => 'financial_titles.id', 'comment' => 'Título'],
                            ['name' => 'column_id', 'type' => 'uuid', 'required' => true, 'fk' => $slugs[0].'.id', 'comment' => 'Coluna'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE09KanbanReceber($slugs[0], $slugs[1]),
            ],
            'E10' => [
                'name' => 'QA E10 ext pai/filho',
                'menu_label' => 'QA E10',
                'page_slug' => 'xqa-e10-ext-hier',
                'icon' => 'table',
                'base_slugs' => ['xqa_e10_groups', 'xqa_e10_items'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Grupos QA',
                        'columns' => [
                            ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome do grupo'],
                        ],
                    ],
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[1],
                        'label' => 'Itens QA',
                        'columns' => [
                            ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
                            ['name' => 'group_id', 'type' => 'uuid', 'required' => true, 'fk' => $slugs[0].'.id', 'comment' => 'Grupo'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE10ParentChild($slugs[0], $slugs[1]),
            ],
            'E11' => [
                'name' => 'QA E11 tipos ext',
                'menu_label' => 'QA E11',
                'page_slug' => 'xqa-e11-ext-tipos',
                'icon' => 'table',
                'base_slugs' => ['xqa_e11_types'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Tipos QA',
                        'columns' => [
                            ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Título'],
                            ['name' => 'payload', 'type' => 'json', 'nullable' => true, 'comment' => 'JSON'],
                            ['name' => 'ref_id', 'type' => 'uuid', 'nullable' => true, 'comment' => 'UUID ref'],
                            ['name' => 'happened_at', 'type' => 'datetime', 'nullable' => true, 'comment' => 'Quando'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE11Types($slugs[0]),
            ],
            'E12' => [
                'name' => 'QA E12 cleanup ext',
                'menu_label' => 'QA E12',
                'page_slug' => 'xqa-e12-ext-cleanup',
                'icon' => 'table',
                'base_slugs' => ['xqa_e12_cleanup'],
                'schemaOperations' => fn (array $slugs) => [
                    [
                        'action' => 'create_table',
                        'slug' => $slugs[0],
                        'label' => 'Cleanup QA',
                        'columns' => [
                            ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
                        ],
                    ],
                ],
                'tsx' => fn (array $slugs) => $this->tsxE12Cleanup($slugs[0]),
            ],
        ];
    }

    private function tsxE01Obras(string $extSlug): string
    {
        $listPath = "/api/v1/ext/{$extSlug}";

        return <<<TSX
import React, { useCallback, useEffect, useState } from 'react';
import { paginatorFromListResponse, requestApi } from '@/utils/apiV1Client';
import { DataTable, PrimaryButton, CompactFormModal, TextInput, Checkbox, useConfirm } from '@/Components';
import { formatDateTime } from '@/utils/datetime';

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [paginator, setPaginator] = useState({ data: [], current_page: 1, last_page: 1, per_page: 10, total: 0, links: [] });
    const [modalOpen, setModalOpen] = useState(false);
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState({ title: '', notes: '', budget: '', active: true, started_at: '' });
    const confirm = useConfirm();

    const loadPage = useCallback(async () => {
        setLoading(true);
        try {
            const payload = await requestApi({ method: 'GET', path: '{$listPath}', query: { per_page: 20 } });
            setPaginator(paginatorFromListResponse(payload));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadPage();
    }, [loadPage]);

    const openEdit = (row) => {
        setSelected(row);
        setForm({
            title: row?.title ?? '',
            notes: row?.notes ?? '',
            budget: row?.budget ?? '',
            active: Boolean(row?.active),
            started_at: row?.started_at ?? '',
        });
        setModalOpen(true);
    };

    const save = async () => {
        const body = { ...form, budget: form.budget === '' ? null : Number(form.budget) };
        if (selected?.id) {
            await requestApi({ method: 'PATCH', path: `{$listPath}/\${selected.id}`, body });
        } else {
            await requestApi({ method: 'POST', path: '{$listPath}', body });
        }
        setModalOpen(false);
        loadPage();
    };

    const remove = async () => {
        if (!selected?.id || !await confirm({ title: 'Excluir', message: 'Confirma exclusão da obra?', variant: 'danger' })) {
            return;
        }
        await requestApi({ method: 'DELETE', path: `{$listPath}/\${selected.id}` });
        setModalOpen(false);
        loadPage();
    };

    return (
        <div className="space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">Obras (ext)</h1>
                <PrimaryButton onClick={() => openEdit(null)}>Nova obra</PrimaryButton>
            </div>
            <DataTable
                columns={[
                    { key: 'title', label: 'Título' },
                    { key: 'budget', label: 'Orçamento', render: (row) => (row.budget != null ? `R$ \${Number(row.budget).toFixed(2)}` : '—') },
                    { key: 'active', label: 'Ativa', render: (row) => (row.active ? 'Sim' : 'Não') },
                    { key: 'started_at', label: 'Início', render: (row) => (row.started_at ? formatDateTime(row.started_at) : '—') },
                ]}
                paginator={paginator}
                loading={loading}
                emptyState={{ title: 'Nenhuma obra', message: 'Cadastre uma obra.' }}
                onRowClick={openEdit}
            />
            <CompactFormModal show={modalOpen} title={selected ? 'Editar obra' : 'Nova obra'} onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Título" value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} required />
                    <TextInput label="Notas" value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
                    <TextInput label="Orçamento" type="number" value={form.budget} onChange={(e) => setForm({ ...form, budget: e.target.value })} />
                    <Checkbox label="Ativa" checked={form.active} onChange={(e) => setForm({ ...form, active: e.target.checked })} />
                    <TextInput label="Início" type="date" value={form.started_at} onChange={(e) => setForm({ ...form, started_at: e.target.value })} />
                    <div className="flex justify-end gap-2">
                        {selected && <PrimaryButton type="button" onClick={remove}>Excluir</PrimaryButton>}
                        <PrimaryButton type="button" onClick={save}>Salvar</PrimaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE02Projetos(string $extSlug): string
    {
        $listPath = "/api/v1/ext/{$extSlug}";
        $clientsPath = '/api/v1/partners/clients';

        return <<<TSX
import React, { useCallback, useEffect, useState } from 'react';
import { normalizeListResponse, paginatorFromListResponse, requestApi } from '@/utils/apiV1Client';
import { DataTable, PrimaryButton, CompactFormModal, TextInput, SearchSelect, useConfirm } from '@/Components';

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [paginator, setPaginator] = useState({ data: [], current_page: 1, last_page: 1, per_page: 10, total: 0, links: [] });
    const [clients, setClients] = useState([]);
    const [modalOpen, setModalOpen] = useState(false);
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState({ name: '', partner_id: '' });
    const confirm = useConfirm();

    const loadClients = useCallback(async () => {
        const payload = await requestApi({ method: 'GET', path: '{$clientsPath}', query: { per_page: 100 } });
        const normalized = normalizeListResponse(payload);
        setClients((normalized.data ?? []).map((row) => ({ id: row.id, name: row.name })));
    }, []);

    const loadPage = useCallback(async () => {
        setLoading(true);
        try {
            const payload = await requestApi({ method: 'GET', path: '{$listPath}', query: { per_page: 20 } });
            setPaginator(paginatorFromListResponse(payload));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadClients();
        loadPage();
    }, [loadClients, loadPage]);

    const openCreate = () => {
        setSelected(null);
        setForm({ name: '', partner_id: '' });
        setModalOpen(true);
    };

    const openEdit = (row) => {
        setSelected(row);
        setForm({ name: row.name ?? '', partner_id: row.partner_id ?? '' });
        setModalOpen(true);
    };

    const save = async () => {
        if (selected?.id) {
            await requestApi({ method: 'PATCH', path: `{$listPath}/\${selected.id}`, body: form });
        } else {
            await requestApi({ method: 'POST', path: '{$listPath}', body: form });
        }
        setModalOpen(false);
        loadPage();
    };

    const remove = async () => {
        if (!selected?.id) {
            return;
        }
        if (!await confirm({ title: 'Excluir projeto', message: 'Confirma a exclusão?', variant: 'danger' })) {
            return;
        }
        await requestApi({ method: 'DELETE', path: `{$listPath}/\${selected.id}` });
        setModalOpen(false);
        loadPage();
    };

    return (
        <div className="space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">Projetos (ext)</h1>
                <PrimaryButton onClick={openCreate}>Novo projeto</PrimaryButton>
            </div>
            <DataTable
                columns={[
                    { key: 'name', label: 'Nome' },
                    { key: 'partner_id', label: 'Cliente', render: (row) => clients.find((c) => c.id === row.partner_id)?.name ?? '—' },
                ]}
                paginator={paginator}
                loading={loading}
                emptyState={{ title: 'Nenhum projeto', message: 'Cadastre um projeto na tabela ext.' }}
                onRowClick={openEdit}
            />
            <CompactFormModal show={modalOpen} title={selected ? 'Editar projeto' : 'Novo projeto'} onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Nome" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
                    <SearchSelect label="Cliente" value={form.partner_id} onChange={(id) => setForm({ ...form, partner_id: id })} options={clients} />
                    <div className="flex justify-end gap-2">
                        {selected && (
                            <PrimaryButton type="button" onClick={remove}>
                                Excluir
                            </PrimaryButton>
                        )}
                        <PrimaryButton type="button" onClick={save}>
                            Salvar
                        </PrimaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE08KanbanExt(string $columnsSlug, string $tasksSlug): string
    {
        return <<<TSX
import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { normalizeListResponse, requestApi } from '@/utils/apiV1Client';
import KanbanBoard from '@/Components/Kanban/KanbanBoard';
import { PrimaryButton, TextInput, CompactFormModal } from '@/Components';

const COLS = '/api/v1/ext/{$columnsSlug}';
const TASKS = '/api/v1/ext/{$tasksSlug}';

async function loadExtList(path) {
    const payload = await requestApi({ method: 'GET', path, query: { per_page: 100 } });
    return normalizeListResponse(payload).data ?? [];
}

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [columns, setColumns] = useState([]);
    const [tasks, setTasks] = useState([]);
    const [newCol, setNewCol] = useState('');
    const [modalOpen, setModalOpen] = useState(false);

    const reload = useCallback(async () => {
        setLoading(true);
        try {
            const [cols, tks] = await Promise.all([loadExtList(COLS), loadExtList(TASKS)]);
            setColumns(cols);
            setTasks(tks);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        reload();
    }, [reload]);

    const boardColumns = useMemo(() => {
        return columns.map((col) => ({
            key: col.id,
            label: col.title,
            items: tasks.filter((t) => t.column_id === col.id),
            alwaysVisible: true,
        }));
    }, [columns, tasks]);

    const moveCard = async (taskId, columnId) => {
        await requestApi({ method: 'PATCH', path: `\${TASKS}/\${taskId}`, body: { column_id: columnId } });
        reload();
    };

    const addColumn = async () => {
        if (!newCol.trim()) {
            return;
        }
        await requestApi({
            method: 'POST',
            path: COLS,
            body: { title: newCol.trim(), position: columns.length },
        });
        setNewCol('');
        setModalOpen(false);
        reload();
    };

    return (
        <div className="flex h-full min-h-0 flex-col space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">Kanban 100% ext</h1>
                <PrimaryButton onClick={() => setModalOpen(true)}>Nova coluna</PrimaryButton>
            </div>
            <div className="min-h-0 flex-1 overflow-hidden">
                <KanbanBoard
                    columns={boardColumns}
                    loading={loading}
                    onCardMove={(task, _from, toKey) => moveCard(task.id, toKey)}
                    renderCard={(task) => <span className="font-medium">{task.title}</span>}
                />
            </div>
            <CompactFormModal show={modalOpen} title="Nova coluna" onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Título" value={newCol} onChange={(e) => setNewCol(e.target.value)} />
                    <PrimaryButton type="button" onClick={addColumn}>
                        Criar
                    </PrimaryButton>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE03ProductRef(string $extSlug): string
    {
        return $this->tsxFkRefList(
            $extSlug,
            'Produto (ext)',
            'label',
            'product_id',
            '/api/v1/products',
            'name',
            'Produto',
        );
    }

    private function tsxE04UserRef(string $extSlug): string
    {
        return $this->tsxFkRefList(
            $extSlug,
            'Usuário (ext)',
            'name',
            'owner_id',
            '/api/v1/users',
            'name',
            'Usuário',
        );
    }

    private function tsxE05WarehouseRef(string $extSlug): string
    {
        return $this->tsxFkRefList(
            $extSlug,
            'Depósito (ext)',
            'label',
            'warehouse_id',
            '/api/v1/warehouses',
            'name',
            'Depósito',
        );
    }

    /**
     * @param  non-empty-string  $extSlug
     * @param  non-empty-string  $title
     * @param  non-empty-string  $labelField
     * @param  non-empty-string  $fkField
     * @param  non-empty-string  $erpPath
     * @param  non-empty-string  $erpLabelKey
     * @param  non-empty-string  $fkLabel
     */
    private function tsxFkRefList(
        string $extSlug,
        string $title,
        string $labelField,
        string $fkField,
        string $erpPath,
        string $erpLabelKey,
        string $fkLabel,
    ): string {
        $listPath = "/api/v1/ext/{$extSlug}";

        return <<<TSX
import React, { useCallback, useEffect, useState } from 'react';
import { normalizeListResponse, paginatorFromListResponse, requestApi } from '@/utils/apiV1Client';
import { DataTable, PrimaryButton, CompactFormModal, TextInput, SearchSelect, useConfirm } from '@/Components';

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [paginator, setPaginator] = useState({ data: [], current_page: 1, last_page: 1, per_page: 10, total: 0, links: [] });
    const [refs, setRefs] = useState([]);
    const [modalOpen, setModalOpen] = useState(false);
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState({ {$labelField}: '', {$fkField}: '' });
    const confirm = useConfirm();

    const loadRefs = useCallback(async () => {
        const payload = await requestApi({ method: 'GET', path: '{$erpPath}', query: { per_page: 100 } });
        const normalized = normalizeListResponse(payload);
        setRefs((normalized.data ?? []).map((row) => ({ id: row.id, name: row.{$erpLabelKey} ?? row.name ?? row.id })));
    }, []);

    const loadPage = useCallback(async () => {
        setLoading(true);
        try {
            const payload = await requestApi({ method: 'GET', path: '{$listPath}', query: { per_page: 20 } });
            setPaginator(paginatorFromListResponse(payload));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadRefs();
        loadPage();
    }, [loadRefs, loadPage]);

    const openEdit = (row) => {
        setSelected(row);
        setForm({
            {$labelField}: row?.{$labelField} ?? '',
            {$fkField}: row?.{$fkField} ?? '',
        });
        setModalOpen(true);
    };

    const save = async () => {
        if (selected?.id) {
            await requestApi({ method: 'PATCH', path: `{$listPath}/\${selected.id}`, body: form });
        } else {
            await requestApi({ method: 'POST', path: '{$listPath}', body: form });
        }
        setModalOpen(false);
        loadPage();
    };

    const remove = async () => {
        if (!selected?.id || !await confirm({ title: 'Excluir', message: 'Confirma exclusão?', variant: 'danger' })) {
            return;
        }
        await requestApi({ method: 'DELETE', path: `{$listPath}/\${selected.id}` });
        setModalOpen(false);
        loadPage();
    };

    return (
        <div className="space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">{$title}</h1>
                <PrimaryButton onClick={() => openEdit(null)}>Novo</PrimaryButton>
            </div>
            <DataTable
                columns={[
                    { key: '{$labelField}', label: 'Nome' },
                    { key: '{$fkField}', label: '{$fkLabel}', render: (row) => refs.find((c) => c.id === row.{$fkField})?.name ?? '—' },
                ]}
                paginator={paginator}
                loading={loading}
                emptyState={{ title: 'Nenhum registro', message: 'Cadastre um item.' }}
                onRowClick={openEdit}
            />
            <CompactFormModal show={modalOpen} title={selected ? 'Editar' : 'Novo'} onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Nome" value={form.{$labelField}} onChange={(e) => setForm({ ...form, {$labelField}: e.target.value })} required />
                    <SearchSelect label="{$fkLabel}" value={form.{$fkField}} onChange={(id) => setForm({ ...form, {$fkField}: id })} options={refs} />
                    <div className="flex justify-end gap-2">
                        {selected && <PrimaryButton type="button" onClick={remove}>Excluir</PrimaryButton>}
                        <PrimaryButton type="button" onClick={save}>Salvar</PrimaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE07AlterScores(string $extSlug): string
    {
        $listPath = "/api/v1/ext/{$extSlug}";

        return <<<TSX
import React, { useCallback, useEffect, useState } from 'react';
import { paginatorFromListResponse, requestApi } from '@/utils/apiV1Client';
import { DataTable, PrimaryButton, CompactFormModal, TextInput, useConfirm } from '@/Components';

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [paginator, setPaginator] = useState({ data: [], current_page: 1, last_page: 1, per_page: 10, total: 0, links: [] });
    const [modalOpen, setModalOpen] = useState(false);
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState({ name: '', score: '' });
    const confirm = useConfirm();

    const loadPage = useCallback(async () => {
        setLoading(true);
        try {
            const payload = await requestApi({ method: 'GET', path: '{$listPath}', query: { per_page: 20 } });
            setPaginator(paginatorFromListResponse(payload));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadPage();
    }, [loadPage]);

    const openEdit = (row) => {
        setSelected(row);
        setForm({ name: row?.name ?? '', score: row?.score ?? '' });
        setModalOpen(true);
    };

    const save = async () => {
        const body = { name: form.name, score: form.score === '' ? null : Number(form.score) };
        if (selected?.id) {
            await requestApi({ method: 'PATCH', path: `{$listPath}/\${selected.id}`, body });
        } else {
            await requestApi({ method: 'POST', path: '{$listPath}', body });
        }
        setModalOpen(false);
        loadPage();
    };

    const remove = async () => {
        if (!selected?.id || !await confirm({ title: 'Excluir', message: 'Confirma?', variant: 'danger' })) {
            return;
        }
        await requestApi({ method: 'DELETE', path: `{$listPath}/\${selected.id}` });
        setModalOpen(false);
        loadPage();
    };

    return (
        <div className="space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">Alter table (ext)</h1>
                <PrimaryButton onClick={() => openEdit(null)}>Novo</PrimaryButton>
            </div>
            <DataTable
                columns={[
                    { key: 'name', label: 'Nome' },
                    { key: 'score', label: 'Pontuação', render: (row) => (row.score != null ? String(row.score) : '—') },
                ]}
                paginator={paginator}
                loading={loading}
                emptyState={{ title: 'Vazio', message: 'Cadastre um registro.' }}
                onRowClick={openEdit}
            />
            <CompactFormModal show={modalOpen} title={selected ? 'Editar' : 'Novo'} onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Nome" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
                    <TextInput label="Pontuação" type="number" value={form.score} onChange={(e) => setForm({ ...form, score: e.target.value })} />
                    <div className="flex justify-end gap-2">
                        {selected && <PrimaryButton type="button" onClick={remove}>Excluir</PrimaryButton>}
                        <PrimaryButton type="button" onClick={save}>Salvar</PrimaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE10ParentChild(string $groupsSlug, string $itemsSlug): string
    {
        $groupsPath = "/api/v1/ext/{$groupsSlug}";
        $itemsPath = "/api/v1/ext/{$itemsSlug}";

        return <<<TSX
import React, { useCallback, useEffect, useState } from 'react';
import { normalizeListResponse, paginatorFromListResponse, requestApi } from '@/utils/apiV1Client';
import { DataTable, PrimaryButton, CompactFormModal, TextInput, SearchSelect, useConfirm } from '@/Components';

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [paginator, setPaginator] = useState({ data: [], current_page: 1, last_page: 1, per_page: 10, total: 0, links: [] });
    const [groups, setGroups] = useState([]);
    const [modalOpen, setModalOpen] = useState(false);
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState({ name: '', group_id: '' });
    const confirm = useConfirm();

    const loadGroups = useCallback(async () => {
        const payload = await requestApi({ method: 'GET', path: '{$groupsPath}', query: { per_page: 100 } });
        const normalized = normalizeListResponse(payload);
        setGroups((normalized.data ?? []).map((row) => ({ id: row.id, name: row.name })));
    }, []);

    const loadPage = useCallback(async () => {
        setLoading(true);
        try {
            const payload = await requestApi({ method: 'GET', path: '{$itemsPath}', query: { per_page: 20 } });
            setPaginator(paginatorFromListResponse(payload));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadGroups();
        loadPage();
    }, [loadGroups, loadPage]);

    const openEdit = (row) => {
        setSelected(row);
        setForm({ name: row?.name ?? '', group_id: row?.group_id ?? '' });
        setModalOpen(true);
    };

    const save = async () => {
        if (selected?.id) {
            await requestApi({ method: 'PATCH', path: `{$itemsPath}/\${selected.id}`, body: form });
        } else {
            await requestApi({ method: 'POST', path: '{$itemsPath}', body: form });
        }
        setModalOpen(false);
        loadPage();
    };

    const remove = async () => {
        if (!selected?.id || !await confirm({ title: 'Excluir item', message: 'Confirma?', variant: 'danger' })) {
            return;
        }
        await requestApi({ method: 'DELETE', path: `{$itemsPath}/\${selected.id}` });
        setModalOpen(false);
        loadPage();
    };

    return (
        <div className="space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">Itens ext (pai/filho)</h1>
                <PrimaryButton onClick={() => openEdit(null)}>Novo item</PrimaryButton>
            </div>
            <DataTable
                columns={[
                    { key: 'name', label: 'Item' },
                    { key: 'group_id', label: 'Grupo', render: (row) => groups.find((g) => g.id === row.group_id)?.name ?? '—' },
                ]}
                paginator={paginator}
                loading={loading}
                emptyState={{ title: 'Nenhum item', message: 'Cadastre itens vinculados a grupos ext.' }}
                onRowClick={openEdit}
            />
            <CompactFormModal show={modalOpen} title={selected ? 'Editar item' : 'Novo item'} onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Nome" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
                    <SearchSelect label="Grupo (ext)" value={form.group_id} onChange={(id) => setForm({ ...form, group_id: id })} options={groups} />
                    <div className="flex justify-end gap-2">
                        {selected && <PrimaryButton type="button" onClick={remove}>Excluir</PrimaryButton>}
                        <PrimaryButton type="button" onClick={save}>Salvar</PrimaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE11Types(string $extSlug): string
    {
        $listPath = "/api/v1/ext/{$extSlug}";

        return <<<TSX
import React, { useCallback, useEffect, useState } from 'react';
import { paginatorFromListResponse, requestApi } from '@/utils/apiV1Client';
import { DataTable, PrimaryButton, CompactFormModal, TextInput, useConfirm } from '@/Components';
import { formatDateTime } from '@/utils/datetime';

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [paginator, setPaginator] = useState({ data: [], current_page: 1, last_page: 1, per_page: 10, total: 0, links: [] });
    const [modalOpen, setModalOpen] = useState(false);
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState({ title: '', payload: '', ref_id: '', happened_at: '' });
    const confirm = useConfirm();

    const loadPage = useCallback(async () => {
        setLoading(true);
        try {
            const payload = await requestApi({ method: 'GET', path: '{$listPath}', query: { per_page: 20 } });
            setPaginator(paginatorFromListResponse(payload));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadPage();
    }, [loadPage]);

    const openEdit = (row) => {
        setSelected(row);
        setForm({
            title: row?.title ?? '',
            payload: row?.payload ? JSON.stringify(row.payload) : '',
            ref_id: row?.ref_id ?? '',
            happened_at: row?.happened_at ?? '',
        });
        setModalOpen(true);
    };

    const save = async () => {
        let parsed = null;
        if (form.payload.trim() !== '') {
            parsed = JSON.parse(form.payload);
        }
        const body = {
            title: form.title,
            payload: parsed,
            ref_id: form.ref_id || null,
            happened_at: form.happened_at || null,
        };
        if (selected?.id) {
            await requestApi({ method: 'PATCH', path: `{$listPath}/\${selected.id}`, body });
        } else {
            await requestApi({ method: 'POST', path: '{$listPath}', body });
        }
        setModalOpen(false);
        loadPage();
    };

    const remove = async () => {
        if (!selected?.id || !await confirm({ title: 'Excluir', message: 'Confirma?', variant: 'danger' })) {
            return;
        }
        await requestApi({ method: 'DELETE', path: `{$listPath}/\${selected.id}` });
        setModalOpen(false);
        loadPage();
    };

    return (
        <div className="space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">Tipos ext</h1>
                <PrimaryButton onClick={() => openEdit(null)}>Novo</PrimaryButton>
            </div>
            <DataTable
                columns={[
                    { key: 'title', label: 'Título' },
                    { key: 'ref_id', label: 'UUID ref' },
                    { key: 'happened_at', label: 'Quando', render: (row) => (row.happened_at ? formatDateTime(row.happened_at) : '—') },
                ]}
                paginator={paginator}
                loading={loading}
                emptyState={{ title: 'Vazio', message: 'Cadastre um registro.' }}
                onRowClick={openEdit}
            />
            <CompactFormModal show={modalOpen} title={selected ? 'Editar' : 'Novo'} onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Título" value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} required />
                    <TextInput label="JSON (payload)" value={form.payload} onChange={(e) => setForm({ ...form, payload: e.target.value })} />
                    <TextInput label="UUID ref" value={form.ref_id} onChange={(e) => setForm({ ...form, ref_id: e.target.value })} />
                    <TextInput label="Datetime" type="datetime-local" value={form.happened_at} onChange={(e) => setForm({ ...form, happened_at: e.target.value })} />
                    <div className="flex justify-end gap-2">
                        {selected && <PrimaryButton type="button" onClick={remove}>Excluir</PrimaryButton>}
                        <PrimaryButton type="button" onClick={save}>Salvar</PrimaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE12Cleanup(string $extSlug): string
    {
        $listPath = "/api/v1/ext/{$extSlug}";

        return <<<TSX
import React, { useCallback, useEffect, useState } from 'react';
import { paginatorFromListResponse, requestApi } from '@/utils/apiV1Client';
import { DataTable, PrimaryButton, CompactFormModal, TextInput, useConfirm } from '@/Components';

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [paginator, setPaginator] = useState({ data: [], current_page: 1, last_page: 1, per_page: 10, total: 0, links: [] });
    const [modalOpen, setModalOpen] = useState(false);
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState({ name: '' });
    const confirm = useConfirm();

    const loadPage = useCallback(async () => {
        setLoading(true);
        try {
            const payload = await requestApi({ method: 'GET', path: '{$listPath}', query: { per_page: 20 } });
            setPaginator(paginatorFromListResponse(payload));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadPage();
    }, [loadPage]);

    const openEdit = (row) => {
        setSelected(row);
        setForm({ name: row?.name ?? '' });
        setModalOpen(true);
    };

    const save = async () => {
        if (selected?.id) {
            await requestApi({ method: 'PATCH', path: `{$listPath}/\${selected.id}`, body: form });
        } else {
            await requestApi({ method: 'POST', path: '{$listPath}', body: form });
        }
        setModalOpen(false);
        loadPage();
    };

    const remove = async () => {
        if (!selected?.id || !await confirm({ title: 'Excluir', message: 'Confirma?', variant: 'danger' })) {
            return;
        }
        await requestApi({ method: 'DELETE', path: `{$listPath}/\${selected.id}` });
        setModalOpen(false);
        loadPage();
    };

    return (
        <div className="space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">Cleanup ext</h1>
                <PrimaryButton onClick={() => openEdit(null)}>Novo</PrimaryButton>
            </div>
            <DataTable
                columns={[{ key: 'name', label: 'Nome' }]}
                paginator={paginator}
                loading={loading}
                emptyState={{ title: 'Vazio', message: 'Cadastre um registro.' }}
                onRowClick={openEdit}
            />
            <CompactFormModal show={modalOpen} title={selected ? 'Editar' : 'Novo'} onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Nome" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
                    <div className="flex justify-end gap-2">
                        {selected && <PrimaryButton type="button" onClick={remove}>Excluir</PrimaryButton>}
                        <PrimaryButton type="button" onClick={save}>Salvar</PrimaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE06KanbanFinancial(
        string $columnsSlug,
        string $placementsSlug,
        string $titleType,
        string $heading,
    ): string {
        return <<<TSX
import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { normalizeListResponse, requestApi } from '@/utils/apiV1Client';
import KanbanBoard from '@/Components/Kanban/KanbanBoard';
import { PrimaryButton, TextInput, CompactFormModal } from '@/Components';
import { formatMoney } from '@/utils/money';

const COLS = '/api/v1/ext/{$columnsSlug}';
const PLACEMENTS = '/api/v1/ext/{$placementsSlug}';
const TITLE_TYPE = '{$titleType}';

async function loadExtList(path) {
    const payload = await requestApi({ method: 'GET', path, query: { per_page: 100 } });
    return normalizeListResponse(payload).data ?? [];
}

export default function Page() {
    const [loading, setLoading] = useState(true);
    const [titles, setTitles] = useState([]);
    const [columns, setColumns] = useState([]);
    const [placements, setPlacements] = useState([]);
    const [newColumnName, setNewColumnName] = useState('');
    const [modalOpen, setModalOpen] = useState(false);

    const reload = useCallback(async () => {
        setLoading(true);
        try {
            const [titlesRes, cols, plc] = await Promise.all([
                requestApi({ method: 'GET', path: '/api/v1/financial-titles', query: { type: TITLE_TYPE, per_page: 50 } }),
                loadExtList(COLS),
                loadExtList(PLACEMENTS),
            ]);
            const titleRows = normalizeListResponse(titlesRes).data ?? [];
            setTitles(titleRows);
            setColumns(cols);
            setPlacements(plc);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        reload();
    }, [reload]);

    const boardColumns = useMemo(() => {
        const placementMap = new Map(placements.map((p) => [p.financial_title_id, p.column_id]));
        const cols = columns.map((column) => ({
            key: column.id,
            label: column.name,
            items: titles.filter((t) => placementMap.get(t.id) === column.id),
            alwaysVisible: true,
        }));
        const unplaced = titles.filter((t) => !placementMap.has(t.id));
        cols.push({ key: 'unplaced', label: 'Sem coluna', items: unplaced, alwaysVisible: true });
        return cols;
    }, [titles, columns, placements]);

    const moveCard = async (titleId, newColumnId) => {
        const placement = placements.find((p) => p.financial_title_id === titleId);
        if (placement) {
            if (newColumnId && newColumnId !== 'unplaced') {
                await requestApi({ method: 'PATCH', path: `\${PLACEMENTS}/\${placement.id}`, body: { column_id: newColumnId } });
            } else {
                await requestApi({ method: 'DELETE', path: `\${PLACEMENTS}/\${placement.id}` });
            }
        } else if (newColumnId && newColumnId !== 'unplaced') {
            await requestApi({
                method: 'POST',
                path: PLACEMENTS,
                body: { financial_title_id: titleId, column_id: newColumnId },
            });
        }
        reload();
    };

    const createColumn = async () => {
        if (!newColumnName.trim()) {
            return;
        }
        await requestApi({
            method: 'POST',
            path: COLS,
            body: { name: newColumnName.trim(), order: columns.length },
        });
        setNewColumnName('');
        setModalOpen(false);
        reload();
    };

    return (
        <div className="flex h-full min-h-0 flex-col space-y-6">
            <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">{$heading}</h1>
                <PrimaryButton onClick={() => setModalOpen(true)}>Nova coluna</PrimaryButton>
            </div>
            <div className="min-h-0 flex-1 overflow-hidden">
                <KanbanBoard
                    columns={boardColumns}
                    loading={loading}
                    onCardMove={(title, _from, toKey) => moveCard(title.id, toKey)}
                    amountKey="amount"
                    renderCard={(title) => (
                        <div>
                            <div className="font-medium">{title.partner_name ?? title.description ?? title.id}</div>
                            <div className="text-sm text-gray-500">{formatMoney(title.amount)}</div>
                        </div>
                    )}
                />
            </div>
            <CompactFormModal show={modalOpen} title="Nova coluna" onClose={() => setModalOpen(false)}>
                <div className="space-y-4">
                    <TextInput label="Nome" value={newColumnName} onChange={(e) => setNewColumnName(e.target.value)} />
                    <PrimaryButton type="button" onClick={createColumn}>
                        Criar
                    </PrimaryButton>
                </div>
            </CompactFormModal>
        </div>
    );
}
TSX;
    }

    private function tsxE09KanbanReceber(string $columnsSlug, string $placementsSlug): string
    {
        return $this->tsxE06KanbanFinancial($columnsSlug, $placementsSlug, 'receivable', 'Kanban receber + ext');
    }

    /**
     * @param  list<string>  $extSlugs
     */
    private function resetExtSchemaArtifacts(array $extSlugs, bool $fullCatalogReset): void
    {
        $storage = app(SchemaArtifactsStorage::class);

        $legacyBaseSlugs = collect($this->definitions())
            ->flatMap(fn (array $definition) => $definition['base_slugs'])
            ->unique()
            ->values()
            ->all();

        foreach (array_reverse(array_merge($legacyBaseSlugs, $extSlugs)) as $extSlug) {
            DB::connection('tenant')->statement('DROP TABLE IF EXISTS ext_'.$extSlug);
        }

        if ($fullCatalogReset) {
            foreach ($storage->migrationFiles() as $migrationFile) {
                @unlink($migrationFile);
            }
        } else {
            $migrationsPath = $storage->migrationsPath();
            if (is_dir($migrationsPath)) {
                foreach (glob($migrationsPath.'/*xqa_e*.php') ?: [] as $migrationFile) {
                    @unlink($migrationFile);
                }
            }
        }

        if (Schema::hasTable('migrations')) {
            DB::connection('tenant')->table('migrations')
                ->where('migration', 'like', '%xqa_e%')
                ->delete();
        }

        foreach ($extSlugs as $extSlug) {
            $modelPath = $storage->modelsPath().'/'.str($extSlug)->studly()->toString().'.php';
            if (is_file($modelPath)) {
                @unlink($modelPath);
            }
        }

        ConstrutorSchemaTable::query()->whereIn('slug', $extSlugs)->delete();

        $schema = $storage->readSchemaJson();
        $tables = collect($schema['tables'] ?? [])
            ->reject(fn (array $table) => in_array($table['slug'] ?? null, $extSlugs, true))
            ->values()
            ->all();
        $schema['tables'] = $tables;
        $storage->writeSchemaJson($schema);
    }
}
