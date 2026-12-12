<?php

namespace App\Construtor\Qa;

use App\Models\ConstrutorPage;

class PageQaRunner
{
    /**
     * @param  list<string>  $checklist
     * @param  array<string, string>|null  $pendingFiles
     * @return array{valid: bool, errors: list<string>}
     */
    public function run(ConstrutorPage $page, array $checklist, ?array $pendingFiles = null): array
    {
        $errors = [];
        $entryContent = null;

        if ($pendingFiles !== null) {
            foreach ($pendingFiles as $path => $content) {
                if (str_contains($path, 'Page.tsx')) {
                    $entryContent = $content;
                    break;
                }
            }

            if ($entryContent === null) {
                $errors[] = 'QA: arquivo Page.tsx ausente.';
            }
        } elseif ($page->files()->where('path', 'like', '%Page.tsx')->doesntExist()) {
            $errors[] = 'QA: arquivo Page.tsx ausente.';
        } else {
            $entryContent = $page->files()->where('path', 'like', '%Page.tsx')->first()?->content;
        }

        if ($entryContent !== null) {
            if (! str_contains($entryContent, 'export default')) {
                $errors[] = 'QA: Page.tsx deve exportar componente default.';
            }

            if (in_array('delete_confirm_dialog', $checklist, true) && ! str_contains($entryContent, 'useConfirm')) {
                $errors[] = 'QA: confirmação de exclusão requer useConfirm.';
            }

            if (in_array('edit_button', $checklist, true) && ! str_contains($entryContent, 'Editar')) {
                $errors[] = 'QA: botão Editar não encontrado.';
            }

            if (in_array('table_loads', $checklist, true)) {
                if (! str_contains($entryContent, 'requestApi')) {
                    $errors[] = 'QA: listagem deve usar requestApi.';
                }

                if (! str_contains($entryContent, 'DataTable')) {
                    $errors[] = 'QA: listagem deve usar DataTable do ERP.';
                }
            }

            if (in_array('metrics_render', $checklist, true)) {
                $hasMetrics = str_contains($entryContent, '<Metric')
                    || str_contains($entryContent, 'Components/Metric')
                    || str_contains($entryContent, 'loadCount');

                if (! $hasMetrics) {
                    $errors[] = 'QA: dashboard deve renderizar Metric do ERP.';
                }
            }

            if (in_array('kanban_visible', $checklist, true) && ! str_contains($entryContent, 'KanbanBoard')) {
                $errors[] = 'QA: kanban deve usar KanbanBoard do ERP.';
            }

            if (in_array('charts_render', $checklist, true)) {
                $hasCharts = str_contains($entryContent, '<Chart')
                    || str_contains($entryContent, 'Components/Chart');

                if (! $hasCharts) {
                    $errors[] = 'QA: dashboard deve renderizar Chart do ERP.';
                }

                if (preg_match('/<Chart\b[\s\S]{0,1200}?series=\{\[\s*\{\s*name\s*:/', $entryContent)
                    || preg_match('/<Chart\b[\s\S]{0,1200}?data:\s*\[/', $entryContent)) {
                    $errors[] = 'QA: Chart deve usar series={[{ label, value }]}, não { name, data: [] }.';
                }
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }
}
