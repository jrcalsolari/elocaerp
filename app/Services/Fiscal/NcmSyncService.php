<?php

namespace App\Services\Fiscal;

use App\Models\Ncm;
use App\Services\Integrations\BrasilApiNcmService;
use Illuminate\Support\Facades\DB;

class NcmSyncService
{
    public function __construct(
        private readonly BrasilApiNcmService $brasilApi,
    ) {}

    /**
     * @return array{created: int, updated: int, restored: int, removed: int}
     */
    public function sync(): array
    {
        $remoteItems = $this->brasilApi->listAll();

        $remoteByCode = [];

        foreach ($remoteItems as $item) {
            $remoteByCode[$item['code']] = $item;
        }

        $stats = [
            'created' => 0,
            'updated' => 0,
            'restored' => 0,
            'removed' => 0,
        ];

        DB::transaction(function () use ($remoteByCode, &$stats) {
            $existing = Ncm::withTrashed()->get()->keyBy('code');
            $now = now();

            foreach ($remoteByCode as $code => $attributes) {
                $current = $existing->get($code);

                if ($current === null) {
                    Ncm::query()->create($attributes);
                    $stats['created']++;

                    continue;
                }

                if ($current->trashed()) {
                    $current->restore();
                    $stats['restored']++;
                }

                $current->fill($attributes);
                $current->synced_at = $now;

                if ($current->isDirty()) {
                    $current->save();
                    $stats['updated']++;
                }
            }

            $removed = Ncm::query()
                ->whereNotIn('code', array_keys($remoteByCode))
                ->get();

            foreach ($removed as $ncm) {
                $ncm->delete();
                $stats['removed']++;
            }
        });

        return $stats;
    }
}
