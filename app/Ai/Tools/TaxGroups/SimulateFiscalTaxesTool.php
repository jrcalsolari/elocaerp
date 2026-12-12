<?php

namespace App\Ai\Tools\TaxGroups;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Product;
use App\Services\Fiscal\FiscalSimulatorService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Roda o simulador fiscal da tela (mesmo motor de impostos das notas) para responder "quanto de imposto" sem o
 * modelo calcular nada. Só leitura: não grava nem altera grupos.
 */
class SimulateFiscalTaxesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Simula os impostos de uma operação com o motor fiscal real (o mesmo do simulador da tela e das notas). '
            .'Use para "quanto de imposto", comparar grupos tributários, naturezas ou UF de destino. '
            .'Os valores vêm calculados pelo servidor: apresente-os como estão, nunca recalcule. '
            .'Ids de grupo, natureza, filial e produto vêm de QueryTaxGroupsTool ou da conversa; não invente ids.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.simulator.view')) {
            return $error;
        }

        $validator = Validator::make($request->all(), [
            'base_amount' => ['required', 'numeric', 'min:0'],
            'tax_group_id' => ['nullable', 'exists:tax_groups,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'operation_nature_id' => ['nullable', 'exists:operation_natures,id'],
            'destination_state' => ['nullable', 'string', 'size:2'],
            'product_id' => ['nullable', 'exists:products,id'],
            'is_shipment' => ['boolean'],
            'scenario' => ['nullable', 'string', 'max:40'],
        ]);

        if ($validator->fails()) {
            return json_encode(['error' => 'Dados da simulação inválidos.', 'details' => $validator->errors()->toArray()], JSON_UNESCAPED_UNICODE);
        }

        $input = $validator->validated();
        $simulator = app(FiscalSimulatorService::class);
        $result = ! empty($input['product_id'])
            ? $simulator->simulateProduct(Product::query()->findOrFail($input['product_id']), $input)
            : $simulator->simulate($input);

        return json_encode(['input' => $input, 'result' => $result], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'base_amount' => $schema->number()->description('Valor da operação (base) em reais')->required(),
            'tax_group_id' => $schema->string()->description('Grupo tributário (UUID); vazio usa o do produto ou o padrão'),
            'branch_id' => $schema->string()->description('Filial emitente (UUID)'),
            'operation_nature_id' => $schema->string()->description('Natureza de operação (UUID)'),
            'destination_state' => $schema->string()->description('UF de destino com 2 letras, ex.: SP'),
            'product_id' => $schema->string()->description('Produto (UUID): usa o grupo tributário do produto'),
            'is_shipment' => $schema->boolean()->description('Remessa (envio de locação) em vez de venda'),
            'scenario' => $schema->string()->description('Cenário oficial de referência (usa a base fixa de R$ 1.000 do cenário): private_2026, uniao, municipio, simples_2026, realty_70, mixed, shipment'),
        ];
    }
}
