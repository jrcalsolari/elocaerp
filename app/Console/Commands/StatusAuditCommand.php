<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;

/**
 * Inventário e guardrail do motor de situações:
 * - código que lê as flags legadas de status_definitions (devem passar pelo StatusBehaviorResolver);
 * - código que grava `status` fora do motor (coberto pela rede de segurança; migrar para StatusWorkflowService);
 * - com --integrity, registros cuja situação não confere com o estado base gravado.
 */
class StatusAuditCommand extends Command
{
    protected $signature = 'status:audit
                            {--integrity : Verifica, em cada tenant, registros com situação ausente ou divergente da base}
                            {--tenant=* : Tenants para --integrity (padrão: todos)}
                            {--check : Falha (exit 1) se houver leitura das flags legadas fora do motor ou divergência de integridade}
                            {--writers : Lista também os pontos que gravam status direto}';

    protected $description = 'Audita o uso de situações (flags legadas, gravações diretas de status e integridade dos registros)';

    /** Diretórios do próprio motor, liberados para ler/gravar diretamente. */
    private const ENGINE_PATHS = [
        'app/Support/Status/',
        'app/Services/Status/',
        'app/Models/StatusDefinition.php',
        'app/Console/Commands/StatusAuditCommand.php',
    ];

    /**
     * Leituras legadas ainda permitidas enquanto a migração de leitores não termina (fase 6).
     * Cada entrada sai desta lista quando o arquivo passa a usar o StatusBehaviorResolver.
     *
     * @var list<string>
     */
    private const LEGACY_READERS_ALLOWED = [
        'app/Http/Requests/Settings/StoreStatusDefinitionRequest.php',
        'app/Http/Requests/Settings/UpdateStatusDefinitionRequest.php',
        'app/Support/Export/StatusCatalogExportHandler.php',
        'app/Ai/Tools/StatusDefinitions/',
        'app/Ai/Catalog/StatusDefinitionAgentSchema.php',
    ];

    public function handle(StatusModuleRegistry $registry): int
    {
        $failed = false;

        $legacyReaders = $this->scan('/->(affects_stock|affects_financial|blocks_editing|show_in_listing)\b|[\'"](affects_stock|affects_financial|blocks_editing)[\'"]\s*,\s*true|where\([\'"](affects_stock|affects_financial|blocks_editing|show_in_listing)[\'"]/');
        $blocking = array_filter($legacyReaders, fn (array $hit) => ! $this->allowed($hit['file'], self::LEGACY_READERS_ALLOWED));

        $this->section('Leitura das flags legadas fora do motor', $legacyReaders, $blocking);

        if ($blocking !== [] && $this->option('check')) {
            $failed = true;
        }

        if ($this->option('writers')) {
            $writers = $this->scan('/update\(\[\s*[\'"]status[\'"]\s*=>|->status\s*=(?!=)|->forceFill\(\[\s*[\'"]status[\'"]/');
            $this->section('Gravação direta de status (rede de segurança ativa; migrar para o motor)', $writers);
        }

        $legacyModules = collect($registry->all())->filter->isLegacy()->keys()->implode(', ');
        $this->line('Módulos legados (ocultos da configuração): '.($legacyModules ?: '—'));

        if ($this->option('integrity') && ! $this->integrity($registry)) {
            $failed = $failed || $this->option('check');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<array{file: string, line: int, code: string}>
     */
    private function scan(string $pattern): array
    {
        $hits = [];
        $finder = Finder::create()->files()->in(base_path('app'))->name('*.php');

        foreach ($finder as $file) {
            $relative = 'app/'.str_replace('\\', '/', $file->getRelativePathname());

            if ($this->allowed($relative, self::ENGINE_PATHS)) {
                continue;
            }

            foreach (preg_split('/\R/', $file->getContents()) as $index => $line) {
                if (preg_match($pattern, $line)) {
                    $hits[] = ['file' => $relative, 'line' => $index + 1, 'code' => trim($line)];
                }
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $prefixes
     */
    private function allowed(string $file, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($file, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{file: string, line: int, code: string}>  $hits
     * @param  list<array{file: string, line: int, code: string}>|null  $blocking
     */
    private function section(string $title, array $hits, ?array $blocking = null): void
    {
        $files = collect($hits)->groupBy('file');
        $this->info("{$title}: ".count($hits).' ocorrência(s) em '.$files->count().' arquivo(s)');

        foreach ($files as $file => $fileHits) {
            $marker = $blocking !== null && collect($blocking)->contains('file', $file) ? '✗' : '·';
            $this->line("  {$marker} {$file} (".$fileHits->pluck('line')->implode(', ').')');
        }
    }

    private function integrity(StatusModuleRegistry $registry): bool
    {
        $ok = true;
        $tenantIds = $this->option('tenant') ?: Tenant::query()->pluck('id')->all();

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::query()->find($tenantId);

            if ($tenant === null) {
                continue;
            }

            $rows = $tenant->run(function () use ($registry): array {
                $rows = [];

                foreach ($registry->all() as $type => $module) {
                    $table = $module->recordTable();

                    if ($table === null || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'status_definition_id')) {
                        continue;
                    }

                    $missing = $module->scopeRecords(DB::table($table))
                        ->whereNotNull('status')
                        ->whereNull('status_definition_id')
                        ->count();

                    $mismatch = $module->scopeRecords(DB::table($table))
                        ->join('status_definitions as sd', 'sd.id', '=', "{$table}.status_definition_id")
                        ->whereRaw("COALESCE(sd.base_status, sd.`key`) <> {$table}.status")
                        ->count();

                    if ($missing > 0 || $mismatch > 0) {
                        $rows[] = [$type, $missing, $mismatch];
                    }
                }

                return $rows;
            });

            if ($rows === []) {
                $this->info("Integridade {$tenantId}: ok");

                continue;
            }

            $ok = false;
            $this->warn("Integridade {$tenantId}: divergências");
            $this->table(['Módulo', 'Sem situação', 'Situação ≠ base'], $rows);
        }

        return $ok;
    }
}
