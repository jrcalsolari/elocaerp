<?php

namespace App\Jobs\Notifications;

use App\Models\FinancialTitle;
use App\Models\Tenant;
use App\Services\Notifications\DomainNotificationDispatcher;
use App\Services\Organization\TenantNotificationSettingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

class DispatchOverdueFinancialTitleNotificationsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $tenantId,
    ) {}

    public function handle(
        DomainNotificationDispatcher $dispatcher,
        TenantNotificationSettingService $settings,
    ): void {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant) {
            return;
        }

        tenancy()->initialize($tenant);

        if (! $settings->enabled('financial.title.overdue', 'in_app')
            && ! $settings->enabled('title.overdue', 'in_app')) {
            return;
        }

        $today = Carbon::today()->toDateString();

        FinancialTitle::query()
            ->whereIn('status', ['open', 'partial', 'overdue'])
            ->whereDate('due_date', '<', $today)
            ->where('amount', '>', 0)
            ->orderBy('id')
            ->chunkById(100, function ($titles) use ($dispatcher) {
                foreach ($titles as $title) {
                    $dispatcher->financialTitleOverdue($title);
                }
            });
    }
}
