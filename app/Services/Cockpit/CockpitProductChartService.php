<?php

namespace App\Services\Cockpit;

use App\Enums\RecordOrigin;
use App\Models\CommercialDocumentItem;
use App\Models\FiscalDocumentItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class CockpitProductChartService
{
    /**
     * @param  array<int, string|\BackedEnum>  $types
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topByDocumentTypes(array $types, int $days = 90, int $limit = 8): array
    {
        $typeValues = collect($types)->map(fn ($type) => $type instanceof \BackedEnum ? $type->value : $type)->all();
        $from = now()->subDays($days)->toDateString();

        return CommercialDocumentItem::query()
            ->select([
                'products.name',
                DB::raw('SUM(commercial_document_items.total) as total'),
                DB::raw('SUM(commercial_document_items.quantity) as quantity'),
            ])
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->join('products', 'products.id', '=', 'commercial_document_items.product_id')
            ->whereIn('commercial_documents.type', $typeValues)
            ->whereNotIn('commercial_documents.status', ['cancelled'])
            ->whereNull('commercial_documents.deleted_at')
            ->whereRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) >= ?', [$from])
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'total' => round((float) $row->total, 2),
                'quantity' => round((float) $row->quantity, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topByDocumentTypesQuantity(array $types, int $days = 90, int $limit = 8): array
    {
        $rows = $this->topByDocumentTypes($types, $days, $limit * 3);

        return collect($rows)
            ->sortByDesc('quantity')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string|\BackedEnum>  $types
     * @return array<int, array{name: string, y: float}>
     */
    public function topCategoriesByDocumentTypes(array $types, int $days = 90, int $limit = 8): array
    {
        $typeValues = collect($types)->map(fn ($type) => $type instanceof \BackedEnum ? $type->value : $type)->all();
        $from = now()->subDays($days)->toDateString();

        return CommercialDocumentItem::query()
            ->select([
                DB::raw("COALESCE(product_categories.name, 'Sem categoria') as name"),
                DB::raw('SUM(commercial_document_items.total) as total'),
            ])
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->join('products', 'products.id', '=', 'commercial_document_items.product_id')
            ->leftJoin('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->whereIn('commercial_documents.type', $typeValues)
            ->whereNotIn('commercial_documents.status', ['cancelled'])
            ->whereNull('commercial_documents.deleted_at')
            ->whereRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) >= ?', [$from])
            ->groupBy('product_categories.id', 'product_categories.name')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'y' => round((float) $row->total, 2)])
            ->all();
    }

    /**
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topByStockMovements(int $days = 30, int $limit = 8): array
    {
        $from = now()->subDays($days)->toDateString();

        return StockMovement::query()
            ->select([
                'products.name',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(ABS(stock_movements.quantity)) as quantity'),
            ])
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->whereDate('stock_movements.created_at', '>=', $from)
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('quantity')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'total' => (float) $row->total,
                'quantity' => round((float) $row->quantity, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topZeroStockProducts(int $limit = 8): array
    {
        return StockBalance::query()
            ->select([
                'products.name',
                DB::raw('SUM(stock_balances.quantity) as quantity'),
            ])
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.quantity', '<=', 0)
            ->groupBy('products.id', 'products.name')
            ->orderBy('quantity')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'total' => abs((float) $row->quantity),
                'quantity' => (float) $row->quantity,
            ])
            ->all();
    }

    /**
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topReservedProducts(int $limit = 8): array
    {
        return StockBalance::query()
            ->select([
                'products.name',
                DB::raw('SUM(stock_balances.reserved_quantity) as quantity'),
            ])
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.reserved_quantity', '>', 0)
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('quantity')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'total' => round((float) $row->quantity, 2),
                'quantity' => round((float) $row->quantity, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topByOperationalMovements(?string $movementType = null, int $days = 90, int $limit = 8): array
    {
        $from = now()->subDays($days)->toDateString();

        $query = CommercialDocumentItem::query()
            ->select([
                'products.name',
                DB::raw('COUNT(DISTINCT commercial_documents.id) as total'),
                DB::raw('SUM(commercial_document_items.quantity) as quantity'),
            ])
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->join('products', 'products.id', '=', 'commercial_document_items.product_id')
            ->whereNotIn('commercial_documents.status', ['cancelled'])
            ->whereDate('commercial_documents.created_at', '>=', $from);

        if ($movementType !== null) {
            $query->where('commercial_documents.type', $movementType);
        }

        return $query
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('quantity')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'total' => (float) $row->total,
                'quantity' => round((float) $row->quantity, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topByAuthorizedFiscalDocuments(int $days = 90, int $limit = 8): array
    {
        $from = now()->subDays($days)->toDateString();

        return FiscalDocumentItem::query()
            ->select([
                DB::raw("COALESCE(products.name, fiscal_document_items.description, 'Sem produto') as name"),
                DB::raw('SUM(fiscal_document_items.total) as total'),
                DB::raw('SUM(fiscal_document_items.quantity) as quantity'),
            ])
            ->join('fiscal_documents', 'fiscal_documents.id', '=', 'fiscal_document_items.fiscal_document_id')
            ->leftJoin('products', 'products.id', '=', 'fiscal_document_items.product_id')
            ->where('fiscal_documents.status', 'authorized')
            ->where(function ($query) {
                $query->whereNull('fiscal_documents.record_origin')
                    ->orWhere('fiscal_documents.record_origin', '!=', RecordOrigin::ActivationImport->value);
            })
            ->whereDate('fiscal_documents.issue_date', '>=', $from)
            ->groupBy('products.id', 'products.name', 'fiscal_document_items.description')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'total' => round((float) $row->total, 2),
                'quantity' => round((float) $row->quantity, 2),
            ])
            ->all();
    }
}
