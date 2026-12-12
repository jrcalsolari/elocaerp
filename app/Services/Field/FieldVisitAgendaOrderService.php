<?php

namespace App\Services\Field;

use App\Enums\FieldVisitStatus;
use App\Models\FieldVisit;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobileSettings;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class FieldVisitAgendaOrderService
{
    /** @var list<string> */
    private const OPEN_STATUSES = [
        FieldVisitStatus::Pending->value,
        FieldVisitStatus::Scheduled->value,
        FieldVisitStatus::EnRoute->value,
        FieldVisitStatus::InProgress->value,
        FieldVisitStatus::Paused->value,
    ];

    public function __construct(private readonly TenantSettingService $settings) {}

    public function isNextOpenVisit(FieldVisit $visit): bool
    {
        $technicianId = $visit->responsible_technician_id;
        if ($technicianId === null) {
            return true;
        }

        $day = $visit->scheduled_at?->toDateString() ?? now()->toDateString();
        $nextId = $this->nextOpenVisitId($technicianId, $day);

        return $nextId === null || $nextId === $visit->id;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function assertMayStartVisit(FieldVisit $visit, bool $fromMobile, FieldVisitStatus $to): void
    {
        if (! $fromMobile) {
            return;
        }

        if (! in_array($to, [FieldVisitStatus::EnRoute, FieldVisitStatus::InProgress], true)) {
            return;
        }

        if ((bool) $this->settings->get(FieldMobileSettings::KEY_ALLOW_OUT_OF_ORDER_START, true)) {
            return;
        }

        if ($this->isNextOpenVisit($visit)) {
            return;
        }

        throw new InvalidArgumentException(
            'Siga a ordem da agenda: conclua ou avance as visitas anteriores antes de iniciar esta.',
        );
    }

    /**
     * @param  list<string>  $visitIdsInOrder
     *
     * @throws InvalidArgumentException
     */
    public function reorderForTechnician(string $technicianId, string $date, array $visitIdsInOrder): int
    {
        if (! (bool) $this->settings->get(FieldMobileSettings::KEY_ALLOW_REORDER_AGENDA, false)) {
            throw new InvalidArgumentException('Reordenar agenda não está habilitado para este tenant.');
        }

        $visitIdsInOrder = array_values(array_unique(array_filter($visitIdsInOrder)));
        if ($visitIdsInOrder === []) {
            throw new InvalidArgumentException('Informe a ordem das visitas.');
        }

        $visits = FieldVisit::query()
            ->whereIn('id', $visitIdsInOrder)
            ->where('responsible_technician_id', $technicianId)
            ->whereDate('scheduled_at', $date)
            ->whereNull('archived_at')
            ->get()
            ->keyBy('id');

        if ($visits->count() !== count($visitIdsInOrder)) {
            throw new InvalidArgumentException('Uma ou mais visitas não pertencem ao colaborador ou ao dia informado.');
        }

        foreach ($visitIdsInOrder as $index => $visitId) {
            FieldVisit::query()->whereKey($visitId)->update(['sequence' => $index + 1]);
        }

        return count($visitIdsInOrder);
    }

    /**
     * @return Collection<int, FieldVisit>
     */
    public function openVisitsForDay(string $technicianId, string $date): Collection
    {
        return FieldVisit::query()
            ->where('responsible_technician_id', $technicianId)
            ->whereDate('scheduled_at', $date)
            ->whereNull('archived_at')
            ->whereIn('status', self::OPEN_STATUSES)
            ->orderByRaw('CASE WHEN sequence IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sequence')
            ->orderBy('scheduled_at')
            ->get();
    }

    private function nextOpenVisitId(string $technicianId, string $date): ?string
    {
        return $this->openVisitsForDay($technicianId, $date)->first()?->id;
    }

    public function dayForVisit(FieldVisit $visit): string
    {
        return $visit->scheduled_at instanceof Carbon
            ? $visit->scheduled_at->toDateString()
            : now()->toDateString();
    }
}
