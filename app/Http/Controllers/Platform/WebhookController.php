<?php

namespace App\Http\Controllers\Platform;

use App\Enums\WebhookEvent;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Platform\StoreWebhookRequest;
use App\Http\Requests\Platform\UpdateWebhookRequest;
use App\Models\Webhook;
use App\Services\Platform\WebhookService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Tql\WebhookTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WebhookController extends Controller
{
    use ExportsCatalogList, FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function __construct(private readonly WebhookService $webhooks)
    {
        $this->authorizeResource(Webhook::class, 'webhook');
    }

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = WebhookTqlFields::definitions();
        $fields['event']['values'] = WebhookEvent::tqlValues();
        $query = Webhook::query();
        $eventGroups = WebhookEvent::groupedOptions();

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            WebhookTqlFields::labels(),
            ['url', 'event'],
        );

        return Inertia::render('Platform/Webhooks/Index', [
            'items' => ListQuery::paginate(
                $query,
                $request,
                ['url', 'event', 'active', 'last_triggered_at', 'created_at'],
                'created_at',
                'desc',
            ),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'eventGroups' => $eventGroups,
            'exportConfig' => CatalogListExportPresenter::config('platform-webhooks'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                Webhook::class,
                fn () => ['record' => null, 'eventGroups' => $eventGroups],
                fn (Webhook $webhook) => ['record' => $webhook, 'eventGroups' => $eventGroups],
            ),
        ]);
    }

    public function store(StoreWebhookRequest $request): RedirectResponse
    {
        $webhook = $this->webhooks->create($request->validated());

        return $this->redirectWithRelationSaved(
            $request,
            'webhook',
            $webhook,
            redirect()->route('platform.webhooks.index')->with('success', 'Webhook criado.'),
            'Webhook criado.',
        );
    }

    public function update(UpdateWebhookRequest $request, Webhook $webhook): RedirectResponse
    {
        $webhook = $this->webhooks->update($webhook, $request->validated());

        return $this->redirectWithRelationSaved(
            $request,
            'webhook',
            $webhook,
            redirect()->route('platform.webhooks.index')->with('success', 'Webhook atualizado.'),
            'Webhook atualizado.',
        );
    }

    public function destroy(Webhook $webhook): RedirectResponse
    {
        return $this->deleteModel(
            $webhook,
            'Webhook removido.',
            successRedirect: redirect()->route('platform.webhooks.index'),
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $this->authorize('delete', Webhook::class);

        return $this->bulkDeleteModels($request, Webhook::class, 'Webhooks removidos.');
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'platform-webhooks');
    }
}
