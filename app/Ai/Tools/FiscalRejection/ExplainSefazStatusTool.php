<?php

namespace App\Ai\Tools\FiscalRejection;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Support\Fiscal\SefazStatusCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ExplainSefazStatusTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly SefazStatusCatalog $catalog,
    ) {}

    public function description(): Stringable|string
    {
        return 'Explica cStat SEFAZ frequentes (573, 656, 1069, etc.) com orientações no ERP. Complementa o xMotivo oficial.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.documents.view')) {
            return $error;
        }

        $code = trim((string) $request->string('status_code'));

        if ($code === '') {
            return $this->json([
                'catalog' => array_keys($this->catalog->all()),
                'hint' => 'Informe status_code para detalhar um cStat específico.',
            ]);
        }

        $entry = $this->catalog->explain($code);

        if ($entry === null) {
            return $this->json([
                'status_code' => $code,
                'hint' => 'Sem entrada no catálogo interno; use status_message do documento e parametrização RN-FAT-04.',
            ]);
        }

        return $this->json($entry);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status_code' => $schema->string()->description('Código cStat retornado pela SEFAZ (ex.: 573)'),
        ];
    }
}
