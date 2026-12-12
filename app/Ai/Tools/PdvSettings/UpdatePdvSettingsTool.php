<?php

namespace App\Ai\Tools\PdvSettings;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\PdvSettings\Concerns\ResolvesPdvSettingsLookups;
use App\Http\Requests\Settings\UpdatePdvSettingsRequest;
use App\Services\Platform\PdvSettingService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdatePdvSettingsTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;
    use ResolvesPdvSettingsLookups;

    private const CHART_FIELDS = [
        'sale_chart_of_account_id' => 'sale_chart_of_account_name',
        'sale_return_chart_of_account_id' => 'sale_return_chart_of_account_name',
        'opening_chart_of_account_id' => 'opening_chart_of_account_name',
        'supply_chart_of_account_id' => 'supply_chart_of_account_name',
        'withdrawal_chart_of_account_id' => 'withdrawal_chart_of_account_name',
        'surplus_chart_of_account_id' => 'surplus_chart_of_account_name',
        'shortage_chart_of_account_id' => 'shortage_chart_of_account_name',
        'closing_chart_of_account_id' => 'closing_chart_of_account_name',
    ];

    public function __construct(
        private readonly PdvSettingService $pdvSettings,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza configurações PDV. Lookups por nome: partner, chart of account, cost center, sales channel, scale.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_settings.update')) {
            return $error;
        }

        $current = $this->pdvSettings->all();
        $payload = $current;

        if ($request->has('default_consumer_partner_id') || $request->has('partner_name')) {
            $resolved = $this->resolvePartnerId($request);

            if ($request->has('partner_name') && trim((string) $request->string('partner_name')) !== '' && $resolved === null) {
                return $this->json(['error' => 'Cliente padrão não encontrado. Informe partner_name ou default_consumer_partner_id.']);
            }

            if ($resolved !== null || $request->has('default_consumer_partner_id')) {
                $payload['default_consumer_partner_id'] = $resolved;
            }
        }

        foreach (self::CHART_FIELDS as $idKey => $nameKey) {
            if ($request->has($idKey) || $request->has($nameKey)) {
                $resolved = $this->resolveChartOfAccountId($request, $idKey, $nameKey);

                if ($request->has($nameKey) && trim((string) $request->string($nameKey)) !== '' && $resolved === null) {
                    return $this->json(['error' => "Plano de contas não encontrado para {$idKey}."]);
                }

                if ($resolved !== null || $request->has($idKey)) {
                    $payload[$idKey] = $resolved;
                }
            }
        }

        if ($request->has('cost_center_id') || $request->has('cost_center_name')) {
            $resolved = $this->resolveCostCenterId($request);

            if ($request->has('cost_center_name') && trim((string) $request->string('cost_center_name')) !== '' && $resolved === null) {
                return $this->json(['error' => 'Centro de custo não encontrado.']);
            }

            if ($resolved !== null || $request->has('cost_center_id')) {
                $payload['cost_center_id'] = $resolved;
            }
        }

        if ($request->has('default_sales_channel_id') || $request->has('sales_channel_name')) {
            $resolved = $this->resolveSalesChannelId($request);

            if ($request->has('sales_channel_name') && trim((string) $request->string('sales_channel_name')) !== '' && $resolved === null) {
                return $this->json(['error' => 'Canal de venda não encontrado.']);
            }

            if ($resolved !== null || $request->has('default_sales_channel_id')) {
                $payload['default_sales_channel_id'] = $resolved;
            }
        }

        if ($request->has('default_scale_id') || $request->has('scale_name')) {
            $resolved = $this->resolveScaleId($request);

            if ($request->has('scale_name') && trim((string) $request->string('scale_name')) !== '' && $resolved === null) {
                return $this->json(['error' => 'Balança não encontrada.']);
            }

            if ($resolved !== null || $request->has('default_scale_id')) {
                $payload['default_scale_id'] = $resolved;
            }
        }

        foreach (['auto_post_opening_to_financial', 'require_salesperson', 'require_partner'] as $flag) {
            if ($request->has($flag)) {
                $payload[$flag] = $request->boolean($flag);
            }
        }

        if ($request->has('emit_nfce_mode')) {
            $payload['emit_nfce_mode'] = (string) $request->string('emit_nfce_mode');
        }

        if ($request->has('receipt_footer_text')) {
            $payload['receipt_footer_text'] = (string) $request->string('receipt_footer_text');
        }

        $formRequest = new UpdatePdvSettingsRequest;
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $this->pdvSettings->sync($validator->validated());

        return $this->json([
            'success' => true,
            'settings' => $this->pdvSettings->all(),
            'ui_actions' => [['type' => 'reload_page']],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'default_consumer_partner_id' => $schema->string(),
            'partner_name' => $schema->string()->description('Lookup cliente padrão'),
            'sale_chart_of_account_id' => $schema->string(),
            'sale_chart_of_account_name' => $schema->string(),
            'sale_return_chart_of_account_id' => $schema->string(),
            'sale_return_chart_of_account_name' => $schema->string(),
            'opening_chart_of_account_id' => $schema->string(),
            'opening_chart_of_account_name' => $schema->string(),
            'supply_chart_of_account_id' => $schema->string(),
            'supply_chart_of_account_name' => $schema->string(),
            'withdrawal_chart_of_account_id' => $schema->string(),
            'withdrawal_chart_of_account_name' => $schema->string(),
            'surplus_chart_of_account_id' => $schema->string(),
            'surplus_chart_of_account_name' => $schema->string(),
            'shortage_chart_of_account_id' => $schema->string(),
            'shortage_chart_of_account_name' => $schema->string(),
            'closing_chart_of_account_id' => $schema->string(),
            'closing_chart_of_account_name' => $schema->string(),
            'cost_center_id' => $schema->string(),
            'cost_center_name' => $schema->string(),
            'default_sales_channel_id' => $schema->string(),
            'sales_channel_name' => $schema->string(),
            'default_scale_id' => $schema->string(),
            'scale_name' => $schema->string(),
            'auto_post_opening_to_financial' => $schema->boolean(),
            'require_salesperson' => $schema->boolean(),
            'require_partner' => $schema->boolean(),
            'emit_nfce_mode' => $schema->string()->description('0 ou 1'),
            'receipt_footer_text' => $schema->string(),
        ];
    }
}
