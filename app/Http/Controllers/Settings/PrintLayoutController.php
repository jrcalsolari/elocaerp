<?php

namespace App\Http\Controllers\Settings;

use App\Enums\PrintDocumentType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Concerns\DestroysLookupItem;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\PrintLayouts\StorePrintLayoutRequest;
use App\Http\Requests\PrintLayouts\StudioChatPrintLayoutRequest;
use App\Http\Requests\PrintLayouts\UpdatePrintLayoutDesignRequest;
use App\Http\Requests\PrintLayouts\UpdatePrintLayoutRequest;
use App\Models\AiConversation;
use App\Models\PrintLayout;
use App\Services\CustomField\CustomFieldService;
use App\Services\Organization\CompanyLogoService;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Services\PrintLayouts\PrintLayoutOutput;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Services\PrintLayouts\PrintLayoutSampleFactory;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Services\PrintLayouts\PrintLayoutStudioChatService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\PrintLayouts\PrintLayoutFieldCatalog;
use App\Support\PrintLayouts\PrintLayoutPresets;
use App\Support\PrintLayouts\PrintLayoutStyleMap;
use App\Support\Tql\PrintLayoutTqlFields;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrintLayoutController extends Controller
{
    use DestroysLookupItem, ExportsCatalogList;
    use ResolvesListModalProps;

    public function __construct(
        private readonly PrintLayoutService $printLayouts,
        private readonly PrintLayoutHtmlRenderer $renderer,
        private readonly PrintLayoutPdfRenderer $pdfRenderer,
        private readonly PrintLayoutSampleFactory $samples,
        private readonly CustomFieldService $customFields,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->printLayouts->ensureDefaults();

        $fields = PrintLayoutTqlFields::definitions();
        $query = PrintLayout::query();
        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            PrintLayoutTqlFields::labels(),
            ['name', 'document_type'],
        );

        $paperPresets = collect(PrintLayoutStyleMap::paperPresets())
            ->map(fn ($preset, $key) => ['key' => $key, 'label' => $preset['label']])
            ->values();

        $documentTypes = collect(PrintDocumentType::seedable())
            ->map(fn ($type) => ['value' => $type->value, 'label' => $type->label()])
            ->values();

        return Inertia::render('Settings/PrintLayouts/Index', [
            'layouts' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'document_type', 'paper_preset', 'is_default', 'active', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'paperPresets' => $paperPresets,
            'documentTypes' => $documentTypes,
            'exportConfig' => CatalogListExportPresenter::config('settings-print-layouts'),
            'modalProps' => $this->resolvePrintLayoutModalProps($request, $paperPresets, $documentTypes),
        ]);
    }

    /**
     * @param  Collection<int, array{key: string, label: string}>  $paperPresets
     * @param  Collection<int, array{value: string, label: string}>  $documentTypes
     * @return array<string, mixed>|null
     */
    protected function resolvePrintLayoutModalProps(Request $request, $paperPresets, $documentTypes): ?array
    {
        return match ($request->input('_modal')) {
            'create' => ['record' => null, 'paperPresets' => $paperPresets, 'documentTypes' => $documentTypes],
            'edit' => $this->resolveEditModalProps(
                $request,
                PrintLayout::class,
                fn (PrintLayout $layout) => ['record' => $layout, 'paperPresets' => $paperPresets, 'documentTypes' => $documentTypes],
            ),
            'studio' => $this->resolveEditModalProps(
                $request,
                PrintLayout::class,
                fn (PrintLayout $layout) => $this->studioProps($layout),
            ),
            default => null,
        };
    }

    public function store(StorePrintLayoutRequest $request): RedirectResponse
    {
        $data = $this->printLayouts->mergePresetData($request->validated());
        $type = PrintDocumentType::from($data['document_type']);

        $layout = PrintLayout::query()->create([
            ...$data,
            'is_system' => false,
            'design' => PrintLayoutPresets::for($type),
        ]);

        return $this->redirectToStudioOverlay($layout, 'Layout criado. Personalize no designer.');
    }

    public function update(UpdatePrintLayoutRequest $request, PrintLayout $printLayout): RedirectResponse
    {
        $data = $this->printLayouts->mergePresetData($request->validated(), $printLayout);
        $printLayout->update($data);

        return back()->with('success', 'Layout atualizado.');
    }

    public function studio(PrintLayout $printLayout): Response
    {
        return Inertia::render('Settings/PrintLayouts/Studio/PrintLayoutStudio', $this->studioProps($printLayout));
    }

    /**
     * @return array<string, mixed>
     */
    protected function studioProps(PrintLayout $printLayout): array
    {
        $paperPresets = collect(PrintLayoutStyleMap::paperPresets())
            ->map(fn ($preset, $key) => ['key' => $key, 'label' => $preset['label']])
            ->values();

        return [
            'layout' => $printLayout,
            'paperPresets' => $paperPresets,
            'documentTypeLabel' => $printLayout->document_type->label(),
            'fieldCatalog' => PrintLayoutFieldCatalog::forType(
                $printLayout->document_type,
                PrintLayoutFieldCatalog::customFieldsForType($printLayout->document_type, $this->customFields),
            ),
            'tableSources' => PrintLayoutFieldCatalog::tableSourcesForType($printLayout->document_type),
            'tableFieldCatalog' => PrintLayoutFieldCatalog::tableCatalogForType($printLayout->document_type),
            'previewUrl' => route('settings.print-layouts.preview', $printLayout),
            'pdfPreviewUrl' => route('settings.print-layouts.preview', ['printLayout' => $printLayout, 'format' => 'pdf']),
        ];
    }

    public function updateDesign(UpdatePrintLayoutDesignRequest $request, PrintLayout $printLayout): RedirectResponse
    {
        $this->printLayouts->updateDesign($printLayout, $request->validated());

        return back()->with('success', 'Layout salvo.');
    }

    public function studioChat(
        StudioChatPrintLayoutRequest $request,
        PrintLayout $printLayout,
        PrintLayoutStudioChatService $chat,
    ): JsonResponse {
        $validated = $request->validated();

        $result = $chat->processMessage(
            $printLayout,
            Auth::user(),
            $validated['message'],
            $validated['design'],
            [
                'selected_block_id' => $validated['selected_block_id'] ?? null,
                'active_region' => $validated['active_region'] ?? null,
                'active_variant' => $validated['active_variant'] ?? null,
            ],
            $validated['conversation_id'] ?? null,
        );

        return response()->json($result);
    }

    public function studioChatConversations(
        PrintLayout $printLayout,
        PrintLayoutStudioChatService $chat,
    ): JsonResponse {
        $items = AiConversation::query()
            ->where('user_id', Auth::id())
            ->where('context_key', $chat->contextKey($printLayout))
            ->withCount('messages')
            ->with(['messages' => fn ($query) => $query->latest()->limit(1)])
            ->latest('updated_at')
            ->limit(25)
            ->get()
            ->map(fn (AiConversation $conversation) => $chat->serializeConversationSummary($conversation));

        return response()->json(['conversations' => $items]);
    }

    public function studioChatCreateConversation(
        PrintLayout $printLayout,
        PrintLayoutStudioChatService $chat,
    ): JsonResponse {
        $conversation = $chat->createConversation($printLayout, Auth::user());

        return response()->json([
            'conversation' => $chat->serializeConversation($conversation),
        ]);
    }

    public function studioChatShowConversation(
        PrintLayout $printLayout,
        AiConversation $conversation,
        PrintLayoutStudioChatService $chat,
    ): JsonResponse {
        abort_unless($conversation->user_id === Auth::id(), 403);
        abort_unless($conversation->context_key === $chat->contextKey($printLayout), 404);

        $conversation->load('messages');

        return response()->json([
            'conversation' => $chat->serializeConversation($conversation),
        ]);
    }

    public function preview(PrintLayout $printLayout, CompanyLogoService $companyLogo): View|HttpResponse
    {
        $data = $this->samples->forType($printLayout->document_type);
        $logoSrc = $companyLogo->printSrc();

        if ($logoSrc !== null) {
            $data['empresa']['logo'] = $logoSrc;
            $data['filial']['logo'] = $logoSrc;
        }

        return PrintLayoutOutput::respond($printLayout, $data, $this->renderer, $this->pdfRenderer);
    }

    public function restorePreset(PrintLayout $printLayout): RedirectResponse
    {
        $this->printLayouts->restorePreset($printLayout);

        return back()->with('success', 'Layout restaurado para o padrão.');
    }

    public function setDefault(PrintLayout $printLayout): RedirectResponse
    {
        $this->printLayouts->setDefault($printLayout);

        return back()->with('success', 'Layout definido como padrão.');
    }

    public function duplicate(PrintLayout $printLayout): RedirectResponse
    {
        $copy = $this->printLayouts->duplicate($printLayout);

        return $this->redirectToStudioOverlay($copy, 'Layout duplicado.');
    }

    protected function redirectToStudioOverlay(PrintLayout $layout, string $message): RedirectResponse
    {
        return redirect()
            ->route('settings.print-layouts.index')
            ->with('workspace_modal', [
                'type' => 'studio',
                'recordId' => $layout->id,
                'data' => [],
            ])
            ->with('success', $message);
    }

    public function destroy(PrintLayout $printLayout): RedirectResponse
    {
        if (! $this->printLayouts->canDelete($printLayout)) {
            return back()->with('error', 'Não é possível excluir o único layout deste tipo.');
        }

        return $this->destroyLookupItem($printLayout, PrintLayout::class, 'Layout removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDestroyLookupItems($request, PrintLayout::class, 'Layouts removidos.');
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'settings-print-layouts');
    }
}
