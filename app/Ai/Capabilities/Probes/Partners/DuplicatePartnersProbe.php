<?php

namespace App\Ai\Capabilities\Probes\Partners;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use Illuminate\Support\Facades\DB;

/**
 * Parceiros com o mesmo nome (o documento já é único no banco; nome repetido costuma ser cadastro duplicado sem CPF/CNPJ).
 */
class DuplicatePartnersProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'partners.duplicate_names';
    }

    public function label(): string
    {
        return 'Cadastros de parceiros com nome repetido';
    }

    public function permission(): string
    {
        return 'partners.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_PARTNERS;
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $base = $this->table('partners')->whereNull('deleted_at');

        if ($partnerId = $scope->recordId('partner')) {
            $name = $this->table('partners')->where('id', $partnerId)->value('name');
            $base->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $name))]);
        }

        $groups = (clone $base)
            ->selectRaw('LOWER(TRIM(name)) AS normalized, COUNT(*) AS total')
            ->groupByRaw('LOWER(TRIM(name))')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('total')
            ->limit(50)
            ->get();

        if ($groups->isEmpty()) {
            return ProbeResult::clear($this, 'Nenhum parceiro com nome repetido.');
        }

        $rows = (clone $base)
            ->whereIn(DB::raw('LOWER(TRIM(name))'), $groups->pluck('normalized')->all())
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'document']);

        $duplicates = (int) $groups->sum(fn ($group) => (int) $group->total - 1);

        return ProbeResult::attention(
            $this,
            "{$groups->count()} nome(s) aparecem em mais de um cadastro ({$duplicates} cadastro(s) possivelmente duplicado(s)).",
            $duplicates,
            $rows->map(fn ($row) => [
                'entity_type' => 'partner',
                'id' => $row->id,
                'label' => $row->name.($row->document ? " ({$row->document})" : ''),
            ])->all(),
        );
    }
}
