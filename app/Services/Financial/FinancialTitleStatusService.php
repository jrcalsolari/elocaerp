<?php

namespace App\Services\Financial;

use App\Enums\EntityType;
use App\Enums\StatusCapability;
use App\Enums\StatusCategory;
use App\Models\FinancialTitle;
use App\Models\StatusDefinition;
use App\Support\Status\BaseState;
use App\Support\Status\StatusBehaviorResolver;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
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

        $this->definitions = app(StatusCatalogRepository::class)->forEntity(EntityType::FinancialTitle);

        if ($this->definitions->isEmpty()) {
            $this->definitions = collect($this->fallbackDefinitions());
        }

        return $this->definitions;
    }

    public function defaultStatusKey(): string
    {
        return $this->catalog()->initial(EntityType::FinancialTitle)?->baseKey()
            ?? $this->module()->initialBase()->key;
    }

    public function settledStatusKey(): string
    {
        return $this->firstBaseWith(StatusCapability::SettlesFinancial) ?? 'paid';
    }

    public function partialStatusKey(): string
    {
        return $this->module()->baseState('partial')?->key ?? 'partial';
    }

    public function cancelledStatusKey(): string
    {
        foreach ($this->module()->baseStates() as $base) {
            if ($base->category === StatusCategory::Cancelled) {
                return $base->key;
            }
        }

        return 'cancelled';
    }

    /**
     * Estados base com saldo em aberto (aceitam baixa).
     *
     * @return list<string>
     */
    public function openForSettlementKeys(): array
    {
        return $this->baseKeysWhere(fn (BaseState $base) => $base->has(StatusCapability::CountsAsOpenBalance));
    }

    /**
     * Estados base exibidos na listagem padrão.
     *
     * @return list<string>
     */
    public function listingVisibleKeys(): array
    {
        $keys = $this->baseKeysWhere(fn (BaseState $base) => ! $base->has(StatusCapability::HiddenFromDefaultListing));

        return $keys !== [] ? $keys : ['open', 'partial', 'paid'];
    }

    public function isSettled(string $statusKey): bool
    {
        return $this->resolver()->hasCapability(EntityType::FinancialTitle, $statusKey, StatusCapability::SettlesFinancial);
    }

    public function isCancelled(string $statusKey): bool
    {
        return $this->resolver()->category(EntityType::FinancialTitle, $statusKey) === StatusCategory::Cancelled;
    }

    public function isOpenForSettlement(string $statusKey): bool
    {
        return $this->resolver()->hasCapability(EntityType::FinancialTitle, $statusKey, StatusCapability::CountsAsOpenBalance);
    }

    public function blocksEditing(string $statusKey): bool
    {
        return $this->resolver()->blocksEditing(EntityType::FinancialTitle, $statusKey);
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

    /**
     * Listagem padrão: estados base visíveis, sem as situações marcadas para não aparecer na listagem.
     */
    public function applyListingFilter(Builder $query): void
    {
        $table = $query->getModel()->getTable();
        $hiddenSituations = $this->catalog()->forEntity(EntityType::FinancialTitle, activeOnly: false)
            ->filter(fn (StatusDefinition $status) => ! $this->resolver()->showInListing(EntityType::FinancialTitle, $status->key))
            ->modelKeys();

        $query->whereIn("{$table}.status", $this->listingVisibleKeys());

        if ($hiddenSituations !== []) {
            $query->where(fn (Builder $inner) => $inner
                ->whereNull("{$table}.status_definition_id")
                ->orWhereNotIn("{$table}.status_definition_id", $hiddenSituations));
        }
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

    private function module(): StatusModuleDefinition
    {
        return app(StatusModuleRegistry::class)->for(EntityType::FinancialTitle);
    }

    private function catalog(): StatusCatalogRepository
    {
        return app(StatusCatalogRepository::class);
    }

    private function resolver(): StatusBehaviorResolver
    {
        return app(StatusBehaviorResolver::class);
    }

    private function firstBaseWith(StatusCapability $capability): ?string
    {
        return $this->baseKeysWhere(fn (BaseState $base) => $base->has($capability))[0] ?? null;
    }

    /**
     * @param  callable(BaseState): bool  $predicate
     * @return list<string>
     */
    private function baseKeysWhere(callable $predicate): array
    {
        return collect($this->module()->baseStates())
            ->filter($predicate)
            ->map(fn (BaseState $base) => $base->key)
            ->values()
            ->all();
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
