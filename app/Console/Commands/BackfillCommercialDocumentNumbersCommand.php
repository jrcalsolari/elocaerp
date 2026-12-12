<?php

namespace App\Console\Commands;

use App\Enums\CommercialDocumentType;
use App\Services\Organization\DocumentSequenceService;
use Illuminate\Console\Command;

class BackfillCommercialDocumentNumbersCommand extends Command
{
    protected $signature = 'commercial:backfill-numbers
                            {--type= : Tipo do documento (ex.: purchase_order, purchase_quote). Omitir = todos com numeração}';

    protected $description = 'Atribui números sequenciais a documentos comerciais sem número';

    public function handle(DocumentSequenceService $sequences): int
    {
        $typeOption = $this->option('type');

        $types = $typeOption
            ? [CommercialDocumentType::from($typeOption)->value]
            : [
                CommercialDocumentType::PurchaseOrder->value,
                CommercialDocumentType::PurchaseQuote->value,
                CommercialDocumentType::Sale->value,
                CommercialDocumentType::Quotation->value,
                CommercialDocumentType::Rental->value,
                CommercialDocumentType::Proposal->value,
                CommercialDocumentType::Negotiation->value,
                CommercialDocumentType::ServiceOrder->value,
            ];

        $total = 0;

        foreach ($types as $documentType) {
            $count = $sequences->backfillMissingNumbers($documentType);

            if ($count > 0) {
                $this->info("{$documentType}: {$count} documento(s) numerado(s).");
            }

            $total += $count;
        }

        if ($total === 0) {
            $this->info('Nenhum documento sem número encontrado.');
        }

        return self::SUCCESS;
    }
}
