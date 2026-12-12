<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\ActivationFile;
use App\Models\ActivationProject;
use App\Support\Activation\ActivationFileListPresenter;
use App\Support\Activation\ActivationProcessedFileStates;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class ActivationDiagnosticSliceService
{
    private const SLICES = ['tax_matrix', 'products', 'ncm', 'nfs'];

    public function resolveSlice(?string $slice): string
    {
        return in_array($slice, self::SLICES, true) ? $slice : 'tax_matrix';
    }

    /**
     * @return array{slice: string, page: int, per_page: int, search: ?string}
     */
    public function filtersFromRequest(Request $request): array
    {
        return [
            'slice' => $this->resolveSlice($request->string('diagnostic_slice')->toString() ?: null),
            'page' => max(1, $request->integer('diagnostic_page', 1)),
            'per_page' => min(100, max(5, $request->integer('diagnostic_per_page', 20))),
            'search' => $request->string('diagnostic_search')->toString() ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array{data: mixed, paginator?: LengthAwarePaginator}
     */
    public function paginate(
        ActivationProject $project,
        array $report,
        string $slice,
        int $page,
        int $perPage,
        ?string $search,
    ): array {
        if ($slice === 'nfs') {
            return ['paginator' => $this->paginateNfs($project, $page, $perPage)];
        }

        if ($slice === 'products') {
            $rows = $report['item_analytics']['top']['products'] ?? [];

            return ['paginator' => $this->paginateArray($rows, $page, $perPage, $search, ['label'])];
        }

        if ($slice === 'ncm') {
            $rows = $report['item_analytics']['top']['ncm'] ?? [];

            return ['paginator' => $this->paginateArray($rows, $page, $perPage, $search, ['key'])];
        }

        $matrix = $report['post_collection']['tax_matrix']['matrix'] ?? [];

        return ['paginator' => $this->paginateArray($matrix, $page, $perPage, $search, ['product_key', 'product_label', 'ncm', 'cfop'])];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $searchKeys
     */
    private function paginateArray(array $rows, int $page, int $perPage, ?string $search, array $searchKeys): LengthAwarePaginator
    {
        if ($search !== null && $search !== '') {
            $needle = mb_strtolower($search);
            $rows = array_values(array_filter($rows, function (array $row) use ($needle, $searchKeys): bool {
                foreach ($searchKeys as $key) {
                    $value = mb_strtolower((string) ($row[$key] ?? ''));
                    if ($value !== '' && str_contains($value, $needle)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        $total = count($rows);
        $offset = ($page - 1) * $perPage;
        $chunk = array_slice($rows, $offset, $perPage);

        return new LengthAwarePaginator(
            $chunk,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'pageName' => 'diagnostic_page'],
        );
    }

    private function paginateNfs(ActivationProject $project, int $page, int $perPage): LengthAwarePaginator
    {
        $query = ActivationFile::query()
            ->where('activation_project_id', $project->id)
            ->whereIn('state', ActivationProcessedFileStates::successStateValues())
            ->select([
                'id',
                'original_name',
                'state',
                'normalized',
                'classification',
                'identity_value',
                'fiscal_document_id',
            ])
            ->with('fiscalDocument:id,number,access_key,total')
            ->latest('activation_files.created_at');

        $paginator = $query->paginate($perPage, ['*'], 'diagnostic_page', $page);

        return $paginator->through(function (ActivationFile $file): array {
            $row = ActivationFileListPresenter::row($file);
            $normalized = $file->normalized ?? [];
            $totals = is_array($normalized['totals'] ?? null) ? $normalized['totals'] : [];

            $row['composition'] = [
                'subtotal' => $totals['subtotal'] ?? null,
                'freight' => $totals['freight_amount'] ?? null,
                'insurance' => $totals['insurance'] ?? null,
                'discount' => $totals['discount'] ?? null,
                'total' => $totals['total'] ?? null,
            ];

            return $row;
        });
    }
}
