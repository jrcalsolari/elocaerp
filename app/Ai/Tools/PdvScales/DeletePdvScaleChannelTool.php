<?php

namespace App\Ai\Tools\PdvScales;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PdvScaleChannel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeletePdvScaleChannelTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct()
    {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Remove canal de balança. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_scales.delete')) {
            return $error;
        }

        $channelId = (string) $request->string('pdv_scale_channel_id');

        if ($channelId === '' || ! Str::isUuid($channelId)) {
            return $this->json(['error' => 'Canal não encontrado. Informe pdv_scale_channel_id.']);
        }

        $channel = PdvScaleChannel::query()->with('scale')->find($channelId);

        if (! $channel) {
            return $this->json(['error' => 'Canal não encontrado.']);
        }

        $scaleId = $channel->pdv_scale_id;
        $scaleName = $channel->scale?->name;
        $channel->delete();

        return $this->json([
            'success' => true,
            'pdv_scale_channel_id' => $channelId,
            'pdv_scale_id' => $scaleId,
            'name' => $scaleName,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'pdv_scale_id' => $scaleId],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'pdv_scale_channel_id' => $schema->string()->description('UUID do canal')->required(),
        ];
    }
}
