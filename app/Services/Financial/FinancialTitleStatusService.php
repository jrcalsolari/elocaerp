<?php

namespace App\Services\Financial;

use App\Enums\EntityType;
use App\Models\FinancialTitle;
use App\Models\StatusDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FinancialTitleStatusService
{
    /** @var Collection<int, StatusDefinition>|null */
    private ?Collection $definitions = null;

    /**
     * @return Collection<int, StatusDefinition>
     */
    public function definitions(): Collection
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $this->definitions = StatusDefinition::query()
            ->where('entity_type', EntityType::FinancialTitle)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        if ($this->definitions->isEmpty()) {
            $this->definitions = collect($this->fallbackDefinitions());
        }

        return $this->definitions;
    }

    public function defaultStatusKey(): string
    {
        return $this->definitions()->firstWhere('is_default', true)?->key
            ?? $this->definitions()->first()?->key
            ?? 'open';
    }

    public function settledStatusKey(): string
    {
        return $this->definitions()->firstWhere('affects_financial', true)?->key ?? 'paid';
    }

    public function partialStatusKey(): string
    {
        return $this->definitions()->firstWhere('key', 'partial')?->key ?? 'partial';
    }

    public function cancelledStatusKey(): string
    {
        return $this->definitions()->firstWhere('key', 'cancelled')?->key ?? 'cancelled';
    }

    /**
     * @return list<string>
     */
    public function openForSettlementKeys(): array
    {
        return $this->definitions()
            ->filter(fn (StatusDefinition $status) => ! $status->affects_financial && $status->key !== $this->cancelledStatusKey())
            ->pluck('key')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function listingVisibleKeys(): array
    {
        $keys = $this->definitions()
            ->filter(fn (StatusDefinition $status) => $status->show_in_listing ?? true)
            ->pluck('key')
            ->values()
            ->all();

        return $keys !== [] ? $keys : ['open', 'partial', 'paid'];
    }

    public function isSettled(string $statusKey): bool
    {
        $definition = $this->definitions()->firstWhere('key', $statusKey);

        return $definition ? (bool) $definition->affects_financial : $statusKey === 'paid';
    }

    public function isCancelled(string $statusKey): bool
    {
        return $statusKey === $this->cancelledStatusKey();
    }

    public function isOpenForSettlement(string $statusKey): bool
    {
        return in_array($statusKey, $this->openForSettlementKeys(), true);
    }

    public function blocksEditing(string $statusKey): bool
    {
        $definition = $this->definitions()->firstWhere('key', $statusKey);

        if ($definition) {
            return (bool) $definition->blocks_editing;
        }

        return in_array($statusKey, ['paid', 'cancelled'], true);
    }

    public function resolveAfterPayment(FinancialTitle $title): string
    {
        if ((float) $title->paid_amount >= (float) $title->amount) {
            return $this->settledStatusKey();
        }

        if ((float) $title->paid_amount > 0) {
            return $this->partialStatusKey();
        }

        return $title->status;
    }

    public function resolveAfterReversal(FinancialTitle $title): string
    {
        if ((float) $title->paid_amount <= 0) {
            return $this->defaultStatusKey();
        }

        if ((float) $title->paid_amount < (float) $title->amount) {
            return $this->partialStatusKey();
        }

        return $this->settledStatusKey();
    }

    public function applyListingFilter(Builder $query): void
    {
        $query->whereIn('status', $this->listingVisibleKeys());
    }

    /**
     * @return array{
     *     labels: array<string, string>,
     *     tones: array<string, string>,
     *     settledKeys: list<string>,
     *     cancelledKeys: list<string>,
     *     openForSettlementKeys: list<string>
     * }
     */
    public function catalogForFrontend(): array
    {
        $labels = ['overdue' => 'Atrasado'];
        $tones = ['overdue' => 'red'];

        foreach ($this->definitions() as $status) {
            $labels[$status->key] = $status->label;
            $tones[$status->key] = $this->mapColorToTone($status->color);
        }

        return [
            'labels' => $labels,
            'tones' => $tones,
            'settledKeys' => [$this->settledStatusKey()],
            'cancelledKeys' => [$this->cancelledStatusKey()],
            'openForSettlementKeys' => $this->openForSettlementKeys(),
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function tqlStatusValues(): array
    {
        $values = $this->definitions()
            ->map(fn (StatusDefinition $status) => ['id' => $status->key, 'name' => $status->label])
            ->values()
            ->all();

        $values[] = ['id' => 'overdue', 'name' => 'Atrasado'];

        return $values;
    }

    private function mapColorToTone(string $color): string
    {
        return match ($color) {
            'purple' => 'indigo',
            default => $color,
        };
    }

    /**
     * @return list<StatusDefinition>
     */
    private function fallbackDefinitions(): array
    {
        return [
            new StatusDefinition([
                'entity_type' => EntityType::FinancialTitle,
                'key' => 'open',
                'label' => 'Em aberto',
                'color' => 'purple',
                'is_default' => true,
                'show_in_listing' => true,
            ]),
            new StatusDefinition([
                'entity_type' => EntityType::FinancialTitle,
                'key' => 'partial',
                'label' => 'Parcial',
                'color' => 'amber',
                'show_in_listing' => true,
            ]),
            new StatusDefinition([
                'entity_type' => EntityType::FinancialTitle,
                'key' => 'paid',
                'label' => 'Confirmado',
                'color' => 'green',
                'affects_financial' => true,
                'show_in_listing' => true,
            ]),
            new StatusDefinition([
                'entity_type' => EntityType::FinancialTitle,
                'key' => 'cancelled',
                'label' => 'Cancelado',
                'color' => 'red',
                'blocks_editing' => true,
                'show_in_listing' => false,
            ]),
        ];
    }
}
