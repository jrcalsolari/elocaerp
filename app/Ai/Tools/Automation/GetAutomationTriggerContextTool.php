<?php

declare(strict_types=1);

namespace App\Ai\Tools\Automation;

use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use BackedEnum;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetAutomationTriggerContextTool implements Tool
{
    public function __construct(
        private readonly ?CommercialDocument $document,
        private readonly ?FinancialTitle $financialTitle,
        private readonly ?FiscalDocument $fiscalDocument,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna o contexto do gatilho atual (documento comercial, título financeiro ou documento fiscal vinculado à execução). '
            .'Consulte sempre no início da missão antes de buscar dados no tenant.';
    }

    public function handle(Request $request): Stringable|string
    {
        $payload = [
            'commercial_document' => $this->document === null ? null : [
                'id' => $this->document->id,
                'number' => $this->document->number,
                'type' => $this->scalarValue($this->document->type),
                'status' => $this->scalarValue($this->document->status),
            ],
            'financial_title' => $this->financialTitle === null ? null : [
                'id' => $this->financialTitle->id,
                'type' => $this->scalarValue($this->financialTitle->type),
                'status' => $this->scalarValue($this->financialTitle->status),
                'description' => $this->financialTitle->description,
                'amount' => $this->financialTitle->amount,
                'due_date' => $this->financialTitle->due_date?->toDateString(),
            ],
            'fiscal_document' => $this->fiscalDocument === null ? null : [
                'id' => $this->fiscalDocument->id,
                'number' => $this->fiscalDocument->number,
                'type' => $this->scalarValue($this->fiscalDocument->type),
                'status' => $this->scalarValue($this->fiscalDocument->status),
                'status_message' => $this->fiscalDocument->status_message,
            ],
        ];

        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    private function scalarValue(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        return $value === null ? null : (string) $value;
    }
}
