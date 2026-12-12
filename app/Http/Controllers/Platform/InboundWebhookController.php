<?php

namespace App\Http\Controllers\Platform;

use App\Enums\InboundWebhookStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Platform\InboundWebhooks\StoreInboundWebhookRequest;
use App\Http\Requests\Platform\InboundWebhooks\TestInboundWebhookRequest;
use App\Http\Requests\Platform\InboundWebhooks\UpdateInboundWebhookRequest;
use App\Models\InboundWebhook;
use App\Models\InboundWebhookDelivery;
use App\Services\Integrations\Inbound\InboundWebhookService;
use App\Services\Integrations\Inbound\InboundWebhookWorkspace;
use App\Support\Http\HandlesModelDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Central de webhooks de entrada (Plataforma): URL + HMAC + de/para + ações condicionais.
 * Regras ficam no InboundWebhookService; a tela é montada pelo InboundWebhookWorkspace.
 */
class InboundWebhookController extends Controller
{
    use HandlesModelDeletion;

    public function __construct(
        private readonly InboundWebhookService $webhooks,
    ) {}

    /**
     * Lista e catálogo chegam adiados (skeleton); eventos e detalhe só quando o editor pede (reload parcial).
     */
    public function index(Request $request, InboundWebhookWorkspace $workspace): Response
    {
        return Inertia::render('Platform/InboundWebhooks/Index', [
            'webhooks' => Inertia::defer(fn () => $workspace->list(), 'inbound-webhooks'),
            'catalog' => Inertia::defer(fn () => $workspace->catalog($request->user()), 'inbound-webhooks'),
            'deliveries' => Inertia::optional(fn () => $workspace->deliveries(
                $request->string('inbound_webhook')->toString() ?: null,
                $request->string('inbound_status')->toString() ?: null,
            )),
            'delivery' => Inertia::optional(fn () => $workspace->delivery($request->string('inbound_delivery')->toString() ?: null)),
        ]);
    }

    public function store(StoreInboundWebhookRequest $request): RedirectResponse
    {
        ['webhook' => $webhook, 'secret' => $secret] = $this->webhooks->create($request->validated(), $request->user()?->id);

        return redirect()
            ->route('platform.inbound-webhooks.index')
            ->with('success', 'Webhook criado. Copie o segredo agora: ele não será exibido de novo.')
            ->with('inbound_webhook_id', $webhook->id)
            ->with('inbound_webhook_secret', ['id' => $webhook->id, 'secret' => $secret]);
    }

    public function update(UpdateInboundWebhookRequest $request, InboundWebhook $inboundWebhook): RedirectResponse
    {
        $this->webhooks->update($inboundWebhook, $request->validated());

        return back()->with('success', 'Webhook salvo.');
    }

    public function toggle(Request $request, InboundWebhook $inboundWebhook): RedirectResponse
    {
        $status = $request->boolean('active') ? InboundWebhookStatus::Active : InboundWebhookStatus::Paused;
        $this->webhooks->setStatus($inboundWebhook, $status);

        return back()->with('success', $status === InboundWebhookStatus::Active ? 'Webhook ativado.' : 'Webhook pausado.');
    }

    public function destroy(InboundWebhook $inboundWebhook): RedirectResponse
    {
        return $this->deleteModel($inboundWebhook, 'Webhook excluído.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, InboundWebhook::class, 'Webhooks excluídos.');
    }

    public function rotateSecret(InboundWebhook $inboundWebhook): RedirectResponse
    {
        $secret = $this->webhooks->rotateSecret($inboundWebhook);
        $hours = (int) config('automation.inbound_webhooks.secret_grace_hours', 24);

        return back()
            ->with('success', "Novo segredo gerado. O anterior continua aceito por {$hours}h.")
            ->with('inbound_webhook_secret', ['id' => $inboundWebhook->id, 'secret' => $secret]);
    }

    public function rotateToken(InboundWebhook $inboundWebhook): RedirectResponse
    {
        $this->webhooks->rotateToken($inboundWebhook);

        return back()->with('success', 'Nova URL gerada. A URL anterior deixou de funcionar.');
    }

    public function listen(Request $request, InboundWebhook $inboundWebhook): RedirectResponse
    {
        if ($request->boolean('stop')) {
            $this->webhooks->stopListening($inboundWebhook);

            return back();
        }

        $this->webhooks->startListening($inboundWebhook);

        return back()->with('success', 'Aguardando o próximo evento para usar como amostra.');
    }

    public function test(TestInboundWebhookRequest $request, InboundWebhook $inboundWebhook): RedirectResponse
    {
        $payload = $request->validated('payload') ?? $inboundWebhook->sample_payload;

        if (! is_array($payload)) {
            throw ValidationException::withMessages([
                'payload_json' => 'Cole um JSON de exemplo ou capture um evento real antes de simular.',
            ]);
        }

        $result = $this->webhooks->test($inboundWebhook, $payload, $request->boolean('save_as_sample', true));

        return back()->with('inbound_webhook_test', $result);
    }

    public function reprocess(InboundWebhookDelivery $delivery): RedirectResponse
    {
        $replay = $this->webhooks->reprocess($delivery);

        return back()
            ->with('success', 'Evento enviado para reprocessamento.')
            ->with('inbound_webhook_id', $replay->inbound_webhook_id);
    }
}
