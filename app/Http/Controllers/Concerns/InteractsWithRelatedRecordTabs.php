<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Tql\SimpleFieldQlService;
use App\Support\RelatedRecords\RelatedRecordListBuilder;
use App\Support\RelatedRecords\RelatedRecordQueries;
use App\Support\RelatedRecords\RelatedRecordShowResolver;
use App\Support\RelatedRecords\RelatedRecordTabRegistry;
use Illuminate\Http\Request;

trait InteractsWithRelatedRecordTabs
{
    /**
     * @return array<string, mixed>
     */
    protected function relatedRecordTabProps(
        Request $request,
        SimpleFieldQlService $tql,
        string $context,
        string $recordId,
        ?string $tabId = null,
    ): array {
        $tabId ??= $this->resolveRelatedRecordTabId($request, $context);

        if ($tabId === '' || ! RelatedRecordTabRegistry::isRelatedTab($context, $tabId)) {
            return [];
        }

        $definition = RelatedRecordTabRegistry::find($context, $tabId);
        if ($definition === null) {
            return [];
        }

        $query = RelatedRecordQueries::build($definition, $context, $recordId);

        return RelatedRecordListBuilder::build($request, $tql, $query, $definition);
    }

    protected function resolveRelatedRecordTabId(Request $request, string $context): string
    {
        if ($context === 'asset' && $request->input('_asset_modal') === 'edit') {
            return (string) $request->query('asset_tab', '');
        }

        return (string) $request->query('tab', '');
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function relatedShowModalProps(Request $request): ?array
    {
        if ($request->input('_related_modal') !== 'show') {
            return null;
        }

        $recordId = $request->input('_related_record');
        $showType = $request->input('_related_show');

        if (! $recordId || ! $showType) {
            return null;
        }

        return app(RelatedRecordShowResolver::class)->resolve((string) $showType, (string) $recordId);
    }

    /**
     * @return list<string>
     */
    protected function relatedRecordReloadOnly(string $tabId): array
    {
        return [
            "{$tabId}Items",
            "{$tabId}Filters",
            "{$tabId}TqlSchema",
            "{$tabId}FieldLabels",
            "{$tabId}Show",
            "{$tabId}Profile",
            'modalProps',
            'relatedModalProps',
        ];
    }
}
