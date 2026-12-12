<?php

namespace App\Ai\Tools\PdvSettings\Concerns;

use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\Partner;
use App\Models\PdvScale;
use App\Models\SalesChannel;
use Laravel\Ai\Tools\Request;

trait ResolvesPdvSettingsLookups
{
    protected function resolvePartnerId(Request $request, string $idKey = 'default_consumer_partner_id', string $nameKey = 'partner_name'): ?string
    {
        $partnerId = (string) $request->string($idKey);

        if ($partnerId !== '' && Partner::query()->whereKey($partnerId)->where('is_client', true)->exists()) {
            return $partnerId;
        }

        $partnerName = trim((string) $request->string($nameKey));

        if ($partnerName === '') {
            return null;
        }

        return Partner::query()
            ->where('is_client', true)
            ->where(function ($query) use ($partnerName) {
                $query->where('name', 'like', $partnerName)
                    ->orWhere('name', 'like', "%{$partnerName}%");
            })
            ->value('id');
    }

    protected function resolveChartOfAccountId(Request $request, string $idKey, string $nameKey): ?string
    {
        $accountId = (string) $request->string($idKey);

        if ($accountId !== '' && ChartOfAccount::query()->whereKey($accountId)->exists()) {
            return $accountId;
        }

        $accountName = trim((string) $request->string($nameKey));

        if ($accountName === '') {
            return null;
        }

        return ChartOfAccount::query()
            ->where('active', true)
            ->where(function ($query) use ($accountName) {
                $query->where('name', 'like', $accountName)
                    ->orWhere('name', 'like', "%{$accountName}%")
                    ->orWhere('code', 'like', "%{$accountName}%");
            })
            ->value('id');
    }

    protected function resolveCostCenterId(Request $request): ?string
    {
        $centerId = (string) $request->string('cost_center_id');

        if ($centerId !== '' && CostCenter::query()->whereKey($centerId)->exists()) {
            return $centerId;
        }

        $centerName = trim((string) $request->string('cost_center_name'));

        if ($centerName === '') {
            return null;
        }

        return CostCenter::query()
            ->where('active', true)
            ->where(function ($query) use ($centerName) {
                $query->where('name', 'like', $centerName)
                    ->orWhere('name', 'like', "%{$centerName}%")
                    ->orWhere('code', 'like', "%{$centerName}%");
            })
            ->value('id');
    }

    protected function resolveSalesChannelId(Request $request): ?string
    {
        $channelId = (string) $request->string('default_sales_channel_id');

        if ($channelId !== '' && SalesChannel::query()->whereKey($channelId)->exists()) {
            return $channelId;
        }

        $channelName = trim((string) $request->string('sales_channel_name'));

        if ($channelName === '') {
            return null;
        }

        return SalesChannel::query()
            ->where('active', true)
            ->where(function ($query) use ($channelName) {
                $query->where('name', 'like', $channelName)
                    ->orWhere('name', 'like', "%{$channelName}%");
            })
            ->value('id');
    }

    protected function resolveScaleId(Request $request): ?string
    {
        $scaleId = (string) $request->string('default_scale_id');

        if ($scaleId !== '' && PdvScale::query()->whereKey($scaleId)->exists()) {
            return $scaleId;
        }

        $scaleName = trim((string) $request->string('scale_name'));

        if ($scaleName === '') {
            return null;
        }

        return PdvScale::query()
            ->where('active', true)
            ->where(function ($query) use ($scaleName) {
                $query->where('name', 'like', $scaleName)
                    ->orWhere('name', 'like', "%{$scaleName}%");
            })
            ->value('id');
    }
}
