<?php

namespace App\Console\Commands;

use App\Services\Field\FieldRecurrenceService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use Stancl\Tenancy\Concerns\TenantAwareCommand;

class ProcessFieldRecurrencesCommand extends Command
{
    use HasATenantsOption;
    use TenantAwareCommand;

    protected $signature = 'field:process-recurrences {--date=}';

    protected $description = 'Gera O.S./visitas a partir de recorrências Field vencidas';

    public function handle(FieldRecurrenceService $service): int
    {
        $date = $this->option('date')
            ? Carbon::parse($this->option('date'))
            : now();

        $count = $service->processDue($date);
        $this->info("Recorrências processadas: {$count}");

        return self::SUCCESS;
    }
}
