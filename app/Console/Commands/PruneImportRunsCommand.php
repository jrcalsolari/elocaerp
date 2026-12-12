<?php

namespace App\Console\Commands;

use App\Enums\ImportRunPhase;
use App\Models\ImportRun;
use App\Support\Storage\TemporaryObjectTransfer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Concerns\HasATenantsOption;
use Stancl\Tenancy\Concerns\TenantAwareCommand;
use Throwable;

class PruneImportRunsCommand extends Command
{
    use HasATenantsOption;
    use TenantAwareCommand;

    protected $signature = 'imports:prune';

    protected $description = 'Descarta importações abandonadas e apaga os arquivos do bucket temporário';

    public function handle(TemporaryObjectTransfer $transfer): int
    {
        $cutoff = now()->subHours(max(1, (int) config('import.prune_after_hours', 24)));
        $disk = Storage::disk($transfer->diskName());
        $pruned = 0;

        ImportRun::query()
            ->whereNotIn('phase', [ImportRunPhase::Completed->value])
            ->where('updated_at', '<', $cutoff)
            ->each(function (ImportRun $run) use ($disk, &$pruned): void {
                try {
                    $disk->delete($run->file_key);
                } catch (Throwable $exception) {
                    report($exception);
                }

                $run->delete();
                $pruned++;
            });

        $this->info("Importações descartadas: {$pruned}");

        return self::SUCCESS;
    }
}
