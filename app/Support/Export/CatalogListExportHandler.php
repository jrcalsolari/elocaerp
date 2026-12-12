<?php

namespace App\Support\Export;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

interface CatalogListExportHandler
{
    public function key(): string;

    public function title(): string;

    public function filenamePrefix(): string;

    public function permission(): ?string;

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public function availableColumns(): array;

    public function buildQuery(Request $request, bool $applyListFilters): Builder;

    /**
     * @param  list<string>  $selectedColumnKeys
     * @return array<string, string>
     */
    public function mapRow(object $record, array $selectedColumnKeys): array;
}
