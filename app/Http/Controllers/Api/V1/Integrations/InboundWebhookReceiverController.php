<?php

namespace App\Http\Controllers\Api\V1\Integrations;

use App\Http\Controllers\Controller;
use App\Services\Integrations\Inbound\InboundWebhookReceiver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * URL pública de recebimento dos webhooks de entrada. A autenticação é o token da URL + assinatura HMAC do corpo.
 */
class InboundWebhookReceiverController extends Controller
{
    public function __invoke(Request $request, string $token, InboundWebhookReceiver $receiver): JsonResponse
    {
        $result = $receiver->receive($token, $request);

        return response()->json($result->body, $result->status);
    }
}
